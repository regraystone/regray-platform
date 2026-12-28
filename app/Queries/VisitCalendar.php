<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\SiteVisitState;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Schedule;
use App\Models\ScheduleProject;
use App\Models\ShowroomBooking;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\InstallerService;
use App\Services\ScheduleService;
use App\Services\WorkNotifier;
use App\Support\DateRange;
use App\Support\LocalTime;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The visits, deliveries, project and installer days and target dates a staff member may see, for the calendar. Cancelled ones are left out. */
class VisitCalendar
{
    public function __construct(private readonly WorkNotifier $links) {}

    /**
     * @param  array<string, string>  $shown  The day and view the calendar is on, which the links keep.
     * @return list<array<string, mixed>>
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $marketing = $user->can(Permission::LeadsClaim->value);

        $showroom = ShowroomBooking::query()
            ->unless($user->can(Permission::InquiriesViewAll->value), fn (Builder $query) => $marketing
                ? $query->visibleTo($user)
                : $query->where('sales_id', $user->id))
            ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Expired])
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['lead.client', 'lead.inquiries.staff.user', 'sales'])
            ->get()
            ->map(fn (ShowroomBooking $visit): array => [
                ...$this->times($visit),
                'key' => "showroom-{$visit->id}",
                'kind' => 'showroom',
                'state' => match (true) {
                    $visit->status === BookingStatus::Attended => 'done',
                    $visit->status === BookingStatus::Confirmed => $visit->starts_at->isPast() ? 'mark' : 'confirmed',
                    default => 'waiting',
                },
                'client' => $visit->lead->client->full_name,
                'note' => 'Showroom visit'.($visit->inquiry() === null ? '' : ", {$visit->inquiry()->reference}"),
                'with' => $visit->sales?->name,
                'url' => match (true) {
                    $marketing => route('marketing.visits', ['visit' => $visit->id], absolute: false),
                    $user->can(Permission::BookingsConfirm->value) => route('sales.visits', ['visit' => $visit->id, ...$shown], absolute: false),
                    // A client who only booked a visit has no inquiry to open.
                    default => $visit->inquiry() === null ? null : $this->links->inquiryUrl($user, $visit->inquiry()),
                },
            ]);

        $sites = SiteVisit::query()
            ->whereIn('inquiry_id', $this->inquiries($user, $marketing)->select('id'))
            ->whereNull('cancelled_at')
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['inquiry.client', 'inquiry.staff.user', 'response'])
            ->get()
            ->map(fn (SiteVisit $visit): array => [
                ...$this->times($visit),
                'key' => "site-{$visit->id}",
                'kind' => 'site',
                'state' => match ($visit->state()) {
                    SiteVisitState::Visited => 'done',
                    SiteVisitState::Confirmed => $visit->canBeMarkedVisited() ? 'mark' : 'confirmed',
                    SiteVisitState::AnotherDate => 'another_date',
                    SiteVisitState::Passed => 'passed',
                    default => 'waiting',
                },
                'client' => $visit->inquiry->client->full_name,
                'note' => "Site visit, {$visit->inquiry->reference}",
                'with' => $visit->inquiry->staff->map(fn ($row): string => $row->user->name)->implode(' and '),
                'url' => $this->siteUrl($user, $visit, $shown),
            ]);

        // The date the client asked for. It has no time, so it comes first in its day.
        $targets = $this->inquiries($user, $marketing)
            ->whereIn('status', InquiryStatus::open())
            ->whereBetween('target_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with(['client', 'projects'])
            ->get()
            ->map(fn (Inquiry $inquiry): array => [
                'day' => $inquiry->target_date?->format('Y-m-d'),
                'start' => 0,
                'minutes' => 0,
                'time' => 'Target date',
                'ends' => null,
                'key' => "target-{$inquiry->id}",
                'kind' => 'target',
                'state' => 'target',
                'client' => $inquiry->client->full_name,
                'note' => "{$inquiry->reference}, {$inquiry->title()}",
                'with' => null,
                'url' => $this->links->inquiryUrl($user, $inquiry),
            ]);

        // A bar joins the days of one project, installer or long delivery. Anything else is its own.
        return array_values(Collection::make([...$showroom, ...$sites, ...$targets, ...$this->scheduled($user, $marketing, $from, $to)])
            ->map(fn (array $entry): array => ['bar' => $entry['key'], ...$entry])
            ->sortBy([['day', 'asc'], ['start', 'asc']])
            ->all());
    }

    /**
     * Deliveries, and each working day of a project, from the schedule in
     * force. A newer one still with the client shows as waiting.
     *
     * @return list<array<string, mixed>>
     */
    private function scheduled(User $user, bool $marketing, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $inquiries = $this->inquiries($user, $marketing)
            ->whereIn('status', InquiryStatus::open())
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->whereHas('schedules')
            ->with(['client', 'projects.service', 'installerAssignments.installer', 'statusHistory', 'schedules.response', 'schedules.projects.extraDays'])
            ->get();
        $days = WorkingDays::between($from, $to);
        $entries = [];

        foreach ($inquiries as $inquiry) {
            $approved = $inquiry->approvedSchedule();
            $waiting = ScheduleService::waiting($inquiry);
            $url = $this->links->inquiryUrl($user, $inquiry);
            $installer = ScheduleService::installer($inquiry);

            foreach (array_filter([$approved, $waiting]) as $schedule) {
                $state = $schedule->is($approved) ? 'confirmed' : 'waiting';
                $entries = [...$entries, ...self::delivery($schedule, $inquiry, $state, $url, $from, $to)];

                // Only the dates in force, so a project is not shown twice.
                if ($state !== 'confirmed') {
                    continue;
                }

                foreach ($schedule->projects as $row) {
                    $project = $inquiry->projects->firstWhere('id', $row->inquiry_project_id);

                    if ($project === null || $project->finished_at !== null) {
                        continue;
                    }

                    foreach ($this->workDays($row->starts_on, $row->ends_on, $from, $to, $days, self::extra($row)) as $day) {
                        $entries[] = [
                            'bar' => "project-{$row->id}",
                            'day' => $day->format('Y-m-d'),
                            'start' => 0,
                            'minutes' => 0,
                            'time' => $day->isSameDay($row->ends_on) ? 'Target completion' : 'Project',
                            'ends' => null,
                            'key' => "project-{$row->id}-{$day->format('Ymd')}",
                            'kind' => 'project',
                            'state' => 'project',
                            'client' => $inquiry->client->full_name,
                            'note' => "{$inquiry->reference}, {$project->name}, ".DateRange::of($row->starts_on, $row->ends_on),
                            'with' => null,
                            'url' => $url,
                        ];
                    }
                }
            }

            // The installer's days in force. New ones wait with the version the client checks.
            $installed = InstallerService::projects($inquiry);

            if ($installer === null || $installer->starts_on === null || $installer->ends_on === null || $installed->every(fn (InquiryProject $project): bool => $project->finished_at !== null)) {
                continue;
            }

            foreach ($this->workDays($installer->starts_on, $installer->ends_on, $from, $to, $days, ScheduleService::workedDaysOff($inquiry)) as $day) {
                $entries[] = [
                    'day' => $day->format('Y-m-d'),
                    'start' => 0,
                    'minutes' => 0,
                    'time' => 'Installer',
                    'ends' => null,
                    'key' => "installer-{$installer->id}-{$day->format('Ymd')}",
                    'bar' => "installer-{$installer->id}",
                    'kind' => 'installer',
                    'state' => $waiting === null || $waiting->installer_starts_on !== null ? 'confirmed' : 'waiting',
                    'client' => $installer->installer->name,
                    'note' => "{$inquiry->reference}, {$inquiry->title()} for {$inquiry->client->full_name}, ".DateRange::of($installer->starts_on, $installer->ends_on),
                    'with' => null,
                    'url' => $url,
                ];
            }
        }

        return $entries;
    }

    /**
     * A delivery within one day, at its time. One that goes on to other days
     * is on every day it covers, Sundays and holidays too, as it is on its way.
     *
     * @return list<array<string, mixed>>
     */
    private static function delivery(Schedule $schedule, Inquiry $inquiry, string $state, ?string $url, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $starts = LocalTime::from($schedule->delivery_starts_at);
        $ends = LocalTime::from($schedule->delivery_ends_at);
        // One that ends at midnight does not take the day after.
        $last = $ends->subSecond();
        $name = $inquiry->delivery_method === DeliveryMethod::Pickup ? 'Pickup' : 'Delivery';
        $entry = [
            'day' => $starts->format('Y-m-d'),
            'start' => $starts->hour * 60 + $starts->minute,
            'minutes' => (int) $starts->diffInMinutes($ends),
            'time' => $starts->format('g:i A'),
            'ends' => LocalTime::clock($ends),
            'key' => "delivery-{$schedule->id}",
            'kind' => 'delivery',
            'state' => $state,
            'client' => $inquiry->client->full_name,
            'note' => "{$name}, {$inquiry->reference}",
            'with' => null,
            'url' => $url,
        ];

        if ($starts->isSameDay($last)) {
            return $starts->between($from, $to) ? [$entry] : [];
        }

        $found = [];

        for ($day = $starts->max($from)->startOfDay(); $day->lte($last->min($to)); $day = $day->addDay()) {
            $found[] = [
                ...$entry,
                'bar' => $entry['key'],
                'day' => $day->format('Y-m-d'),
                'start' => 0,
                'minutes' => 0,
                'time' => $name,
                'ends' => null,
                'key' => "{$entry['key']}-{$day->format('Ymd')}",
                'note' => "{$entry['note']}, {$starts->format('M j, g:i A')} to {$ends->format('M j, g:i A')}",
            ];
        }

        return $found;
    }

    /**
     * The working days from one date to another that fall between the two
     * moments the calendar shows.
     *
     * @param  list<string>  $extra  Sundays and holidays added to the project.
     * @return list<CarbonImmutable>
     */
    private function workDays(CarbonInterface $starts, CarbonInterface $ends, CarbonImmutable $from, CarbonImmutable $to, WorkingDays $days, array $extra): array
    {
        $found = [];

        for ($day = CarbonImmutable::parse(max($starts->format('Y-m-d'), $from->format('Y-m-d'))); $day->format('Y-m-d') <= min($ends->format('Y-m-d'), $to->format('Y-m-d')); $day = $day->addDay()) {
            if ($days->isWorking($day, $extra)) {
                $found[] = $day;
            }
        }

        return $found;
    }

    /** @return list<string> */
    private static function extra(ScheduleProject $row): array
    {
        return array_values($row->extraDays->map(fn ($day): string => $day->work_date->format('Y-m-d'))->all());
    }

    /**
     * The inquiries the user can open.
     *
     * @return Builder<Inquiry>
     */
    private function inquiries(User $user, bool $marketing): Builder
    {
        return match (true) {
            $user->can(Permission::InquiriesViewAll->value) => Inquiry::query(),
            $marketing => Inquiry::query()->visibleTo($user),
            // From the steps their work starts at.
            $user->can(Permission::SchedulesManage->value) => Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::NotStarted)),
            $user->can(Permission::InstallersAssign->value) => Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::AssigningInstallers)),
            default => Inquiry::query()->assignedTo($user),
        };
    }

    /** @param  array<string, string>  $shown */
    private function siteUrl(User $user, SiteVisit $visit, array $shown): ?string
    {
        return $user->can(Permission::SiteVisitsManage->value)
            ? route('sales.visits', ['site' => $visit->id, ...$shown], absolute: false)
            : $this->links->inquiryUrl($user, $visit->inquiry);
    }

    /** @return array{day: string, start: int, minutes: int, time: string, ends: string} */
    private function times(ShowroomBooking|SiteVisit $visit): array
    {
        $local = LocalTime::from($visit->starts_at);

        return [
            'day' => $local->format('Y-m-d'),
            'start' => $local->hour * 60 + $local->minute,
            'minutes' => (int) $visit->starts_at->diffInMinutes($visit->ends_at),
            'time' => $local->format('g:i A'),
            'ends' => LocalTime::clock($visit->ends_at),
        ];
    }
}
