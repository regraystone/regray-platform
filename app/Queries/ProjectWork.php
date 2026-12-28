<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\ScheduleService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What the Project Coordinator works on: orders whose materials are all released, from their schedule to completion. */
class ProjectWork
{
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
     * Those still in progress. One at For refund waits for others, so it is not here.
     *
     * @return Builder<Inquiry>
     */
    public function open(): Builder
    {
        return $this->reached()->whereIn('status', InquiryStatus::open())->where('status', '!=', InquiryStatus::ForRefund);
    }

    /**
     * Those that wait for dates: none sent yet, or the client asked for another date.
     *
     * @return Builder<Inquiry>
     */
    public function toSchedule(): Builder
    {
        return $this->open()
            ->where(fn (Builder $query) => $query->whereDoesntHave('schedules')->orWhereRaw(self::LATEST_ANSWER.' = ?', [ScheduleDecision::AnotherDate->value]));
    }

    /**
     * Those that wait for the coordinator, and those whose first dates the
     * client is checking. One with an approved version stays with the
     * coordinator, since its work goes on. Orders to set dates for come first,
     * then the delayed, those on hold, and the longest waiting.
     *
     * @return array{waiting: Collection<int, Inquiry>, with_client: Collection<int, Inquiry>}
     */
    public function lists(): array
    {
        [$client, $waiting] = $this->open()->with(['client', 'projects', 'statusHistory', 'schedules.response'])->orderBy('id')->get()
            ->sortBy([
                fn (Inquiry $a, Inquiry $b): int => self::rank($a) <=> self::rank($b),
                fn (Inquiry $a, Inquiry $b): int => self::since($a) <=> self::since($b),
            ])
            ->partition(fn (Inquiry $inquiry): bool => ScheduleService::waiting($inquiry) !== null && $inquiry->approvedSchedule() === null);

        return ['waiting' => $waiting->values(), 'with_client' => $client->values()];
    }

    /** Since when it waits as it is now. Reads statusHistory and schedules.response. */
    public static function since(Inquiry $inquiry): ?CarbonInterface
    {
        $latest = $inquiry->latestSchedule();

        return match (true) {
            ScheduleService::needsDates($inquiry) => $latest?->response->responded_at ?? $inquiry->statusHistory->where('status', InquiryStatus::NotStarted)->min('changed_at'),
            $inquiry->approvedSchedule() === null => $latest?->sent_at,
            // Work under way: since it has this status.
            default => $inquiry->statusHistory->sortByDesc('id')->first()?->changed_at,
        };
    }

    private static function rank(Inquiry $inquiry): int
    {
        return match (true) {
            ScheduleService::needsDates($inquiry) => 0,
            $inquiry->status === InquiryStatus::Delayed => 1,
            $inquiry->status === InquiryStatus::OnHold => 2,
            default => 3,
        };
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
