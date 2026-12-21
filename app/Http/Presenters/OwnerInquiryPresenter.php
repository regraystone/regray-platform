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
     * How far it is. Needs what SalesInquiryPresenter::of() does.
     *
     * @return array<string, mixed>
     */
    public static function progress(Inquiry $inquiry): array
    {
        $sales = SalesInquiryPresenter::of($inquiry);
        $review = self::review($inquiry);
        $shown = $inquiry->quotations->first(fn (Quotation $quotation): bool => $quotation->isApprovedByOwner());

        return [
            'sent' => $sales['sent'],
            'badges' => $sales['update']['badges'],
            'facts' => $sales['facts'],
            'next' => $review === null
                ? [...$sales['next'], 'mine' => false, 'visit' => null]
                : [
                    ...$sales['next'],
                    'title' => "Quotation {$review['name']} waits for your approval.",
                    'text' => $shown === null ? 'The client sees it once it is approved.' : "The client still sees {$shown->name()} until then.",
                    'mine' => true,
                    'visit' => null,
                ],
            'steps' => $sales['steps'],
            'review' => $review,
            'quotations' => array_map(fn (array $quotation): array => [...$quotation, 'withdraw' => null], $sales['quotations']),
            'breakdown' => $sales['breakdown'],
            'documents' => $sales['documents'],
        ];
    }

    /**
     * The quotation that waits for the Owner.
     *
     * @return array{id: int, name: string}|null
     */
    private static function review(Inquiry $inquiry): ?array
    {
        $latest = $inquiry->latestQuotation();

        return $latest?->state() === QuotationState::Waiting ? ['id' => $latest->id, 'name' => $latest->name()] : null;
    }
}
