<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Models\Quotation;
use App\Models\SiteVisit;
use App\Services\QuotationService;
use App\Services\RefundService;
use App\Services\SiteVisitService;
use App\Support\LocalTime;
use App\Support\Money;
use App\Support\PaymentLedger;
use App\Support\SalesStep;

/** What the sales person's page of an inquiry adds: how far it is, and what they can do now. */
class SalesInquiryPresenter
{
    /** What it reads besides InquiryPresenter::DETAIL and SalesWork::STEP. */
    public const array MORE = ['quotations.drawings', 'quotations.letters', 'quotations.createdBy', 'quotations.approval.decidedBy', 'siteVisits.bookedBy', 'projects.items.product.images.file', 'projects.items.product.stone.stoneType', ...PaymentPresenter::MORE];

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry): array
    {
        $step = SalesStep::of($inquiry);
        $latest = $inquiry->latestQuotation();

        return [
            'next' => ['text' => $step->text, 'mine' => $step->isMine],
            'steps' => self::steps($inquiry),
            'banner' => self::banner($inquiry, $latest),
            'actions' => self::actions($inquiry),
            'quote' => self::quote($inquiry, $latest),
            'payments' => PaymentPresenter::money($inquiry),
            'quotations' => array_values($inquiry->quotations->map(fn (Quotation $quotation): array => QuotationPresenter::summary($quotation))->all()),
            'visits' => array_values($inquiry->siteVisits->map(fn (SiteVisit $visit): array => self::visit($visit))->all()),
            'can_visit' => in_array($inquiry->status, InquiryStatus::inNegotiation(), true) && ! $inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => SiteVisitService::isOpen($visit)),
        ];
    }

    /**
     * The eight steps from a qualified lead to a completed order.
     *
     * @return list<array{label: string, state: string, note: string}>
     */
    private static function steps(Inquiry $inquiry): array
    {
        $status = $inquiry->status === InquiryStatus::OnHold ? $inquiry->statusBefore(InquiryStatus::OnHold) : $inquiry->status;
        $visited = $inquiry->statusHistory->first(fn (InquiryStatusHistory $row): bool => $row->status === InquiryStatus::SiteVisited);
        $latest = $inquiry->latestQuotation();

        $current = match ($status) {
            InquiryStatus::Pending => 0,
            InquiryStatus::Negotiation => $latest === null ? 1 : 2,
            InquiryStatus::SiteVisited, InquiryStatus::ForApproval, InquiryStatus::ForRevision => 2,
            InquiryStatus::Quoted => 3,
            InquiryStatus::AwaitingPayment => 4,
            InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid => 5,
            InquiryStatus::Completed => 8,
            // A cancelled inquiry goes no further.
            InquiryStatus::Cancelled, InquiryStatus::ForRefund => -1,
            default => 6,
        };

        $decided = $inquiry->decision === null ? '' : self::firstName($inquiry->decision->decidedBy?->name).', '.LocalTime::shortDay($inquiry->decision->decided_at);
        $visit = $inquiry->siteVisits->first();

        $notes = [
            $decided ?: 'Marketing',
            match (true) {
                $visited !== null => LocalTime::shortDay($visited->changed_at),
                $visit !== null && SiteVisitService::isOpen($visit) => LocalTime::shortDay($visit->starts_at).', '.lcfirst($visit->state()->label()),
                $current > 1 => 'Not needed',
                default => 'If one is needed',
            },
            $latest === null ? 'The owner' : "{$latest->name()} ".lcfirst($latest->state()->label()),
            'The client',
            'Accounting',
            'Records',
            'Operations',
            'Project Coordinator',
        ];

        $steps = [];

        foreach (['Qualified', 'Site visited', 'Owner approval', 'Client approval', 'Payment', 'Order check', 'Operations', 'Completed'] as $index => $label) {
            $steps[] = [
                'label' => $label,
                'state' => match (true) {
                    $current === -1 => 'locked',
                    $index === 1 && $current > 1 && $visited === null => 'skipped',
                    $index < $current => 'done',
                    $index === $current => 'current',
                    default => 'locked',
                },
                'note' => $notes[$index],
            ];
        }

        return $steps;
    }

    /** @return array{title: string, text: string, tone: string, withdraw: int|null}|null */
    private static function banner(Inquiry $inquiry, ?Quotation $latest): ?array
    {
        $make = fn (string $title, string $text, string $tone = 'amber', ?int $withdraw = null): array => ['title' => $title, 'text' => $text, 'tone' => $tone, 'withdraw' => $withdraw];
        $shown = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->isApprovedByOwner());

        return match (true) {
            $inquiry->status === InquiryStatus::OnHold => $make('On hold.', (string) $inquiry->statusHistory->firstWhere('status', InquiryStatus::OnHold)?->reason, 'slate'),
            $inquiry->status === InquiryStatus::Cancelled => $make('Cancelled.', (string) $inquiry->statusHistory->firstWhere('status', InquiryStatus::Cancelled)?->reason, 'rose'),
            $inquiry->status === InquiryStatus::ForRefund => $make(...self::refund($inquiry)),
            $latest === null => null,
            $latest->state() === QuotationState::Waiting => $make(
                "Waiting for the owner to approve quotation {$latest->name()}.",
                $shown === null ? 'The client sees it once it is approved.' : "The client still sees {$shown->name()} until then.",
                withdraw: $latest->revision,
            ),
            $latest->state() === QuotationState::Returned => $make("{$latest->approval?->decidedBy?->name} returned {$latest->name()}.", (string) $latest->approval?->reason, 'rose'),
            $latest->state() === QuotationState::ChangesAsked => $make("The client asked for changes to {$latest->name()}.", (string) $latest->response?->reason),
            $latest->state() === QuotationState::Expired => $make("{$latest->name()} has expired.", 'The client can no longer approve it. Send a new revision.'),
            default => null,
        };
    }

    /** @return array{title: string, text: string} */
    private static function refund(Inquiry $inquiry): array
    {
        $refund = $inquiry->refunds->last();
        $amount = $refund === null ? '' : Money::pesos($refund->amount);

        return $refund?->decision === null
            ? ['title' => "Waiting for the owner to approve a refund of {$amount}.", 'text' => (string) $refund?->reason]
            : ['title' => "The refund of {$amount} is approved.", 'text' => 'Accounting pays it, and then the inquiry is cancelled.'];
    }

    /**
     * What "Update status" offers. One that is not possible yet says why.
     *
     * @return list<array<string, mixed>>
     */
    private static function actions(Inquiry $inquiry): array
    {
        $actions = [];
        $add = function (string $action, string $label, string $note, ?string $reason = null, ?string $blocked = null, ?array $amount = null) use (&$actions): void {
            $actions[] = ['action' => $action, 'label' => $label, 'note' => $note, 'reason' => $reason, 'blocked' => $blocked, 'amount' => $amount];
        };

        if ($inquiry->status === InquiryStatus::Negotiation) {
            $ready = $inquiry->siteVisits->contains(fn (SiteVisit $visit): bool => $visit->canBeMarkedVisited());
            $add('visited', 'Site visited', 'The team has been to the site and measured it.', blocked: $ready ? null : 'The client has to confirm a site visit first, and it has to have started.');
        }

        if ($inquiry->status === InquiryStatus::Quoted) {
            $add('revision', 'For revision', 'The client asked for changes to the quotation.', 'What do they want changed?');
        }

        if (in_array($inquiry->status, InquiryStatus::canBeHeld(), true)) {
            $add('hold', 'On hold', 'Pause the work. It comes back to this status when you resume it.', 'Why is it on hold?');
        }

        if ($inquiry->status === InquiryStatus::OnHold) {
            $add('resume', $inquiry->statusBefore(InquiryStatus::OnHold)->label(), 'Resume the work at the status it had.');
        }

        $ledger = PaymentLedger::of($inquiry);

        if ($inquiry->status === InquiryStatus::AwaitingPayment && $ledger->net() === 0) {
            $add('cancel', 'Cancelled', 'The client asked to cancel before paying. This cannot be undone.', 'Why is it cancelled?', $ledger->clearing === null ? null : 'The client gave a check that is still clearing. Accounting confirms or corrects it first.');
        } elseif ($ledger->refundable() > 0 && ! in_array($inquiry->status, [InquiryStatus::ForRefund, InquiryStatus::Completed], true)) {
            $add('refund', 'For refund', 'The client asked to cancel after paying. The owner decides on the refund.', 'Why does the client want it?', RefundService::blockedBecause($inquiry, $ledger), [
                'most' => Money::decimal($ledger->refundable()),
                'paid' => Money::signed($ledger->refundable()),
            ]);
        }

        return $actions;
    }

    /**
     * The button that opens the quotation to work on.
     *
     * @return array{label: string, revision: int|null, needs_reason: bool, blocked: string|null}
     */
    public static function quote(Inquiry $inquiry, ?Quotation $latest): array
    {
        $editable = $latest !== null && $latest->state()->isEditable();

        return [
            'label' => $editable ? "Continue {$latest->name()}" : 'Build R'.(($latest->revision ?? 0) + 1),
            // Set when there is a draft to open, rather than a new one to start.
            'revision' => $editable ? $latest->revision : null,
            'needs_reason' => ! $editable && $inquiry->isLocked(),
            'blocked' => $latest?->state() === QuotationState::Waiting
                ? "{$latest->name()} is waiting for the owner."
                : QuotationService::blockedBecause($inquiry),
        ];
    }

    /** @return array<string, mixed> */
    public static function visit(SiteVisit $visit): array
    {
        $local = LocalTime::from($visit->starts_at);
        $state = $visit->state();

        return [
            'id' => $visit->id,
            'reference' => $visit->inquiry->reference,
            'client' => $visit->inquiry->client->full_name,
            'address' => $visit->inquiry->address?->line(),
            'when' => LocalTime::day($visit->starts_at).', '.LocalTime::clock($visit->starts_at).' to '.LocalTime::clock($visit->ends_at),
            'status' => ['label' => $state->label(), 'tone' => $state->tone()],
            'reason' => $visit->response?->reason,
            'draftsman' => $visit->inquiry->assigned(Role::Draftsman)?->name,
            'date' => $local->format('Y-m-d'),
            'time' => $local->format('H:i'),
            'minutes' => (int) $visit->starts_at->diffInMinutes($visit->ends_at),
            'can_mark' => $visit->canBeMarkedVisited(),
            'can_change' => in_array($state, [SiteVisitState::Waiting, SiteVisitState::Confirmed, SiteVisitState::AnotherDate], true),
        ];
    }

    private static function firstName(?string $name): string
    {
        return explode(' ', $name ?? 'Marketing')[0];
    }
}
