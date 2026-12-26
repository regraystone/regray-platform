<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the Installation Coordinator works on: orders whose job order is out and that wait for their installers. */
class InstallationWork
{
    /** When its job order went out. */
    public const string ISSUED_AT = '(select j.issued_at from job_orders j where j.inquiry_id = inquiries.id)';

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Orders at Assigning installers, the longest waiting first.
     *
     * @return Builder<Inquiry>
     */
    public function toAssign(): Builder
    {
        return Inquiry::query()
            ->where('status', InquiryStatus::AssigningInstallers)
            ->orderByRaw(self::ISSUED_AT.' asc nulls last')
            ->orderBy('id');
    }

    /**
     * What waits for the coordinator: orders to assign, and installers the
     * Project Coordinator asked to reassign.
     *
     * @return Builder<Inquiry>
     */
    public function toDo(): Builder
    {
        return Inquiry::query()->where(fn (Builder $query) => $query
            ->where('status', InquiryStatus::AssigningInstallers)
            ->orWhere(fn (Builder $asked) => $asked
                ->whereIn('status', InquiryStatus::open())
                ->where('status', '!=', InquiryStatus::ForRefund)
                ->whereHas('projects.assignments', fn (Builder $one) => $one->whereNull('removed_at')
                    ->whereHas('changeRequests', fn (Builder $request) => $request->whereNull('resolved_at')))));
    }

    /** @return array{assignments: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'assignments' => $this->toDo()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
