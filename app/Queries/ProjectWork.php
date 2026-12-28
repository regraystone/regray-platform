<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\ScheduleService;
use App\Support\LocalTime;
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
     * Those that wait for dates: none sent yet, the client asked for another
     * date, the dates passed before they answered, or the order is Delayed and
     * still has its old ones.
     *
     * @return Builder<Inquiry>
     */
    public function toSchedule(): Builder
    {
        return $this->open()
            ->where(fn (Builder $query) => $query->whereDoesntHave('schedules')->orWhereRaw(self::LATEST_ANSWER.' = ?', [ScheduleDecision::AnotherDate->value])->orWhereIn('inquiries.id', $this->lapsed())->orWhereIn('inquiries.id', $this->toDelay()));
    }

    /**
     * Those that are Delayed and need a new completion date, by the same rule as the lists.
     *
     * @return list<int>
     */
    private function toDelay(): array
    {
        return array_values($this->open()->where('status', InquiryStatus::Delayed)
            ->with(['projects', 'statusHistory', 'schedules.projects', 'schedules.response'])
            ->get()
            ->filter(fn (Inquiry $inquiry): bool => ScheduleService::needsNewCompletion($inquiry))
            ->map(fn (Inquiry $inquiry): int => $inquiry->id)->all());
    }

    /**
     * Those whose dates passed before the client answered, by the same rule as
     * the lists. Only orders with an unanswered version that has a past date
     * are read for it.
     *
     * @return list<int>
     */
    private function lapsed(): array
    {
        $today = LocalTime::now()->startOfDay();

        return array_values($this->open()
            ->whereHas('schedules', fn (Builder $schedule) => $schedule->whereDoesntHave('response')->where(fn (Builder $dates) => $dates
                ->where('delivery_starts_at', '<', $today->utc())
                ->orWhereHas('projects', fn (Builder $project) => $project->where('starts_on', '<', $today->format('Y-m-d')))))
            ->with(['projects', 'schedules.projects', 'schedules.response'])
            ->get()
            ->filter(fn (Inquiry $inquiry): bool => ScheduleService::lapsed($inquiry))
            ->map(fn (Inquiry $inquiry): int => $inquiry->id)->all());
    }

    /**
     * Those that wait for the coordinator, and those whose first dates the
     * client is checking. One with an approved version stays with the
     * coordinator, since its work goes on. Orders to set dates for come first,
     * then the overdue and those that need a new completion date, the other
     * delayed, those on hold, and the longest waiting.
     *
     * @return array{waiting: Collection<int, Inquiry>, with_client: Collection<int, Inquiry>}
     */
    public function lists(): array
    {
        [$client, $waiting] = $this->open()->with(['client', 'projects', 'statusHistory', 'schedules.projects', 'schedules.response'])->orderBy('id')->get()
            ->sortBy([
                fn (Inquiry $a, Inquiry $b): int => self::rank($a) <=> self::rank($b),
                fn (Inquiry $a, Inquiry $b): int => self::since($a) <=> self::since($b),
            ])
            ->partition(fn (Inquiry $inquiry): bool => ! ScheduleService::needsDates($inquiry) && $inquiry->approvedSchedule() === null);

        return ['waiting' => $waiting->values(), 'with_client' => $client->values()];
    }

    /** Since when it waits as it is now. Reads projects, statusHistory, schedules.projects and schedules.response. */
    public static function since(Inquiry $inquiry): ?CarbonInterface
    {
        $latest = $inquiry->latestSchedule();

        return match (true) {
            ScheduleService::needsDates($inquiry) => $latest?->response->responded_at ?? ($latest === null ? null : ScheduleService::lapses($inquiry, $latest)) ?? $inquiry->statusHistory->where('status', InquiryStatus::NotStarted)->min('changed_at'),
            $inquiry->approvedSchedule() === null => $latest?->sent_at,
            ScheduleService::needsNewCompletion($inquiry) => ScheduleService::delayedSince($inquiry),
            ScheduleService::overdue($inquiry) => LocalTime::parse((string) $inquiry->approvedSchedule()->endsOn()?->format('Y-m-d'))->addDay(),
            // Work under way: since it has this status.
            default => $inquiry->statusHistory->sortByDesc('id')->first()?->changed_at,
        };
    }

    private static function rank(Inquiry $inquiry): int
    {
        return match (true) {
            ScheduleService::needsDates($inquiry) => 0,
            ScheduleService::needsNewCompletion($inquiry), ScheduleService::overdue($inquiry) => 1,
            $inquiry->status === InquiryStatus::Delayed => 2,
            $inquiry->status === InquiryStatus::OnHold => 3,
            default => 4,
        };
    }

    /**
     * Those whose projects are all finished, which only have to be completed.
     *
     * @return Builder<Inquiry>
     */
    public function toComplete(): Builder
    {
        return $this->open()->where('status', '!=', InquiryStatus::OnHold)
            ->whereHas('projects')
            ->whereDoesntHave('projects', fn (Builder $project) => $project->whereNull('finished_at'));
    }

    /**
     * Those that wait for the coordinator, as lists() splits them. The others wait for the client's first yes.
     *
     * @return Builder<Inquiry>
     */
    private function waiting(): Builder
    {
        return $this->open()->where(fn (Builder $query) => $query
            ->whereDoesntHave('schedules')
            ->orWhereRaw(self::LATEST_ANSWER.' is not null')
            ->orWhereIn('inquiries.id', $this->lapsed())
            ->orWhereHas('schedules.response', fn (Builder $answer) => $answer->where('decision', ScheduleDecision::Approved)));
    }

    /** @return array{projects: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'projects' => $this->waiting()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
