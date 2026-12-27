<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Exceptions\ActionBlocked;
use App\Http\Presenters\QuotationPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\JobOrder;
use App\Models\JobOrderItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Support\Money;
use App\Support\PaymentLedger;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Operations Coordinator's job order. It is made from the quotation the
 * client approved, one line for each of its items, and goes out with the file
 * that lists the materials, sizes, finishes, cutting details and site notes.
 * Submitting it sends the order on to the installers, or straight to the
 * materials when nothing is installed. A revision the client approves later
 * may change what to prepare, and then the job order is updated.
 */
class JobOrderService
{
    /** What it reads. */
    public const array LOAD = [...PaymentLedger::LOAD, 'quotations.items', 'jobOrder.items.quotationItem', 'jobOrder.file', 'projects.service'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly PrivateFiles $files,
        private readonly WorkNotifier $notifier,
        private readonly ConversationService $chats,
        private readonly MaterialReleaseService $release,
    ) {}

    /**
     * The lines of the approved quotation, in its order.
     *
     * @return Collection<int, QuotationItem>
     */
    public static function lines(Inquiry $inquiry): Collection
    {
        return Collection::make($inquiry->acceptedQuotation()?->items->sortBy('position')->values()->all() ?? []);
    }

    /**
     * The quotation the job order was made from. Null before it has lines.
     */
    public static function madeFrom(JobOrder $jobOrder): ?int
    {
        return $jobOrder->items->first()?->quotationItem?->quotation_id;
    }

    /** Whether a revision the client approved changed what to prepare. Needs LOAD. */
    public static function needsUpdate(Inquiry $inquiry): bool
    {
        $jobOrder = $inquiry->jobOrder;

        return $jobOrder !== null && $jobOrder->isIssued() && self::changes($inquiry) !== [];
    }

    /**
     * What the approved revision changed since the job order was made, in
     * words. Empty when it changed nothing to prepare, such as a price.
     *
     * @return list<string>
     */
    public static function changes(Inquiry $inquiry): array
    {
        $jobOrder = $inquiry->jobOrder;
        $quotation = $inquiry->acceptedQuotation();

        if ($jobOrder === null || $quotation === null || self::madeFrom($jobOrder) === $quotation->id) {
            return [];
        }

        $before = $jobOrder->items->filter(fn (JobOrderItem $item): bool => $item->quotationItem !== null)
            ->keyBy(fn (JobOrderItem $item): string => self::key($item->quotationItem));
        $after = self::lines($inquiry)->keyBy(fn (QuotationItem $line): string => self::key($line));
        $changes = [];

        foreach ($after as $key => $line) {
            $old = $before->get($key);

            if ($old === null) {
                $changes[] = "Added {$line->name}, ".self::quantity($line->quantity, $line);

                continue;
            }

            $was = $old->quotationItem;

            if ($was === null) {
                continue;
            }

            if ((float) $old->quantity !== (float) $line->quantity) {
                $changes[] = "{$line->name}: ".self::quantity($old->quantity, $was).' to '.self::quantity($line->quantity, $line);
            }

            if ($was->details !== $line->details) {
                $changes[] = "{$line->name}: ".($was->details ?? 'no details').' to '.($line->details ?? 'no details');
            }

            if ($was->is_preorder !== $line->is_preorder || $was->expected_on?->toDateString() !== $line->expected_on?->toDateString()) {
                $changes[] = "{$line->name}: ".($line->is_preorder
                    ? 'a preorder, arriving '.($line->expected_on?->format('M j, Y') ?? 'on a date not set yet')
                    : 'now in stock');
            }
        }

        foreach ($before->keys()->diff($after->keys()) as $key) {
            $changes[] = 'Removed '.$before[$key]->quotationItem?->name;
        }

        return $changes;
    }

    /** When the order was approved, or the revision that changed it. Needs LOAD. */
    public static function waitingSince(Inquiry $inquiry): ?CarbonInterface
    {
        return $inquiry->jobOrder?->isIssued()
            ? $inquiry->acceptedQuotation()?->response?->responded_at
            : $inquiry->orderVerification?->verified_at;
    }

    /** Why the job order cannot be submitted now, or null when it can. Needs LOAD. */
    public static function blocker(Inquiry $inquiry): ?string
    {
        $jobOrder = $inquiry->jobOrder;
        $accepted = $inquiry->acceptedQuotation();

        if ($jobOrder?->isIssued()) {
            if (in_array($inquiry->status, [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund], true)) {
                return "{$inquiry->reference} is at {$inquiry->status->label()}, so its job order cannot change now.";
            }

            if (! self::needsUpdate($inquiry)) {
                return "{$jobOrder->number} is up to date with {$accepted?->name()}.";
            }
        } elseif ($inquiry->status !== InquiryStatus::ForJobOrder) {
            return "{$inquiry->reference} is at {$inquiry->status->label()}, so its job order cannot be submitted now.";
        }

        // A revision that is being decided may change the order again.
        $deciding = self::decidingRevision($inquiry);

        if ($deciding !== null) {
            return "Revision {$deciding->name()} is being decided. Submit the job order once the client approves it.";
        }

        if ($accepted === null) {
            return "{$inquiry->reference} has no approved quotation.";
        }

        // A revision that raised the initial payment holds the next step until it is paid.
        $ledger = PaymentLedger::of($inquiry);

        if (! $jobOrder?->isIssued() && $ledger->net() < $ledger->initial) {
            return 'Accounting has to confirm '.Money::signed($ledger->initial - $ledger->net()).' more of the initial payment first.';
        }

        return null;
    }

    /** A revision after the approved quotation that is still being made or decided. Needs quotations. */
    public static function decidingRevision(Inquiry $inquiry): ?Quotation
    {
        $latest = $inquiry->latestQuotation();

        return $latest !== null && $latest->isNot($inquiry->acceptedQuotation()) && in_array($latest->state(), [QuotationState::Waiting, QuotationState::WithClient, QuotationState::ChangesAsked, QuotationState::Draft, QuotationState::Returned], true)
            ? $latest
            : null;
    }

    /** Whether the order needs installers, or goes straight to the materials. Needs projects.service. */
    public static function needsInstallers(Inquiry $inquiry): bool
    {
        return $inquiry->projects->contains(fn (InquiryProject $project): bool => $project->service->isInstalled());
    }

    /**
     * Saves the draft, or submits it. A job order that is out goes out again
     * when a revision changed it, with its file updated.
     *
     * @param  array<int|string, string|null>  $notes  The cutting notes, by the quotation line they belong to.
     */
    public function save(Inquiry $inquiry, User $by, array $notes, ?UploadedFile $upload, bool $submit): JobOrder
    {
        return DB::transaction(function () use ($inquiry, $by, $notes, $upload, $submit): JobOrder {
            $inquiry = Inquiry::query()->lockForUpdate()
                ->with([...self::LOAD, 'client', 'projects', 'staff.user', 'conversation', 'statusHistory'])
                ->findOrFail($inquiry->id);
            $jobOrder = $inquiry->jobOrder;
            $isUpdate = $jobOrder?->isIssued() ?? false;
            $changes = self::changes($inquiry);

            // One that is out changes only through an update.
            if ($isUpdate && ! $submit) {
                throw new ActionBlocked("{$jobOrder->number} is out. Submit the update instead.");
            }

            if ($submit) {
                $blocker = self::blocker($inquiry);

                if ($blocker !== null) {
                    throw new ActionBlocked($blocker);
                }
            } elseif ($inquiry->status !== InquiryStatus::ForJobOrder) {
                throw new ActionBlocked("{$inquiry->reference} is at {$inquiry->status->label()}, so its job order cannot change now.");
            }

            if ($submit && $upload === null && ($isUpdate || $jobOrder?->file_id === null)) {
                throw ValidationException::withMessages(['file' => $isUpdate
                    ? 'Upload the job order with what changed.'
                    : 'Upload the job order file first.']);
            }

            $jobOrder ??= $this->create($inquiry, $by);
            $this->chats->join($inquiry->conversation, $by, 'Operations');

            if ($upload !== null) {
                $this->attach($jobOrder, $inquiry, $by, $upload);
            }

            $this->sync($jobOrder, $inquiry, $notes);

            if ($submit && $isUpdate) {
                $this->audit->record($by, 'job_order.updated', $inquiry, [
                    'number' => [null, $jobOrder->number],
                    'revision' => [null, $inquiry->acceptedQuotation()?->name()],
                ], implode('. ', $changes));

                // What the installer checked has changed, so they check it again.
                $inquiry->projects()->update(['checked_assignment_id' => null]);
                $this->notifier->jobOrderUpdated($inquiry, $jobOrder, $changes, $by);
                $this->release->orderChanged($inquiry);
            } elseif ($submit) {
                $jobOrder->update(['issued_at' => now()]);
                $this->audit->record($by, 'job_order.issued', $inquiry, ['number' => [null, $jobOrder->number]]);
                $installed = self::needsInstallers($inquiry);
                $this->inquiries->changeStatus($inquiry, $installed ? InquiryStatus::AssigningInstallers : InquiryStatus::PreparingMaterials, $by);

                if ($installed) {
                    $this->notifier->jobOrderIssued($inquiry, $jobOrder, $by);
                } else {
                    $this->release->started($inquiry, $by, listed: false);
                }
            }

            return $jobOrder->refresh();
        });
    }

    /** Takes the file off a draft. One that is out always keeps a file. */
    public function removeFile(Inquiry $inquiry, User $by): void
    {
        DB::transaction(function () use ($inquiry, $by): void {
            $jobOrder = JobOrder::query()->lockForUpdate()->with('file')->where('inquiry_id', $inquiry->id)->first();

            if ($jobOrder?->file === null) {
                return;
            }

            if ($jobOrder->isIssued()) {
                throw new ActionBlocked("{$jobOrder->number} is out. Replace its file instead.");
            }

            $this->takeOffFile($jobOrder, $inquiry, $by);
        });
    }

    private function takeOffFile(JobOrder $jobOrder, Inquiry $inquiry, ?User $by, ?string $reason = null): void
    {
        $name = $jobOrder->file?->original_name;
        $jobOrder->update(['file_id' => null]);
        $jobOrder->unsetRelation('file');
        $this->audit->record($by, 'file.removed', $inquiry, ['file' => ["Job order {$jobOrder->number}: {$name}", null]], $reason);
    }

    /**
     * After the client approves a revision. A change to what to prepare waits
     * for the Operations Coordinator. One to the price alone needs nothing
     * from them, so the job order follows it. The file of a draft was made from
     * the old order, so it comes off and cannot be submitted by mistake.
     */
    public function revisionAccepted(Inquiry $inquiry, Quotation $quotation): void
    {
        $inquiry->load(self::LOAD);
        $jobOrder = $inquiry->jobOrder;

        if ($jobOrder === null) {
            return;
        }

        $changes = self::changes($inquiry);

        if ($changes === []) {
            $this->sync($jobOrder, $inquiry, []);

            return;
        }

        $hadFile = ! $jobOrder->isIssued() && $jobOrder->file !== null;

        if ($hadFile) {
            $this->takeOffFile($jobOrder, $inquiry, null, "{$quotation->name()} changed what to prepare.");
        }

        $this->notifier->jobOrderChanged($inquiry, $jobOrder, $quotation, $changes, $hadFile);
    }

    /**
     * The notes each line of the approved quotation has, carried over from the
     * line it replaces when a revision made a new one.
     *
     * @return array<int, string|null>
     */
    public static function notes(Inquiry $inquiry): array
    {
        $kept = $inquiry->jobOrder?->items->filter(fn (JobOrderItem $item): bool => $item->quotationItem !== null)
            ->mapWithKeys(fn (JobOrderItem $item): array => [self::key($item->quotationItem) => $item->cutting_notes]) ?? collect();

        return self::lines($inquiry)->mapWithKeys(fn (QuotationItem $line): array => [$line->id => $kept->get(self::key($line))])->all();
    }

    private function create(Inquiry $inquiry, User $by): JobOrder
    {
        // The id is taken first, so the number can be made from it.
        $id = (int) DB::scalar("select nextval(pg_get_serial_sequence('job_orders', 'id'))");

        $jobOrder = new JobOrder([
            'inquiry_id' => $inquiry->id,
            'number' => JobOrder::numberFor($id),
            'created_by' => $by->id,
        ]);
        $jobOrder->id = $id;
        $jobOrder->save();
        $this->audit->record($by, 'job_order.created', $inquiry, ['number' => [null, $jobOrder->number]]);
        $inquiry->setRelation('jobOrder', $jobOrder);

        return $jobOrder;
    }

    private function attach(JobOrder $jobOrder, Inquiry $inquiry, User $by, UploadedFile $upload): void
    {
        $old = $jobOrder->file;
        $file = $this->files->store($upload, 'job-orders', $by);
        $jobOrder->update(['file_id' => $file->id]);
        $jobOrder->setRelation('file', $file);

        $this->audit->record($by, $old === null ? 'file.added' : 'file.replaced', $inquiry, ['file' => [
            $old === null ? null : "Job order {$jobOrder->number}: {$old->original_name}",
            "Job order {$jobOrder->number}: {$file->original_name}",
        ]]);
    }

    /**
     * Makes its lines those of the approved quotation, with their notes.
     *
     * @param  array<int|string, string|null>  $notes
     */
    private function sync(JobOrder $jobOrder, Inquiry $inquiry, array $notes): void
    {
        $kept = self::notes($inquiry);

        $jobOrder->items()->delete();
        $jobOrder->items()->createMany(self::lines($inquiry)->map(function (QuotationItem $line) use ($notes, $kept): array {
            $note = array_key_exists($line->id, $notes) ? $notes[$line->id] : ($kept[$line->id] ?? null);

            return [
                'quotation_item_id' => $line->id,
                'inquiry_item_id' => $line->inquiry_item_id,
                'quantity' => $line->quantity,
                'cutting_notes' => trim((string) $note) === '' ? null : trim((string) $note),
            ];
        })->all());
        $jobOrder->unsetRelation('items');
    }

    /** The same thing to prepare across revisions: its inquiry item, or what Sales named it. */
    private static function key(QuotationItem $line): string
    {
        return $line->inquiry_item_id !== null ? "item:{$line->inquiry_item_id}" : "line:{$line->inquiry_project_id}:".mb_strtolower($line->name);
    }

    private static function quantity(string $quantity, QuotationItem $line): string
    {
        return QuotationPresenter::input($quantity).' '.$line->unit->value;
    }
}
