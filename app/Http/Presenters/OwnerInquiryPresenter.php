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

        return [
            'next' => $sales['next']['text'],
            'steps' => $sales['steps'],
            'banner' => $sales['banner'],
            'review' => self::review($inquiry),
            'payments' => $sales['payments'],
            'quotations' => $sales['quotations'],
            'visits' => array_map(fn (array $visit): array => [...$visit, 'can_mark' => false, 'can_change' => false], $sales['visits']),
        ];
    }

    /**
     * The quotation or refund that waits for the Owner.
     *
     * @return array{url: string, title: string, button: string}|null
     */
    private static function review(Inquiry $inquiry): ?array
    {
        $latest = $inquiry->latestQuotation();

        $refund = $inquiry->refunds->firstWhere('decision', null);

        return match (true) {
            $refund !== null => ['url' => route('owner.refunds.show', $refund, absolute: false), 'title' => 'A refund of '.Money::pesos($refund->amount).' waits for your approval.', 'button' => 'Review refund'],
            $latest?->state() === QuotationState::Waiting => ['url' => route('owner.approvals.show', $latest, absolute: false), 'title' => "Quotation {$latest->name()} waits for your approval.", 'button' => "Review {$latest->name()}"],
            default => null,
        };
    }
}
