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
     * The columns Sales sees, and what waits for the Owner. Needs
     * SalesInquiryPresenter::LISTED, conversation, projects, refunds, staff.user, and the quotations
     * with their approval and response.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        return [
            ...SalesInquiryPresenter::listed($inquiry),
            'review' => self::review($inquiry),
            'chat_id' => $inquiry->conversation?->id,
            'team' => self::team($inquiry),
        ];
    }

    /**
     * Who works on it, while it is open. None before Marketing qualifies it.
     *
     * @return array{sales: array<string, mixed>, draftsman: array<string, mixed>}|null
     */
    private static function team(Inquiry $inquiry): ?array
    {
        $sales = $inquiry->assigned(Role::Sales);
        $draftsman = $inquiry->assigned(Role::Draftsman);

        return $sales === null || $draftsman === null || ! in_array($inquiry->status, InquiryStatus::open(), true)
            ? null
            : ['sales' => $sales->only(['id', 'name']), 'draftsman' => $draftsman->only(['id', 'name'])];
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
