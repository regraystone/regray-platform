<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\PaymentStepType;
use App\Enums\ProductType;
use App\Enums\QuotationDecision;
use App\Enums\QuotationFeeType;
use App\Enums\QuotationResponseDecision;
use App\Enums\QuotationSource;
use App\Enums\QuotationState;
use App\Enums\QuotationUnit;
use App\Exceptions\ActionBlocked;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\QuotationPaymentStep;
use App\Models\QuotationTermTemplate;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\QuotationTotals;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Quotations from the first draft to the client's answer. The owner approves
 * each revision before the client sees it, and only one waits at a time.
 */
class QuotationService
{
    /** The schedule a first quotation starts with: an initial payment Sales fills in, then the rest. */
    private const array FIRST_STEPS = [
        ['name' => 'Initial payment', 'value_type' => PaymentStepType::Percent, 'value' => null],
        ['name' => 'After completion', 'value_type' => PaymentStepType::Percent, 'value' => null],
    ];

    private const string OPENING = 'Thank you for considering Regray for your project. We are pleased to send you our proposal, prepared from the details and measurements you shared with us.';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly InquiryService $inquiries,
        private readonly ConversationService $chats,
        private readonly PrivateFiles $files,
        private readonly QuotationLetter $letter,
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
        private readonly JobOrderService $jobOrders,
        private readonly StockService $stock,
        private readonly MaterialReleaseService $release,
    ) {}

    /**
     * The revision to work on: the draft already started, or a new one. A new
     * one starts from the last, and the first from the inquiry itself.
     */
    public function open(Inquiry $inquiry, User $by, ?string $reason = null): Quotation
    {
        return DB::transaction(function () use ($inquiry, $by, $reason): Quotation {
            $inquiry = $this->locked($inquiry);
            $latest = $inquiry->latestQuotation();

            if ($latest?->state()->isEditable()) {
                return $latest;
            }

            if ($latest?->state() === QuotationState::Waiting) {
                throw new ActionBlocked("{$latest->name()} is waiting for the owner. Withdraw it first to change it.");
            }

            if (($why = self::blockedBecause($inquiry)) !== null) {
                throw new ActionBlocked($why);
            }

            if ($inquiry->isLocked() && blank($reason)) {
                throw new ActionBlocked('The client approved this quotation. Give the reason for the revision.');
            }

            $quotation = $inquiry->quotations()->create([
                'revision' => ($latest->revision ?? 0) + 1,
                'source' => QuotationSource::Form,
                'discount' => $latest->discount ?? 0,
                'vat_rate' => Quotation::VAT_RATE,
                'valid_days' => $latest->valid_days ?? Quotation::VALID_DAYS,
                'letter_subject' => $latest->letter_subject ?? $inquiry->title(),
                'opening_message' => $latest->opening_message ?? self::OPENING,
                'revision_reason' => $reason,
                'created_by' => $by->id,
            ]);

            $this->copyItems($inquiry, $latest, $quotation);

            foreach ($latest->fees ?? [] as $fee) {
                $quotation->fees()->create($fee->only(['inquiry_project_id', 'type', 'description', 'amount']));
            }

            $this->saveSteps($quotation, $latest?->paymentSteps->map(fn (QuotationPaymentStep $step): array => $step->only(['name', 'value_type', 'value']))->values()->all() ?? self::FIRST_STEPS);

            // New wording in the settings is for new quotations only, so a revision keeps its own.
            $terms = $latest?->terms->pluck('body') ?? QuotationTermTemplate::query()->orderBy('position')->pluck('body');

            foreach ($terms as $position => $body) {
                $quotation->terms()->create(['position' => $position + 1, 'body' => $body]);
            }

            $this->refreshTotal($quotation);
            $this->audit->record($by, 'quotation.created', $quotation, ['revision' => [null, $quotation->name()]], $reason);

            return $quotation;
        });
    }

    /**
     * Saves what App\Http\Requests\Sales\QuotationRequest has checked.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Quotation $quotation, User $by, array $data): Quotation
    {
        return DB::transaction(function () use ($quotation, $by, $data): Quotation {
            $quotation = $this->editable($quotation);

            $quotation->update([
                'source' => $data['source'],
                'discount' => $data['discount'] ?? 0,
                'valid_days' => $data['valid_days'],
                'letter_subject' => $data['letter_subject'] ?? null,
                'opening_message' => $data['opening_message'] ?? null,
                'owner_note' => $data['owner_note'] ?? null,
                'total' => $data['total'] ?? 0,
            ]);

            $this->saveItems($quotation, array_values($data['items'] ?? []));
            $this->saveFees($quotation, $data);
            $this->saveSteps($quotation, array_values($data['payment_steps']));

            $quotation->terms()->delete();

            foreach (array_values($data['terms'] ?? []) as $index => $body) {
                $quotation->terms()->create(['position' => $index + 1, 'body' => $body]);
            }

            if (($data['letter'] ?? null) instanceof UploadedFile) {
                $this->replaceLetter($quotation, $this->files->store($data['letter'], 'quotations', $by), $by);
            }

            $this->refreshTotal($quotation);

            return $quotation;
        });
    }

    /** Sends a complete quotation to the owner. A paid inquiry keeps its status meanwhile. */
    public function submit(Quotation $quotation, User $by): void
    {
        DB::transaction(function () use ($quotation, $by): void {
            $quotation = $this->editable($quotation);
            $inquiry = $quotation->inquiry;

            if (($why = self::blockedBecause($inquiry)) !== null) {
                throw new ActionBlocked($why);
            }

            if (in_array(0, QuotationTotals::of($quotation)->steps, true)) {
                throw new ActionBlocked('The payment steps come to more than the total. Lower them so every step has something to pay.');
            }

            $quotation->update([
                'submitted_at' => now(),
                'withdrawn_at' => null,
                'valid_until' => LocalTime::now()->addDays($quotation->valid_days)->format('Y-m-d'),
            ]);

            if ($quotation->source !== QuotationSource::Upload) {
                $this->replaceLetter($quotation, $this->letter->store($quotation), null);
            }

            if (in_array($inquiry->status, [...InquiryStatus::beforeApproval(), InquiryStatus::AwaitingPayment], true) && $inquiry->status !== InquiryStatus::ForApproval) {
                $this->inquiries->changeStatus($inquiry, InquiryStatus::ForApproval, $by);
            }

            $this->audit->record($by, 'quotation.submitted', $quotation, [
                'revision' => [null, $quotation->name()],
                'total' => [null, $quotation->total],
                'items' => [null, $quotation->items->map(fn (QuotationItem $item): string => "{$item->project_name}: {$item->name}, {$item->quantity} {$item->unit->value} at {$item->unit_price}")->implode('; ')],
            ], $quotation->revision_reason);
            $this->notifier->quotationSubmitted($quotation, $by);
        });
    }

    /** Takes a quotation back before the owner decides. The inquiry returns to the status it had. */
    public function withdraw(Quotation $quotation, User $by): void
    {
        DB::transaction(function () use ($quotation, $by): void {
            $quotation = $this->waiting($quotation);
            $quotation->update(['withdrawn_at' => now()]);

            if ($quotation->inquiry->status === InquiryStatus::ForApproval) {
                $this->inquiries->changeStatus($quotation->inquiry, $quotation->inquiry->statusBefore(InquiryStatus::ForApproval), $by);
            }

            $this->audit->record($by, 'quotation.withdrawn', $quotation, ['revision' => [$quotation->name(), null]]);
        });
    }

    /**
     * The owner's decision, or their backup's. Only an approved quotation
     * reaches the client.
     *
     * @param  int|null  $seen  When the version they looked at was submitted, as a timestamp.
     */
    public function decide(Quotation $quotation, User $by, QuotationDecision $decision, ?string $reason = null, ?int $seen = null): void
    {
        DB::transaction(function () use ($quotation, $by, $decision, $reason, $seen): void {
            $quotation = $this->waiting($quotation);

            // Sales can take it back, change it and submit it again while the page is open.
            if ($seen !== null && $seen !== $quotation->submitted_at?->getTimestamp()) {
                throw new ActionBlocked("Sales changed {$quotation->name()} after you opened it. Look at it again before you decide.");
            }

            $inquiry = $quotation->inquiry;

            if ($decision === QuotationDecision::Returned && blank($reason)) {
                throw new ActionBlocked('Give the reason for returning it.');
            }

            $approval = $quotation->approval()->create([
                'decision' => $decision,
                'reason' => $reason,
                'decided_by' => $by->id,
                'decided_at' => now(),
            ]);
            $quotation->setRelation('approval', $approval);
            $this->audit->record($by, "quotation.{$decision->value}", $quotation, ['revision' => [null, $quotation->name()], 'total' => [null, $quotation->total]], $reason);

            if ($decision === QuotationDecision::Approved) {
                $quotation->update(['valid_until' => LocalTime::now()->addDays($quotation->valid_days)->format('Y-m-d')]);

                if ($inquiry->status === InquiryStatus::ForApproval) {
                    $this->inquiries->changeStatus($inquiry, InquiryStatus::Quoted, $by);
                }

                if ($inquiry->conversation !== null) {
                    $this->chats->postCard($inquiry->conversation, "Quotation {$quotation->name()}", $quotation);
                }
            }

            $this->notifier->quotationDecided($quotation, $by, $decision, $reason);
        });
    }

    /**
     * The client's answer: their own, or one the Records Coordinator records with the signed copy.
     *
     * @param  CarbonInterface|null  $at  When the client gave an answer that is recorded for them.
     */
    public function respond(Quotation $quotation, User $by, QuotationResponseDecision $decision, ?string $reason = null, ?File $proof = null, ?CarbonInterface $at = null): void
    {
        if ($decision === QuotationResponseDecision::Approved) {
            $this->checkStock($quotation);
        }

        DB::transaction(function () use ($quotation, $by, $decision, $reason, $proof, $at): void {
            $quotation = $this->fresh($quotation);
            $inquiry = $quotation->inquiry;

            if ($quotation->state() !== QuotationState::WithClient) {
                throw new ActionBlocked($quotation->state() === QuotationState::Expired
                    ? "{$quotation->name()} has expired. Sales will send a new revision."
                    : "{$quotation->name()} is no longer waiting for an answer.");
            }

            if (in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Cancelled, InquiryStatus::Completed], true)) {
                throw new ActionBlocked("{$inquiry->reference} is at {$inquiry->status->clientLabel()}, so its quotation can no longer be answered.");
            }

            $before = PaymentLedger::of($inquiry->load(PaymentLedger::LOAD))->status();

            $quotation->response()->create([
                'decision' => $decision,
                'reason' => $reason,
                'recorded_by' => $by->isStaff() ? $by->id : null,
                'responded_at' => $at === null ? now() : CarbonImmutable::instance($at)->utc(),
                'proof_file_id' => $proof?->id,
            ]);
            $this->audit->record($by, match ($decision) {
                QuotationResponseDecision::Approved => 'quotation.accepted',
                QuotationResponseDecision::Changes => 'quotation.changes_asked',
                QuotationResponseDecision::Declined => 'quotation.declined',
            }, $quotation, [
                'revision' => [null, $quotation->name()],
                'total' => [null, $quotation->total],
                ...($at === null ? [] : ['answered_at' => [null, $at->toIso8601String()]]),
            ], $reason);

            // A paid inquiry keeps its status while a revision is decided. An
            // approved one stays at Quoted until Accounting sends the first bill.
            $to = match ($decision) {
                QuotationResponseDecision::Approved => InquiryStatus::Quoted,
                QuotationResponseDecision::Changes => InquiryStatus::ForRevision,
                QuotationResponseDecision::Declined => InquiryStatus::Cancelled,
            };

            if (in_array($inquiry->status, [InquiryStatus::Quoted, InquiryStatus::ForRevision], true) && $inquiry->status !== $to) {
                $this->inquiries->changeStatus($inquiry, $to, $by, $reason);
            }

            $this->notifier->quotationAnswered($quotation, $decision, $reason);

            if ($decision === QuotationResponseDecision::Approved) {
                $this->payments->quotationAccepted($inquiry, $before);
                $this->refunds->quotationAccepted($inquiry, $quotation);
                $this->jobOrders->revisionAccepted($inquiry, $quotation);
                $this->holdAfterRevision($inquiry);
            }

            // Declining it cancels the inquiry, which the lead owner and the client hear about too.
            if ($decision === QuotationResponseDecision::Declined && $inquiry->status === InquiryStatus::Cancelled) {
                $this->notifier->inquiryCancelled($inquiry, null);
            }
        });
    }

    /** The stock is checked again: a stone or piece another order took stops the approval. */
    public function checkStock(Quotation $quotation): void
    {
        $gone = StockService::approvalBlocker($quotation);

        if ($gone !== null) {
            $this->notifier->approvalStopped($quotation, $gone);

            throw new ActionBlocked("{$gone->name} is no longer in stock for this order. Sales will send a revision ".($gone->type === ProductType::Furniture ? 'without it.' : 'with it as a preorder.'));
        }
    }

    /** A paid order's held stock follows the revision the client approved. */
    private function holdAfterRevision(Inquiry $inquiry): void
    {
        $ledger = PaymentLedger::of($inquiry->load(PaymentLedger::LOAD));

        if ($ledger->net() > 0 && $ledger->net() >= $ledger->initial) {
            $this->stock->holdFor($inquiry, null);
            $this->release->orderChanged($inquiry);
        }
    }

    /** Why this inquiry cannot get a quotation now. Null when it can. */
    public static function blockedBecause(Inquiry $inquiry): ?string
    {
        return match ($inquiry->status) {
            InquiryStatus::Pending => 'Marketing has not qualified this inquiry yet.',
            InquiryStatus::OnHold => $inquiry->isHeldWork() ? 'The Project Coordinator put this inquiry on hold. They resume it first.' : 'This inquiry is on hold. Resume it first.',
            InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund => "This inquiry is at {$inquiry->status->label()}, so it cannot get a quotation.",
            // Two refunds at once could give back the same money.
            default => PaymentLedger::of($inquiry)->toRefund > 0 ? 'Accounting has not paid back the refund of the last revision yet.' : null,
        };
    }

    /** The lines of the last revision with their prices, and those of the inquiry that are new. */
    private function copyItems(Inquiry $inquiry, ?Quotation $latest, Quotation $quotation): void
    {
        $position = 0;
        $old = $latest !== null && $latest->source !== QuotationSource::Upload ? $latest->items : collect();

        foreach ($inquiry->projects as $project) {
            $lines = $old->where('inquiry_project_id', $project->id);

            foreach ($lines as $line) {
                $item = $project->items->firstWhere('id', $line->inquiry_item_id);
                $isPreorder = $line->is_preorder && $item?->product->type !== ProductType::Furniture;

                $quotation->items()->create([
                    ...$line->only(['inquiry_project_id', 'inquiry_item_id', 'name', 'details', 'unit', 'quantity', 'unit_price']),
                    'is_preorder' => $isPreorder,
                    // Supply Operations may have changed the date since.
                    'expected_on' => $isPreorder ? ($item?->preorders()->whereNull('arrived_at')->oldest('id')->first()->expected_at ?? $line->expected_on) : null,
                    'project_name' => $project->name,
                    'position' => ++$position,
                ]);
            }

            foreach ($project->items->whereNotIn('id', $lines->pluck('inquiry_item_id')->filter()) as $item) {
                $quotation->items()->create([...$this->line($project, $item), 'position' => ++$position]);
            }

            // Every project is quoted, so one with no stone yet starts with an empty line.
            if ($lines->isEmpty() && $project->items->isEmpty()) {
                $quotation->items()->create([
                    'inquiry_project_id' => $project->id,
                    'project_name' => $project->name,
                    'name' => $project->application->name ?? $project->service->name,
                    'unit' => QuotationUnit::Lot,
                    'quantity' => 1,
                    'position' => ++$position,
                ]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function line(InquiryProject $project, InquiryItem $item): array
    {
        // A stone with its size is priced by area, and anything else by the piece.
        $area = $item->product->type->value === 'stone' ? $item->squareMetres() : 0;

        return [
            'inquiry_project_id' => $project->id,
            'inquiry_item_id' => $item->id,
            'project_name' => $project->name,
            'name' => $item->product->name,
            'details' => $item->details() ?: null,
            'unit' => $area > 0 ? QuotationUnit::SquareMetre : QuotationUnit::Piece,
            'quantity' => $area > 0 ? $area : ($item->quantity ?? 1),
        ];
    }

    /** @param  list<array<string, mixed>>  $items */
    private function saveItems(Quotation $quotation, array $items): void
    {
        $projects = $quotation->inquiry->projects->keyBy('id');
        $itemIds = $projects->flatMap(fn (InquiryProject $project) => $project->items->pluck('id'));
        $quotation->items()->delete();

        foreach ($items as $index => $item) {
            $project = $projects->get((int) $item['inquiry_project_id']);

            if ($project === null) {
                continue;
            }

            $quotation->items()->create([
                'inquiry_project_id' => $project->id,
                'inquiry_item_id' => $itemIds->contains((int) ($item['inquiry_item_id'] ?? 0)) ? $item['inquiry_item_id'] : null,
                'position' => $index + 1,
                'project_name' => $project->name,
                'name' => $item['name'],
                'details' => $item['details'] ?? null,
                'unit' => $item['unit'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?? null,
                'is_preorder' => $item['is_preorder'] ?? false,
                'expected_on' => ($item['is_preorder'] ?? false) ? ($item['expected_on'] ?? null) : null,
            ]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function saveFees(Quotation $quotation, array $data): void
    {
        $quotation->fees()->delete();

        foreach ([QuotationFeeType::Delivery, QuotationFeeType::Installation] as $type) {
            if ((float) ($data[$type->value] ?? 0) > 0) {
                $quotation->fees()->create(['type' => $type, 'amount' => $data[$type->value]]);
            }
        }

        foreach ($data['other_fees'] ?? [] as $fee) {
            $quotation->fees()->create(['type' => QuotationFeeType::Other, 'description' => $fee['description'], 'amount' => $fee['amount']]);
        }
    }

    /**
     * The schedule as Sales entered it. The last step is what is left, so it
     * keeps no value.
     *
     * @param  array<int, array{name: string, value_type: PaymentStepType|string, value?: string|null}>  $steps  In order.
     */
    private function saveSteps(Quotation $quotation, array $steps): void
    {
        $steps = array_values($steps);
        $quotation->paymentSteps()->delete();
        $last = count($steps) - 1;

        foreach ($steps as $index => $step) {
            $quotation->paymentSteps()->create([
                'position' => $index + 1,
                'name' => $step['name'],
                'value_type' => $index === $last ? PaymentStepType::Percent : $step['value_type'],
                'value' => $index === $last ? null : ($step['value'] ?? null),
            ]);
        }
    }

    private function replaceLetter(Quotation $quotation, File $file, ?User $by): void
    {
        $old = $quotation->letters()->first();
        $quotation->letters()->sync([$file->id]);
        $quotation->unsetRelation('letters');

        $this->audit->record($by, $old === null ? 'file.added' : 'file.replaced', $quotation, ['file' => [$old?->original_name, $file->original_name]]);
    }

    private function refreshTotal(Quotation $quotation): void
    {
        $quotation->unsetRelation('items')->unsetRelation('fees')->unsetRelation('terms')->unsetRelation('paymentSteps');
        $quotation->update(['total' => Money::decimal(QuotationTotals::of($quotation)->total)]);
    }

    private function locked(Inquiry $inquiry): Inquiry
    {
        return Inquiry::query()->lockForUpdate()->with([
            'client.user', 'client.lead.owner', 'staff.user', 'conversation', 'statusHistory', 'address.barangay.city.province',
            'projects.service', 'projects.application', 'projects.items.product', 'projects.items.finish', 'projects.items.edgeProfile',
            'quotations.approval', 'quotations.response', 'quotations.items', 'quotations.fees', 'quotations.paymentSteps', 'quotations.terms',
        ])->findOrFail($inquiry->id);
    }

    /** The quotation as it is now, with its inquiry locked so two people never change it at once. */
    private function fresh(Quotation $quotation): Quotation
    {
        return $this->locked($quotation->inquiry)->quotations->firstOrFail('id', $quotation->id);
    }

    private function editable(Quotation $quotation): Quotation
    {
        $quotation = $this->fresh($quotation);

        if (! $quotation->state()->isEditable()) {
            throw new ActionBlocked("{$quotation->name()} was already sent, so it can no longer be changed.");
        }

        return $quotation;
    }

    private function waiting(Quotation $quotation): Quotation
    {
        $quotation = $this->fresh($quotation);

        if ($quotation->state() !== QuotationState::Waiting) {
            throw new ActionBlocked("{$quotation->name()} is not waiting for the owner.");
        }

        return $quotation;
    }
}
