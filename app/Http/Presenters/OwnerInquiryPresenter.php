<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Support\Money;

/** Inquiries as the Owner reads them: what Sales sees, without the buttons to change it. */
class OwnerInquiryPresenter
{
    /**
     * Needs client, projects, staff.user, statusHistory, and the quotations
     * with their approval and response.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        // The last one sent, which is what the inquiry would cost now.
        $sent = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->submitted_at !== null && $quotation->withdrawn_at === null);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'why' => in_array($inquiry->status, [InquiryStatus::OnHold, InquiryStatus::Delayed, InquiryStatus::Cancelled], true)
                ? $inquiry->statusHistory->last()?->reason
                : null,
            'sales' => $inquiry->assigned(Role::Sales)?->name,
            'total' => $sent === null ? null : Money::pesos($sent->total),
            'review' => self::review($inquiry),
        ];
    }

    /**
     * How far it is. Needs what SalesInquiryPresenter::of() does. Accounting
     * reads it too, without what waits for the Owner.
     *
     * @return array<string, mixed>
     */
    public static function progress(Inquiry $inquiry, bool $forOwner = true): array
    {
        $sales = SalesInquiryPresenter::of($inquiry);
        $review = $forOwner ? self::review($inquiry) : null;

        return [
            'sent' => $sales['sent'],
            'badges' => $sales['update']['badges'],
            'facts' => $sales['facts'],
            'next' => $review === null
                ? [...$sales['next'], 'mine' => false, 'visit' => null]
                : [
                    ...$sales['next'],
                    'title' => $review['title'],
                    'text' => $review['text'],
                    'mine' => true,
                    'visit' => null,
                ],
            'steps' => $sales['steps'],
            'review' => $review,
            'payments' => $sales['payments'],
            'quotations' => array_map(fn (array $quotation): array => [...$quotation, 'withdraw' => null], $sales['quotations']),
            'breakdown' => $sales['breakdown'],
            'documents' => $sales['documents'],
        ];
    }

    /**
     * The quotation or refund that waits for the Owner.
     *
     * @return array{url: string, title: string, text: string, button: string}|null
     */
    private static function review(Inquiry $inquiry): ?array
    {
        $latest = $inquiry->latestQuotation();
        $refund = $inquiry->refunds->firstWhere('decision', null);
        $shown = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->isApprovedByOwner());

        return match (true) {
            $refund !== null => [
                'url' => route('owner.refunds.show', $refund, absolute: false),
                'title' => 'A refund of '.Money::pesos($refund->amount).' waits for your approval.',
                'text' => (string) $refund->reason,
                'button' => 'Review refund',
            ],
            $latest?->state() === QuotationState::Waiting => [
                'url' => route('owner.approvals.show', $latest, absolute: false),
                'title' => "Quotation {$latest->name()} waits for your approval.",
                'text' => $shown === null ? 'The client sees it once it is approved.' : "The client still sees {$shown->name()} until then.",
                'button' => "Review {$latest->name()}",
            ],
            default => null,
        };
    }
}
