<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\JobOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the Operations Coordinator works on: checked orders that need a job order, and job orders a revision changed. */
class OperationsWork
{
    /** When the Records Coordinator approved the order. */
    public const string VERIFIED_AT = '(select v.verified_at from order_verifications v where v.inquiry_id = inquiries.id)';

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Checked orders with no job order out yet, the longest waiting first.
     * Drafts are among them.
     *
     * @return Builder<Inquiry>
     */
    public function toCreate(): Builder
    {
        return Inquiry::query()
            ->where('status', InquiryStatus::ForJobOrder)
            ->whereDoesntHave('jobOrder', fn (Builder $jobOrder) => $jobOrder->whereNotNull('issued_at'))
            ->orderByRaw(self::VERIFIED_AT.' asc nulls last')
            ->orderBy('id');
    }

    /**
     * Job orders that are out, where a revision the client approved changed
     * what to prepare.
     *
     * @return Collection<int, Inquiry>
     */
    public function toUpdate(): Collection
    {
        return Collection::make(Inquiry::query()
            ->whereNotIn('status', [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund])
            ->whereHas('jobOrder', fn (Builder $jobOrder) => $jobOrder->whereNotNull('issued_at'))
            // The approved quotation is not the one the job order was made from.
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('quotation_responses as r')
                ->join('quotations as q', 'q.id', '=', 'r.quotation_id')
                ->whereColumn('q.inquiry_id', 'inquiries.id')
                ->where('r.decision', 'approved')
                ->whereRaw('q.id not in (select qi.quotation_id from job_order_items ji join job_orders j on j.id = ji.job_order_id join quotation_items qi on qi.id = ji.quotation_item_id where j.inquiry_id = inquiries.id)'))
            ->with([...JobOrderService::LOAD, 'client'])
            ->orderBy('id')
            ->get()
            ->all())
            ->filter(fn (Inquiry $inquiry): bool => JobOrderService::needsUpdate($inquiry))
            ->values();
    }

    /**
     * Everything to make or update, the longest waiting first.
     *
     * @return Collection<int, Inquiry>
     */
    public function waiting(): Collection
    {
        return $this->toCreate()->with([...JobOrderService::LOAD, 'client', 'orderVerification'])->get()->toBase()
            ->concat($this->toUpdate())
            ->sortBy(fn (Inquiry $inquiry): int => JobOrderService::waitingSince($inquiry)?->getTimestamp() ?? 0)
            ->values();
    }

    /** @return array{job_orders: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'job_orders' => $this->toCreate()->count() + $this->toUpdate()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
