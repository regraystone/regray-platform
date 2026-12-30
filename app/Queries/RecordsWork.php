<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\QuotationState;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\Quotation;
use App\Models\Schedule;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the Records Coordinator works on: paid orders to check, and answers given outside the app to record. */
class RecordsWork
{
    /** When the initial payment came in. */
    public const string PAID_AT = "(select max(h.changed_at) from inquiry_status_history h where h.inquiry_id = inquiries.id and h.status in ('partially_paid', 'fully_paid'))";

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Paid orders not checked yet, the longest waiting first.
     *
     * @return Builder<Inquiry>
     */
    public function toCheck(): Builder
    {
        return Inquiry::query()
            ->whereIn('status', InquiryStatus::paidAndWaiting())
            ->whereDoesntHave('orderVerification')
            ->orderByRaw(self::PAID_AT.' asc nulls last')
            ->orderBy('id');
    }

    /**
     * Quotations with a client who has no account, waiting for their answer.
     *
     * @return Collection<int, Quotation>
     */
    public function quotations(): Collection
    {
        return Collection::make(Quotation::query()
            ->whereNotNull('submitted_at')
            ->whereNull('withdrawn_at')
            ->whereDoesntHave('response')
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry
                ->whereNotIn('status', [InquiryStatus::ForRefund, InquiryStatus::Cancelled])
                ->whereHas('client', fn (Builder $client) => $client->whereNull('user_id')))
            ->with(['approval.decidedBy', 'createdBy', 'response', 'letters', 'inquiry.client.contacts', 'inquiry.projects.items.product.images.file', 'inquiry.staff.user', 'inquiry.quotations'])
            ->orderBy('id')
            ->get()
            ->all())
            ->filter(fn (Quotation $quotation): bool => $quotation->state() === QuotationState::WithClient)
            ->values();
    }

    /**
     * Site visits with a client who has no account, waiting for them to confirm.
     *
     * @return Collection<int, SiteVisit>
     */
    public function visits(): Collection
    {
        return Collection::make(SiteVisit::query()->open()
            ->where('starts_at', '>', now())
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry
                ->whereIn('status', InquiryStatus::open())
                ->whereHas('client', fn (Builder $client) => $client->whereNull('user_id')))
            ->with(['response', 'bookedBy', 'inquiry.client.contacts', 'inquiry.projects.items.product.images.file', 'inquiry.staff.user'])
            ->orderBy('starts_at')
            ->get()
            ->all())
            ->filter(fn (SiteVisit $visit): bool => $visit->state() === SiteVisitState::Waiting)
            ->values();
    }

    /**
     * Schedules waiting for the client: at once for a client with no account,
     * and after a day for one who has not answered in the app.
     *
     * @return Collection<int, Schedule>
     */
    public function schedules(): Collection
    {
        return Collection::make(Schedule::query()
            ->whereDoesntHave('response')
            ->whereRaw('version = (select max(s.version) from schedules s where s.inquiry_id = schedules.inquiry_id)')
            ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry
                ->whereIn('status', InquiryStatus::open())
                ->where('status', '!=', InquiryStatus::ForRefund))
            ->where(fn (Builder $query) => $query
                ->whereHas('inquiry.client', fn (Builder $client) => $client->whereNull('user_id'))
                ->orWhere('sent_at', '<=', now()->subDay()))
            ->with(['createdBy', 'projects.project', 'inquiry.client.contacts', 'inquiry.projects.items.product.images.file', 'inquiry.staff.user'])
            ->orderBy('sent_at')
            ->get()
            ->all());
    }

    /**
     * Every answer to record, the longest waiting first.
     *
     * @return Collection<int, Quotation|SiteVisit|Schedule>
     */
    public function answers(): Collection
    {
        return Collection::make($this->quotations()->all())->concat($this->visits()->all())->concat($this->schedules()->all())
            ->sortBy(fn (Quotation|SiteVisit|Schedule $item): int => self::since($item)?->getTimestamp() ?? 0)->values();
    }

    /** When the client could first answer. */
    public static function since(Quotation|SiteVisit|Schedule $item): ?CarbonInterface
    {
        return match (true) {
            $item instanceof Quotation => $item->approval?->decided_at,
            $item instanceof Schedule => $item->sent_at,
            default => $item->created_at,
        };
    }

    /** @return array{checks: int, answers: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'checks' => $this->toCheck()->count(),
            'answers' => $this->quotations()->count() + $this->visits()->count() + $this->schedules()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
