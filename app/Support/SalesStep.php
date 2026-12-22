<?php

namespace App\Support;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\Quotation;

/**
 * What happens next to an inquiry, as its sales person reads it, and whether
 * it waits for them. Needs what App\Queries\SalesWork::STEP lists.
 */
final readonly class SalesStep
{
    private function __construct(public string $text, public bool $isMine = false) {}

    public static function of(Inquiry $inquiry): self
    {
        $quotation = $inquiry->latestQuotation();

        return match ($inquiry->status) {
            InquiryStatus::Pending => new self('Marketing qualifies it'),
            InquiryStatus::Negotiation, InquiryStatus::SiteVisited, InquiryStatus::ForRevision => self::beforeQuotation($inquiry, $quotation),
            InquiryStatus::ForApproval => $quotation?->state() === QuotationState::Returned
                ? new self("Correct {$quotation->name()} and submit it again", true)
                : new self('The owner approves '.($quotation?->name() ?? 'the quotation')),
            InquiryStatus::Quoted => $inquiry->isApprovedUnbilled() ? self::revision($quotation) ?? self::payment($inquiry) : ($quotation?->state() === QuotationState::Expired
                ? new self("{$quotation->name()} expired, send a new revision", true)
                : new self('The client decides')),
            InquiryStatus::AwaitingPayment => self::revision($quotation) ?? self::payment($inquiry),
            InquiryStatus::PartiallyPaid, InquiryStatus::FullyPaid => self::revision($quotation) ?? (PaymentLedger::of($inquiry)->due() === null
                ? new self('Records checks the order')
                : self::payment($inquiry)),
            InquiryStatus::OnHold => new self('On hold until you resume it', true),
            InquiryStatus::ForJobOrder => new self('Operations creates the job order'),
            InquiryStatus::AssigningInstallers => new self('Installers are being assigned'),
            InquiryStatus::PreparingMaterials => new self('Supply prepares the materials'),
            InquiryStatus::Sourcing => new self('Waiting for a preorder to arrive'),
            InquiryStatus::NotStarted => new self('The client approves the schedule'),
            InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation, InquiryStatus::Ongoing, InquiryStatus::Delayed => new self('The Project Coordinator updates it'),
            InquiryStatus::ForRefund => new self($inquiry->refunds->last()?->decision === null ? 'The owner decides on the refund' : 'Accounting pays the refund'),
            InquiryStatus::Completed, InquiryStatus::Cancelled => new self('Nothing left to do'),
        };
    }

    private static function beforeQuotation(Inquiry $inquiry, ?Quotation $quotation): self
    {
        $visit = $inquiry->siteVisits->first();

        $step = match ($visit?->state()) {
            SiteVisitState::Waiting => new self('The client confirms the site visit'),
            SiteVisitState::AnotherDate, SiteVisitState::Passed => new self('Pick another date for the site visit', true),
            SiteVisitState::Confirmed => $visit->starts_at->isFuture()
                ? new self('Site visit on '.LocalTime::day($visit->starts_at), true)
                : new self('Mark the site visit', true),
            default => null,
        };

        return $step ?? self::revision($quotation) ?? ($quotation === null
            ? new self($inquiry->status === InquiryStatus::SiteVisited ? 'Prepare the quotation' : 'Book the site visit or send a quotation', true)
            : new self('Send a new revision', true));
    }

    private static function payment(Inquiry $inquiry): self
    {
        $ledger = PaymentLedger::of($inquiry);

        return match (true) {
            $inquiry->status === InquiryStatus::AwaitingPayment && $ledger->net() === 0 && $ledger->quotation?->isPastValidity() => new self("{$ledger->quotation->name()} expired before it was paid. Cancel it, or send a new revision", true),
            $ledger->request === null => new self('Accounting sends the billing statement'),
            default => new self('The client pays the '.lcfirst($ledger->request->name())),
        };
    }

    /** The revision being worked on, if there is one. */
    private static function revision(?Quotation $quotation): ?self
    {
        return match ($quotation?->state()) {
            QuotationState::Draft, QuotationState::Withdrawn => new self("Finish quotation {$quotation->name()}", true),
            QuotationState::Returned => new self("Correct {$quotation->name()} and submit it again", true),
            QuotationState::Waiting => new self("The owner approves {$quotation->name()}"),
            default => null,
        };
    }
}
