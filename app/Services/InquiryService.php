<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\InquiryStatus;
use App\Exceptions\ActionBlocked;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Inquiry;
use App\Models\InquiryAnswer;
use App\Models\InquiryItem;
use App\Models\InquiryNote;
use App\Models\InquiryProject;
use App\Models\InstallerAssignment;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\PaymentLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Creates and edits inquiries, and changes their status. */
class InquiryService
{
    /** The first reference is INQ-1001. */
    private const int REFERENCE_START = 1000;

    /** What describe() reads. */
    private const array DETAILS = ['address.barangay.city.province', 'projects.service', 'projects.application', 'projects.brands', 'projects.files', 'projects.answers.field', 'projects.answers.option.choice', 'projects.items.product', 'projects.items.finish', 'projects.items.edgeProfile'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly PrivateFiles $files,
        private readonly ConversationService $chats,
        private readonly OpenRequests $openRequests,
        private readonly StockService $stock,
    ) {}

    /**
     * Saves an inquiry that App\Http\Requests\Marketing\StoreInquiryRequest has checked.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Client $client, User $by, array $data): Inquiry
    {
        return DB::transaction(function () use ($client, $by, $data): Inquiry {
            // The id is taken first, so the reference can be made from it.
            $id = (int) DB::scalar("select nextval(pg_get_serial_sequence('inquiries', 'id'))");

            $inquiry = new Inquiry([
                'reference' => 'INQ-'.(self::REFERENCE_START + $id),
                'client_id' => $client->id,
                'source' => $data['source'],
                'property_type' => $data['property_type'] ?? null,
                'delivery_method' => $data['delivery_method'] ?? null,
                'target_date' => $data['target_date'] ?? null,
                'status' => InquiryStatus::Pending,
                'created_by' => $by->id,
            ]);
            $inquiry->id = $id;
            $inquiry->save();

            $inquiry->statusHistory()->create([
                'status' => InquiryStatus::Pending,
                'changed_by' => $by->id,
                'changed_at' => now(),
            ]);

            $this->audit->record($by, 'inquiry.created', $inquiry, ['status' => [null, InquiryStatus::Pending]]);
            $this->saveAddress($inquiry, $data);

            foreach (array_values($data['projects']) as $index => $project) {
                $this->saveProject($inquiry, new InquiryProject, $project, $index + 1, $by);
            }

            $inquiry->setRelation('client', $client);
            $this->notifier->inquiryReceived($inquiry, $by);

            return $inquiry;
        });
    }

    /**
     * Changes the details of an inquiry, which only lasts until the client
     * approves the quotation. The log keeps what each part was before.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Inquiry $inquiry, User $by, array $data): void
    {
        DB::transaction(function () use ($inquiry, $by, $data): void {
            $inquiry = Inquiry::query()->lockForUpdate()->with([...self::DETAILS, 'quotations.response'])->findOrFail($inquiry->id);

            if ($inquiry->isLocked()) {
                throw new ActionBlocked("{$inquiry->reference} can no longer be changed.");
            }

            $before = $this->describe($inquiry);

            // Two people editing at once: the later save would undo the earlier one unseen.
            if (isset($data['version']) && ! hash_equals($this->version($inquiry), (string) $data['version'])) {
                throw new ActionBlocked("Someone else changed {$inquiry->reference} after you opened it. Your changes are not saved. Reload the page to see theirs, then make yours again.");
            }

            $inquiry->update([
                'property_type' => $data['property_type'] ?? null,
                'delivery_method' => $data['delivery_method'] ?? null,
                'target_date' => $data['target_date'] ?? null,
            ]);
            $this->saveAddress($inquiry, $data);

            $projects = $inquiry->projects->keyBy('id');
            $kept = [];

            foreach (array_values($data['projects']) as $index => $project) {
                $model = $projects->get((int) ($project['id'] ?? 0)) ?? new InquiryProject;
                $kept[] = $this->saveProject($inquiry, $model, $project, $index + 1, $by)->id;
            }

            foreach ($projects->except($kept) as $removed) {
                foreach ($removed->files as $file) {
                    $this->audit->record($by, 'file.removed', $inquiry, ['file' => [$file->original_name, null]]);
                }

                $removed->delete();
            }

            $after = $this->describe($inquiry->refresh()->load(self::DETAILS));
            $changes = [];

            foreach (array_keys($before + $after) as $field) {
                if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                    $changes[$field] = [$before[$field] ?? null, $after[$field] ?? null];
                }
            }

            if ($changes !== []) {
                $this->audit->record($by, 'inquiry.edited', $inquiry, $changes);
            }
        });
    }

    /** The only way an inquiry's status changes, so its history is always complete. */
    public function changeStatus(Inquiry $inquiry, InquiryStatus $status, ?User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($inquiry, $status, $by, $reason): void {
            $old = $inquiry->status;
            $inquiry->update(['status' => $status]);

            $inquiry->statusHistory()->create([
                'status' => $status,
                'reason' => $reason,
                'changed_by' => $by?->id,
                'changed_at' => now(),
            ]);
            $inquiry->unsetRelation('statusHistory');

            $this->audit->record($by, 'inquiry.status_changed', $inquiry, ['status' => [$old, $status]], $reason);

            // The client reads this chat, so it says only what they may know.
            if ($old->clientLabel() !== $status->clientLabel() && $inquiry->conversation !== null) {
                $this->chats->post($inquiry->conversation, "Inquiry moved to {$status->clientLabel()}");
            }

            if ($status === InquiryStatus::Cancelled) {
                $this->cancelSiteVisits($inquiry, $by, $reason);
                $this->openRequests->cancel($inquiry, $by);
                $this->freeInstaller($inquiry, $by);
                $this->stock->letGoAll($inquiry, $by, 'The inquiry was cancelled.');
            }

            if ($status === InquiryStatus::Completed) {
                $this->stock->letGoAll($inquiry, $by, 'The order is completed.');
                $this->notifier->inquiryCompleted($inquiry, $by);
            }

            if (self::clientHears($old, $status)) {
                $this->notifier->statusChanged($inquiry, $by);
            }
        });
    }

    /** Whether the client gets a notice of the new status alone. The others, such as Delayed or a declined refund, send their own. */
    private static function clientHears(InquiryStatus $old, InquiryStatus $new): bool
    {
        return $old !== $new && $old !== InquiryStatus::ForRefund && match ($new) {
            InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation, InquiryStatus::Ongoing, InquiryStatus::OnHold => true,
            InquiryStatus::NotStarted => in_array($old, [InquiryStatus::Delayed, InquiryStatus::OnHold], true),
            default => false,
        };
    }

    /** A cancelled inquiry lets its installer go. The assignment stays on it, with why it ended. */
    private function freeInstaller(Inquiry $inquiry, ?User $by): void
    {
        $assignments = InstallerAssignment::query()->current()
            ->where('inquiry_id', $inquiry->id)
            ->with('installer')
            ->get();

        foreach ($assignments as $assignment) {
            $assignment->update(['removed_at' => now(), 'removal_reason' => 'The inquiry was cancelled.']);
            $assignment->changeRequests()->whereNull('resolved_at')->update(['resolved_at' => now()]);
            $this->audit->record($by, 'installer.removed', $inquiry, [
                'installer' => [$assignment->installer->name, null],
            ], 'The inquiry was cancelled.');
        }
    }

    /** Nobody goes to the site of a cancelled inquiry. */
    private function cancelSiteVisits(Inquiry $inquiry, ?User $by, ?string $reason): void
    {
        $visits = $inquiry->siteVisits()->open()->with(['response', 'inquiry.client.user', 'inquiry.staff.user'])->get();

        foreach ($visits->filter(fn (SiteVisit $visit): bool => SiteVisitService::isComing($visit)) as $visit) {
            $visit->update(['cancelled_at' => now()]);
            $this->audit->record($by, 'site_visit.cancelled', $visit, ['starts_at' => [$visit->starts_at->toIso8601String(), null]], $reason);
            // The client reads this, so it leaves out the staff's own reason.
            $this->notifier->siteVisitCancelled($visit, $by, 'The inquiry was cancelled.');
        }
    }

    /** Pauses the work, until it is resumed at the status it had. */
    public function hold(Inquiry $inquiry, User $by, string $reason): void
    {
        $this->changeFrom($inquiry, InquiryStatus::canBeHeld(), InquiryStatus::OnHold, $by, $reason, whileNegotiating: true);
    }

    public function resume(Inquiry $inquiry, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($inquiry, $by, $note): void {
            $inquiry = $this->locked($inquiry, [InquiryStatus::OnHold]);

            if ($inquiry->isHeldWork()) {
                throw new ActionBlocked("The Project Coordinator put {$inquiry->reference} on hold, and resumes it.");
            }

            $this->changeStatus($inquiry, $inquiry->statusBefore(InquiryStatus::OnHold), $by, $note);
        });
    }

    /** The client asked for changes to the quotation they were sent. */
    public function askForRevision(Inquiry $inquiry, User $by, string $reason): void
    {
        $this->changeFrom($inquiry, [InquiryStatus::Quoted], InquiryStatus::ForRevision, $by, $reason, whileNegotiating: true);
    }

    /**
     * Sales cancels for the client before they pay, so there is nothing to refund:
     * after the client's approval, or at any time when the client has no account.
     */
    public function cancelUnpaid(Inquiry $inquiry, User $by, string $reason): void
    {
        DB::transaction(function () use ($inquiry, $by, $reason): void {
            $inquiry = $this->locked($inquiry, InquiryStatus::salesCancels(false));
            $ledger = PaymentLedger::of($inquiry->load(PaymentLedger::LOAD));

            if (! $inquiry->salesCanCancel()) {
                throw new ActionBlocked('The client decides on the quotation themselves, so they cancel it until they approve it.');
            }

            if ($ledger->net() > 0) {
                throw new ActionBlocked('The client already paid. Request a refund instead.');
            }

            $this->changeStatus($inquiry, InquiryStatus::Cancelled, $by, $reason);
            $this->notifier->inquiryCancelled($inquiry, $by);
        });
    }

    /** What was agreed with a client who has no account, and so no group chat. */
    public function addNote(Inquiry $inquiry, User $by, string $body): InquiryNote
    {
        return DB::transaction(function () use ($inquiry, $by, $body): InquiryNote {
            $note = $inquiry->notes()->create(['user_id' => $by->id, 'body' => $body]);
            $this->audit->record($by, 'inquiry.note_added', $inquiry);

            return $note;
        });
    }

    /** @param  list<InquiryStatus>  $from */
    private function changeFrom(Inquiry $inquiry, array $from, InquiryStatus $to, User $by, string $reason, bool $whileNegotiating = false): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $from, $to, $by, $reason, $whileNegotiating): Inquiry {
            $inquiry = $this->locked($inquiry, $from);

            if ($whileNegotiating && ! $inquiry->load('quotations.response')->isNegotiating()) {
                throw new ActionBlocked("The client approved the quotation for {$inquiry->reference}. It waits for Accounting's billing statement.");
            }
            $this->changeStatus($inquiry, $to, $by, $reason);

            return $inquiry;
        });
    }

    /**
     * The inquiry, locked, if it is still at one of these statuses.
     *
     * @param  list<InquiryStatus>  $statuses
     */
    private function locked(Inquiry $inquiry, array $statuses): Inquiry
    {
        $inquiry = Inquiry::query()->lockForUpdate()->with(['client.user', 'client.lead.owner', 'projects', 'staff.user', 'conversation', 'statusHistory'])->findOrFail($inquiry->id);

        if (! in_array($inquiry->status, $statuses, true)) {
            throw new ActionBlocked("{$inquiry->reference} is already at {$inquiry->status->label()}.");
        }

        return $inquiry;
    }

    /** @param  array<string, mixed>  $data */
    private function saveAddress(Inquiry $inquiry, array $data): void
    {
        // A pickup with nothing installed has no site to go to.
        $address = $data['address'] ?? null;

        if (empty($address)) {
            $inquiry->address()->delete();

            return;
        }

        if (filled($address['contact_phone'] ?? null)) {
            $address['contact_phone'] = ClientContact::normalize(ContactType::Phone, $address['contact_phone']);
        }

        $inquiry->address()->updateOrCreate([], $address);
    }

    /** @param  array<string, mixed>  $data */
    private function saveProject(Inquiry $inquiry, InquiryProject $project, array $data, int $position, User $by): InquiryProject
    {
        $project->fill([
            'inquiry_id' => $inquiry->id,
            'position' => $position,
            'name' => $data['name'],
            'service_id' => $data['service_id'],
            'application_id' => $data['application_id'] ?? null,
            'wants_stone_advice' => $data['wants_stone_advice'] ?? false,
            'notes' => $data['notes'] ?? null,
        ])->save();

        $project->brands()->sync($data['brand_ids'] ?? []);

        // An item keeps its row, since a quotation may point to it.
        $items = [];

        foreach ($data['items'] ?? [] as $item) {
            $id = $item['id'] ?? null;
            unset($item['id']);
            $item += ['position' => count($items)];
            $items[] = $project->items()->updateOrCreate(['id' => $id], $item)->id;
        }

        $project->items()->whereKeyNot($items)->delete();

        $project->answers()->delete();

        foreach ($data['answers'] ?? [] as $fieldId => $answer) {
            if (filled($answer['option_id'] ?? null) || filled($answer['value'] ?? null)) {
                $project->answers()->create([
                    'detail_field_id' => $fieldId,
                    'option_id' => $answer['option_id'] ?? null,
                    'value' => $answer['value'] ?? null,
                ]);
            }
        }

        foreach ($project->files()->whereKeyNot($data['kept_files'] ?? [])->get() as $file) {
            $project->files()->detach($file);
            $this->audit->record($by, 'file.removed', $inquiry, ['file' => [$file->original_name, null]]);
        }

        foreach ($data['files'] ?? [] as $upload) {
            if ($upload instanceof UploadedFile) {
                $file = $this->files->store($upload, 'inquiries', $by);
                $project->files()->attach($file, ['type' => InquiryProject::CLIENT_FILE]);
                $this->audit->record($by, 'file.added', $inquiry, ['file' => [null, $file->original_name]]);
            }
        }

        return $project;
    }

    /**
     * The details as they are now, for an edit page to send back, so a save
     * made over someone else's newer one is refused.
     */
    public function version(Inquiry $inquiry): string
    {
        $inquiry->loadMissing(self::DETAILS);

        return hash('sha256', (string) json_encode([
            $this->describe($inquiry),
            // Sorted, so the order rows come back in never counts as a change.
            $inquiry->projects->mapWithKeys(fn (InquiryProject $project): array => [$project->id => $project->files->pluck('id')->sort()->values()->all()])->sortKeys(),
        ]));
    }

    /**
     * The details as text, to find and log what an edit changed.
     *
     * @return array<string, string|null>
     */
    private function describe(Inquiry $inquiry): array
    {
        $details = [
            'property_type' => $inquiry->property_type?->label(),
            'delivery_method' => $inquiry->delivery_method?->label() ?? 'Installed on site',
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'address' => $inquiry->address === null ? null : implode('. ', array_filter([
                $inquiry->address->line(),
                $inquiry->address->landmark,
                $inquiry->address->contact_name,
                $inquiry->address->contact_phone,
                $inquiry->address->latitude === null ? null : "Pin {$inquiry->address->latitude}, {$inquiry->address->longitude}",
            ])),
        ];

        foreach ($inquiry->projects as $project) {
            $details["project:{$project->id}"] = implode('. ', array_filter([
                $project->name,
                $project->service->name.($project->application === null ? '' : ", {$project->application->name}"),
                ...$project->items->sortBy('id')->map(fn (InquiryItem $item): string => ($item->quantity === null ? '' : "{$item->quantity} × ").$item->product->name.($item->details() === '' ? '' : " ({$item->details()})")),
                $project->wants_stone_advice ? 'Wants a stone recommended' : null,
                ...$project->answers->sortBy('detail_field_id')->map(fn (InquiryAnswer $answer): string => "{$answer->field->name}: {$answer->text()}"),
                $project->brands->isEmpty() ? null : 'Brands: '.$project->brands->sortBy('id')->implode('name', ', '),
                $project->notes,
            ]));
        }

        return $details;
    }
}
