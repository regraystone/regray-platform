<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the Project Coordinator works on: orders whose materials are all released, from their schedule to completion. */
class ProjectWork
{
    /** When every material was first released. */
    public const string READY_AT = "(select min(h.changed_at) from inquiry_status_history h where h.inquiry_id = inquiries.id and h.status = 'not_started')";

    /** The client's answer to the version they saw last, if any. */
    private const string LATEST_ANSWER = '(select r.decision from schedules s left join schedule_responses r on r.schedule_id = s.id
        where s.inquiry_id = inquiries.id order by s.version desc limit 1)';

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Every order that reached its schedule.
     *
     * @return Builder<Inquiry>
     */
    public function reached(): Builder
    {
        return Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::NotStarted));
    }

    /**
     * Those still in progress.
     *
     * @return Builder<Inquiry>
     */
    public function open(): Builder
    {
        return $this->reached()->whereIn('status', InquiryStatus::open());
    }

    /**
     * Those that wait for dates: none sent yet, or the client asked for another date.
     *
     * @return Builder<Inquiry>
     */
    public function toSchedule(): Builder
    {
        return $this->open()
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->where(fn (Builder $query) => $query->whereDoesntHave('schedules')->orWhereRaw(self::LATEST_ANSWER.' = ?', [ScheduleDecision::AnotherDate->value]));
    }

    /** @return array{projects: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'projects' => $this->open()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
