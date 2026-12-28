<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\ScheduleDecision;
use App\Enums\SiteVisitState;
use App\Http\Presenters\PaymentPresenter;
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
use App\Support\LocalTime;
use App\Support\PaymentLedger;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The schedules a person may see, for the calendar: visits, deliveries, project
 * and installation days, target completions and target dates. What their role may
 * not see never leaves here, as docs/system-documentation.md lists under
 * Calendar. Cancelled ones are left out.
 */
class VisitCalendar
{
    private const array ALL = ['showroom', 'site', 'delivery', 'project', 'installer', 'completion', 'target'];

    /** What the policy, the links and the windows read. */
    private const array LOAD = [
        'client', 'lead', 'staff.user', 'statusHistory', 'quotations.response', 'projects.service', 'siteVisits',
        'installerAssignments.installer', 'schedules.response', 'schedules.projects.extraDays',
    ];

    public function __construct(private readonly WorkNotifier $links) {}

    /**
     * The kinds a person can see, for the legend.
     *
     * @return list<string>
     */
    public static function kinds(User $user): array
    {
        return match (self::role($user)) {
            'client' => array_values(array_diff(self::ALL, ['installer'])),
            'owner', 'marketing', 'sales' => self::ALL,
            'accounting' => ['delivery', 'completion'],
            'draftsman', 'coordinator' => array_values(array_diff(self::ALL, ['showroom'])),
            default => [],
        };
    }

    /** The line under the title of the staff's page. */
    public static function intro(User $user): string
    {
        return match (self::role($user)) {
            'owner' => 'Every visit, delivery, project and target date.',
            'marketing' => 'The visits and schedules of the leads you claimed.',
            'sales' => 'Your showroom visits, and the schedules of the inquiries assigned to you.',
            'accounting' => 'Deliveries and target completions, which tell you when the next billing statement is due.',
            'draftsman' => 'The site visits and schedules of the inquiries assigned to you.',
            default => 'The schedules of every claimed inquiry.',
        };
    }

    /**
     * @param  array<string, string>  $shown  The day the calendar is on, which the links keep.
     * @return array{visits: list<array<string, mixed>>, windows: array<string, array<string, mixed>>}
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $kinds = self::kinds($user);
        $entries = [];

        foreach ([
            ...(in_array('showroom', $kinds, true) ? $this->showroom($user, $from, $to, $shown) : []),
            ...(in_array('site', $kinds, true) ? $this->sites($user, $from, $to, $shown) : []),
            ...(in_array('target', $kinds, true) ? $this->targets($user, $from, $to) : []),
            ...$this->scheduled($user, $from, $to, $shown),
        ] as $entry) {
            if (in_array($entry['visit']['kind'], $kinds, true)) {
                $entries[] = $entry;
            }
        }

        $visits = [];
        $windows = [];

        foreach ($entries as ['visit' => $visit, 'days' => $days, 'window' => $window]) {
            foreach ($days as $day) {
                $visits[] = [...$visit, 'key' => "{$visit['bar']}-{$day}", 'day' => $day];
            }

            if ($days !== []) {
                $windows[$visit['bar']] = $window;
            }
        }

        return [
            'visits' => array_values(Collection::make($visits)->sortBy([['day', 'asc'], ['start', 'asc']])->all()),
            'windows' => $windows,
        ];
    }

    /** Whose calendar it is. Anyone else sees nothing. */
    private static function role(User $user): ?string
    {
        return match (true) {
            ! $user->isStaff() => 'client',
            $user->can(Permission::InquiriesViewAll->value) => 'owner',
            $user->can(Permission::LeadsClaim->value) => 'marketing',
            $user->can(Permission::BookingsConfirm->value) => 'sales',
            $user->can(Permission::PaymentsManage->value) => 'accounting',
            $user->hasRole(Role::Draftsman->value) => 'draftsman',
            $user->canAny([Permission::OrdersVerify->value, Permission::JobOrdersCreate->value, Permission::InstallersAssign->value, Permission::MaterialsRelease->value, Permission::SchedulesManage->value]) => 'coordinator',
            default => null,
        };
    }

    /**
     * The inquiries whose schedules the person sees. Seeing a date does not
     * open the inquiry, which InquiryPolicy decides.
     *
     * @return Builder<Inquiry>
     */
    private function inquiries(User $user): Builder
    {
        $query = Inquiry::query()->where('status', '!=', InquiryStatus::Cancelled);

        match (self::role($user)) {
            'client' => $query->whereHas('client', fn (Builder $client) => $client->where('user_id', $user->id)),
            'owner' => null,
            'marketing' => $query->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id)),
            'accounting' => $query->accepted(),
            'coordinator' => $query->whereHas('lead', fn (Builder $lead) => $lead->whereNotNull('owner_id')),
            default => $query->assignedTo($user),
        };

        return $query;
    }

    /**
     * @param  array<string, string>  $shown
     * @return list<array<string, mixed>>
     */
    private function showroom(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $role = self::role($user);
        $query = ShowroomBooking::query()
            ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Expired])
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['lead.client', 'lead.owner', 'lead.inquiries.staff.user', 'lead.inquiries.projects', 'lead.inquiries.lead', 'sales']);

        match ($role) {
            'owner' => null,
            'marketing' => $query->whereHas('lead', fn (Builder $lead) => $lead->where('owner_id', $user->id)),
            'client' => $query->whereHas('lead.client', fn (Builder $client) => $client->where('user_id', $user->id)),
            default => $query->where('sales_id', $user->id),
        };

        return array_values($query->get()->map(function (ShowroomBooking $visit) use ($user, $role, $shown): array {
            $inquiry = $visit->inquiry();
            $isClient = $role === 'client';
            [$state, $word] = match (true) {
                $visit->status === BookingStatus::Attended => ['done', 'Attended'],
                $visit->status === BookingStatus::Confirmed => $visit->starts_at->isPast() && ! $isClient ? ['attention', 'To mark'] : ['confirmed', null],
                default => ['waiting', $isClient ? 'Waiting for our answer' : 'Waiting'],
            };

            return $this->entry("showroom-{$visit->id}", 'showroom', $state, $word, [
                ...self::times($visit->starts_at, $visit->ends_at),
                'name' => 'Showroom visit',
                'who' => $isClient ? 'At the showroom' : $visit->lead->client->full_name,
                // Sales answers and marks it in its own window.
                'url' => $role === 'sales' ? route('sales.visits', ['visit' => $visit->id, ...$shown], absolute: false) : null,
            ], [LocalTime::from($visit->starts_at)->format('Y-m-d')], [
                'title' => $isClient ? 'Showroom visit' : $visit->lead->client->full_name,
                'when' => self::span($visit->starts_at, $visit->ends_at),
                'text' => $inquiry === null ? ($isClient ? 'At the showroom' : 'No inquiry yet') : "{$inquiry->reference}, {$inquiry->title()}",
                'rows' => [
                    ['When', self::span($visit->starts_at, $visit->ends_at)],
                    $isClient
                        ? ['You will meet', $state === 'waiting' ? null : $visit->sales?->name]
                        : ['Assigned to', $visit->sales->name ?? 'Nobody yet'],
                    ['Assigned by', $isClient || $visit->sales === null || $visit->lead->owner === null ? null : "{$visit->lead->owner->name}, Marketing"],
                ],
                'url' => $isClient || $inquiry === null ? null : $this->open($user, $inquiry),
                'action' => $role === 'marketing' ? ['label' => 'Open visit', 'url' => route('marketing.visits', ['visit' => $visit->id], absolute: false)] : null,
            ]);
        })->all());
    }

    /**
     * @param  array<string, string>  $shown
     * @return list<array<string, mixed>>
     */
    private function sites(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $role = self::role($user);
        $isClient = $role === 'client';

        return array_values(SiteVisit::query()
            ->whereIn('inquiry_id', $this->inquiries($user)->select('id'))
            ->whereNull('cancelled_at')
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->with(['response', ...array_map(fn (string $one): string => "inquiry.{$one}", self::LOAD)])
            ->get()
            ->map(function (SiteVisit $visit) use ($user, $role, $isClient, $shown): array {
                $inquiry = $visit->inquiry;
                $visitState = $visit->state();
                [$state, $word] = match (true) {
                    $visitState === SiteVisitState::Visited => ['done', 'Done'],
                    $visitState === SiteVisitState::Confirmed => $visit->canBeMarkedVisited() && ! $isClient ? ['attention', 'To mark'] : ['confirmed', null],
                    $visitState === SiteVisitState::AnotherDate => $isClient ? ['waiting', 'We will set another date'] : ['attention', 'Another date asked'],
                    $visitState === SiteVisitState::Passed => $isClient ? ['waiting', 'We will set another date'] : ['attention', 'Not confirmed in time'],
                    default => ['waiting', $isClient ? 'Waiting for you' : 'Waiting'],
                };

                return $this->entry("site-{$visit->id}", 'site', $state, $word, [
                    ...self::times($visit->starts_at, $visit->ends_at),
                    'name' => 'Site visit',
                    'who' => self::who($inquiry, $isClient),
                    // Sales moves and marks it in its own window, and the client confirms it in theirs.
                    'url' => match (true) {
                        $role === 'sales' => route('sales.visits', ['site' => $visit->id, ...$shown], absolute: false),
                        $isClient && $visitState === SiteVisitState::Waiting => route('client.calendar', ['visit' => $visit->id, ...$shown], absolute: false),
                        default => null,
                    },
                ], [LocalTime::from($visit->starts_at)->format('Y-m-d')], [
                    ...$this->about($user, $inquiry),
                    'when' => self::span($visit->starts_at, $visit->ends_at),
                    'rows' => [
                        [$visitState === SiteVisitState::AnotherDate ? 'Date now' : 'When', self::span($visit->starts_at, $visit->ends_at)],
                        ['Who goes', $inquiry->staff->map(fn ($row): string => $row->user->name)->implode(' and ')],
                        [$isClient ? 'You prefer' : 'Client prefers', $visitState === SiteVisitState::AnotherDate ? $visit->response?->prefers() : null],
                        [$isClient ? 'Your reason' : 'Their reason', $visitState === SiteVisitState::AnotherDate ? $visit->response?->reason : null],
                        [$isClient ? 'Your target date' : "Client's target date", self::day($inquiry->target_date)],
                    ],
                    // The same ones RecordsWork::visits() lists.
                    'action' => $visitState === SiteVisitState::Waiting && $inquiry->client->user_id === null && in_array($inquiry->status, InquiryStatus::open(), true)
                        ? self::record($user, "visit-{$visit->id}")
                        : null,
                ]);
            })->all());
    }

    /**
     * The dates the clients asked for.
     *
     * @return list<array<string, mixed>>
     */
    private function targets(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $isClient = self::role($user) === 'client';

        return array_values($this->inquiries($user)
            ->whereIn('status', InquiryStatus::open())
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->whereBetween('target_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->with(self::LOAD)
            ->get()
            ->map(function (Inquiry $inquiry) use ($user, $isClient): array {
                $visit = $inquiry->siteVisits->first(fn (SiteVisit $one): bool => $one->cancelled_at === null);

                return $this->entry("target-{$inquiry->id}", 'target', 'confirmed', null, [
                    'name' => $isClient ? 'Your target date' : 'Target date',
                    'who' => self::who($inquiry, $isClient),
                ], [(string) $inquiry->target_date?->format('Y-m-d')], [
                    ...$this->about($user, $inquiry),
                    'when' => (string) self::day($inquiry->target_date),
                    'rows' => [
                        [$isClient ? 'Your target date' : 'Date asked for', self::day($inquiry->target_date)],
                        ['Site visit', $visit === null ? null : self::span($visit->starts_at, $visit->ends_at)],
                        ['Sales', $inquiry->assigned(Role::Sales)?->name],
                    ],
                ]);
            })->all());
    }

    /**
     * Everything planned: from the schedule in force, and beside it the new
     * dates that wait for the client.
     *
     * @param  array<string, string>  $shown
     * @return list<array<string, mixed>>
     */
    private function scheduled(User $user, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        [$first, $last] = [$from->format('Y-m-d'), $to->format('Y-m-d')];
        $inquiries = $this->inquiries($user)
            ->where('status', '!=', InquiryStatus::ForRefund)
            ->whereHas('schedules')
            // Only those with anything in what the calendar shows.
            ->where(fn (Builder $any) => $any
                ->whereHas('schedules', fn (Builder $one) => $one->where('delivery_starts_at', '<=', $to->utc())->where('delivery_ends_at', '>=', $from->utc()))
                ->orWhereHas('schedules', fn (Builder $one) => $one->where('installer_starts_on', '<=', $last)->where('installer_ends_on', '>=', $first))
                ->orWhereHas('schedules.projects', fn (Builder $row) => $row->where('starts_on', '<=', $last)->where('ends_on', '>=', $first))
                ->orWhereHas('projects', fn (Builder $project) => $project->where('started_at', '<=', $to->utc())->where('finished_at', '>=', $from->utc()))
                ->orWhereHas('installerAssignments', fn (Builder $row) => $row->where('starts_on', '<=', $last)->where('ends_on', '>=', $first)))
            ->with([...self::LOAD, ...(self::role($user) === 'accounting' ? PaymentLedger::LOAD : [])])
            ->get();
        $found = [];

        if ($inquiries->isEmpty()) {
            return [];
        }

        // Dates outside what is shown count too, for the length of the work in the windows.
        $days = WorkingDays::between($from->subDays(WorkingDays::MAX), $to->addDays(WorkingDays::MAX));

        foreach ($inquiries as $inquiry) {
            $found = [...$found, ...$this->planned($user, $inquiry, $days, $from, $to, $shown)];
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $shown
     * @return list<array<string, mixed>>
     */
    private function planned(User $user, Inquiry $inquiry, WorkingDays $days, CarbonImmutable $from, CarbonImmutable $to, array $shown): array
    {
        $role = self::role($user);
        $kinds = self::kinds($user);
        $isClient = $role === 'client';
        $approved = $inquiry->approvedSchedule();
        $latest = $inquiry->latestSchedule();
        $refused = $latest?->response?->decision === ScheduleDecision::AnotherDate ? $latest->response : null;
        $lapsed = ScheduleService::lapsed($inquiry);
        // Dates the client turned down or let pass stay until new ones come. Beside approved ones, only the staff see them.
        $isOver = $refused !== null || $lapsed;
        $waiting = $isOver && $isClient && $approved !== null ? null : ($refused === null ? ScheduleService::waiting($inquiry) : $latest);
        $answer = $isClient && $waiting !== null && ! $isOver ? route('client.calendar', ['schedule' => $inquiry->reference, ...$shown], absolute: false) : null;
        $asked = match (true) {
            $isClient => ['waiting', $isOver ? 'We will send you new dates' : 'Waiting for you'],
            $refused !== null => ['attention', 'Another date asked'],
            $lapsed => ['attention', 'Not confirmed in time'],
            default => ['waiting', 'Waiting'],
        };
        $isLocked = ScheduleService::locked($inquiry) !== null;
        // What the windows of these dates add.
        $open = [
            'note' => match (true) {
                $refused !== null => $isClient ? 'You asked for another date. We will send you new ones.' : 'The client asked for another date. The Project Coordinator sends new ones.',
                $lapsed => $isClient ? 'These dates passed before you answered. We will send you new ones.' : 'These dates passed before the client answered. The Project Coordinator sends new ones.',
                default => $isClient ? null : 'These dates wait for the client’s approval.',
            },
            'rows' => [
                [$isClient ? 'You prefer' : 'Client prefers', $refused?->prefers(), null],
                [$isClient ? 'Your reason' : 'Their reason', $refused?->reason, null],
            ],
            'action' => match (true) {
                $isLocked => null,
                $isOver && $user->can(Permission::SchedulesManage->value) => ['label' => 'Set new dates', 'url' => route('project.projects.show', ['inquiry' => $inquiry, 'dates' => 1], absolute: false)],
                // The same ones RecordsWork::schedules() lists.
                $refused === null && $waiting !== null && ($inquiry->client->user_id === null || $waiting->sent_at->lte(now()->subDay())) => self::record($user, "schedule-{$waiting->id}"),
                default => null,
            },
        ];
        $pay = $role === 'accounting' ? self::payment($inquiry) : ['rows' => [], 'note' => null];
        // The work in force, unless it is done.
        $going = match ($inquiry->status) {
            InquiryStatus::OnHold => ['hold', 'On hold'],
            InquiryStatus::Delayed => ['delayed', 'Delayed'],
            default => ['confirmed', null],
        };
        $installer = ScheduleService::installer($inquiry);
        $installed = InstallerService::projects($inquiry);
        $about = $this->about($user, $inquiry);
        $who = self::who($inquiry, $isClient);
        $isPickup = $inquiry->delivery_method === DeliveryMethod::Pickup;
        $reason = $isClient || ! in_array($inquiry->status, [InquiryStatus::OnHold, InquiryStatus::Delayed], true) ? null
            : $inquiry->statusHistory->sortBy([['changed_at', 'desc'], ['id', 'desc']])->first(fn ($row): bool => $row->status === $inquiry->status)?->reason;

        // A window never says more than the person's calendar shows.
        $rows = fn (array $rows): array => array_values(array_filter($rows, fn (array $row): bool => $row[2] === null || in_array($row[2], $kinds, true)));
        $summary = fn (Schedule $schedule): array => $rows([
            [$isPickup ? 'Pickup' : 'Delivery', self::span($schedule->delivery_starts_at, $schedule->delivery_ends_at), 'delivery'],
            ['Project days', self::span($schedule->projects->min('starts_on'), $schedule->endsOn(), false), 'project'],
            ['Installer', $installer?->installer->name, 'installer'],
            ['Target completion', self::day($schedule->endsOn()), 'completion'],
            [$isClient ? 'Your target date' : "Client's target date", self::day($inquiry->target_date), 'target'],
        ]);
        $late = [
            ['New completion', $waiting === null || $inquiry->status !== InquiryStatus::Delayed ? null : self::day($waiting->endsOn()).match (true) {
                $refused !== null => ', another date asked',
                $lapsed => ', not confirmed in time',
                default => ', waiting for the client',
            }, 'completion'],
            ['Reason', $reason, null],
        ];
        $note = match (true) {
            $isClient => null,
            $inquiry->status === InquiryStatus::OnHold => 'The dates stay, but no work happens while it is on hold.',
            $reason !== null => 'Only staff can read the reason.',
            default => null,
        };
        $found = [];

        foreach (array_filter([$approved, $waiting]) as $schedule) {
            $isWaiting = ! $schedule->is($approved);

            // New dates that did not move are already there.
            if ($isWaiting && $approved !== null && $approved->delivery_starts_at->equalTo($schedule->delivery_starts_at) && $approved->delivery_ends_at->equalTo($schedule->delivery_ends_at)) {
                continue;
            }

            [$state, $word] = match (true) {
                $isWaiting => $asked,
                $schedule->delivery_ends_at->isPast() => ['done', 'Done'],
                default => $going,
            };
            [$times, $on] = self::delivery($schedule, $from, $to);
            $found[] = $this->entry("delivery-{$schedule->id}", 'delivery', $state, $word, [
                ...$times, 'name' => $isPickup ? 'Pickup' : 'Delivery', 'who' => $who, 'url' => $isWaiting ? $answer : null,
            ], $on, [
                ...$about,
                'when' => (string) self::span($schedule->delivery_starts_at, $schedule->delivery_ends_at),
                'rows' => [...$summary($schedule), ...$rows([...($isWaiting ? $open['rows'] : []), ...($state === 'hold' ? $late : []), ...$pay['rows']])],
                'note' => match (true) {
                    $isWaiting => $open['note'],
                    $state === 'hold' => $note,
                    default => $pay['note'],
                },
                'action' => $isWaiting ? $open['action'] : null,
            ]);
        }

        foreach ($inquiry->projects as $project) {
            $row = $approved?->of($project);
            $new = $waiting?->of($project);
            $label = ['name' => $isClient ? 'Project days' : $project->name, 'who' => $isClient ? $project->name : $who];
            $inside = $installer !== null && $installed->contains('id', $project->id) ? $installer->installer->name : null;

            if ($project->finished_at !== null) {
                $started = self::date($project->started_at ?? $project->finished_at);
                $finished = self::date($project->finished_at);
                // The days it was really worked on, a Sunday it began or ended on too.
                $on = self::workDays($started, $finished, $from, $to, $days, [$started->format('Y-m-d'), $finished->format('Y-m-d'), ...self::extra($row)]);
                $found[] = $this->entry("project-done-{$project->id}", 'project', 'done', 'Done', $label, $on, [
                    ...$about,
                    'when' => (string) self::span($started, $finished, false),
                    'rows' => $rows([
                        ['Project', $project->name, null],
                        ['Planned dates', $row === null ? null : self::span($row->starts_on, $row->ends_on, false), null],
                        ['Actual dates', self::span($started, $finished, false), null],
                        ['Installer', $inside, 'installer'],
                    ]),
                ]);

                continue;
            }

            $covered = [];

            if ($row !== null) {
                $covered = self::workDays($row->starts_on, $row->ends_on, $from, $to, $days, self::extra($row));
                $found[] = $this->entry("project-{$row->id}", 'project', $going[0], $going[1], $label, $covered, [
                    ...$about,
                    'when' => (string) self::span($row->starts_on, $row->ends_on, false),
                    'rows' => $rows([
                        ['Project', $project->name, null],
                        [$going[0] === 'delayed' && ! $isClient ? 'Approved dates' : 'Dates', self::span($row->starts_on, $row->ends_on, false), null],
                        ['Working days', self::length($days, $row->starts_on, $row->ends_on, self::extra($row)), null],
                        ['Installer', $inside, 'installer'],
                        ['Target completion', self::day($approved->endsOn()), 'completion'],
                        ...$late,
                    ]),
                    'note' => $note,
                ]);
            }

            if ($new !== null) {
                $found[] = $this->entry("project-{$new->id}", 'project', $asked[0], $asked[1], [...$label, 'url' => $answer], array_values(array_diff(self::workDays($new->starts_on, $new->ends_on, $from, $to, $days, self::extra($new)), $covered)), [
                    ...$about,
                    'when' => (string) self::span($new->starts_on, $new->ends_on, false),
                    'rows' => $rows([
                        ['Project', $project->name, null],
                        ['New dates', self::span($new->starts_on, $new->ends_on, false), null],
                        ['Approved dates', $row === null ? null : self::span($row->starts_on, $row->ends_on, false), null],
                        ['Installer', $inside, 'installer'],
                        ['New completion', self::day($waiting->endsOn()), 'completion'],
                        ...$open['rows'],
                    ]),
                    'note' => $open['note'],
                    'action' => $open['action'],
                ]);
            }
        }

        $found = [...$found, ...$this->completion($user, $inquiry, $approved, $waiting, $going, $asked, $answer, $rows, $late, $note, $about, $who, $from, $to, $open, $pay)];

        if ($installer !== null && in_array('installer', $kinds, true)) {
            $names = $installed->pluck('name')->implode(', ');
            $isDone = $installed->every(fn (InquiryProject $project): bool => $project->finished_at !== null);
            $extra = ScheduleService::workedDaysOff($inquiry);
            $offNew = [];

            foreach ($waiting->projects ?? [] as $row) {
                $offNew = [...$offNew, ...self::extra($row)];
            }

            $covered = [];

            // Until a schedule is approved, the days of the installer wait with it.
            foreach ([
                ["installer-{$installer->id}", $installer->starts_on, $installer->ends_on, match (true) {
                    $isDone => ['done', 'Done'],
                    $approved === null => $asked,
                    default => $going,
                }],
                ...($waiting === null || $isDone ? [] : [["installer-new-{$waiting->id}", $waiting->installer_starts_on, $waiting->installer_ends_on, $asked]]),
            ] as [$bar, $starts, $ends, [$state, $word]]) {
                if ($starts === null || $ends === null) {
                    continue;
                }

                $isNew = str_starts_with($bar, 'installer-new');
                $isAsked = ! $isDone && ($isNew || $approved === null);
                $off = $isNew ? $offNew : $extra;
                $on = array_values(array_diff(self::workDays($starts, $ends, $from, $to, $days, $off), $covered));
                $covered = $on;
                $found[] = $this->entry($bar, 'installer', $state, $word, ['name' => 'Installation', 'who' => $installer->installer->name], $on, [
                    ...$about,
                    'when' => (string) self::span($starts, $ends, false),
                    'rows' => $rows([
                        ['Installer', $installer->installer->name, null],
                        [$isNew ? 'New dates' : 'Dates', self::span($starts, $ends, false), null],
                        ['Working days', self::length($days, $starts, $ends, $off), null],
                        [$installed->count() === 1 ? 'Project' : 'Projects', $names, null],
                        ...($state === 'hold' || $state === 'delayed' ? $late : []),
                        ...($isAsked ? $open['rows'] : []),
                    ]),
                    'note' => match (true) {
                        $isAsked => $open['note'],
                        $state === 'hold' || $state === 'delayed' => $note,
                        default => null,
                    },
                    'action' => $isAsked ? $open['action'] : null,
                ]);
            }
        }

        return $found;
    }

    /**
     * When the whole order is to be done, once for each inquiry: the approved
     * date, and a new one that waits for the client.
     *
     * @param  array{0: string, 1: string|null}  $going
     * @param  array{0: string, 1: string|null}  $asked
     * @param  callable(list<array{0: string, 1: string|null, 2: string|null}>): list<array<int, string|null>>  $rows
     * @param  list<array{0: string, 1: string|null, 2: string|null}>  $late
     * @param  array<string, mixed>  $about
     * @param  array{note: string|null, rows: list<array{0: string, 1: string|null, 2: null}>, action: array{label: string, url: string}|null}  $open
     * @param  array{note: string|null, rows: list<array{0: string, 1: string|null, 2: null}>}  $pay
     * @return list<array<string, mixed>>
     */
    private function completion(User $user, Inquiry $inquiry, ?Schedule $approved, ?Schedule $waiting, array $going, array $asked, ?string $answer, callable $rows, array $late, ?string $note, array $about, string $who, CarbonImmutable $from, CarbonImmutable $to, array $open, array $pay): array
    {
        $isClient = self::role($user) === 'client';
        $ends = $approved?->endsOn();
        $new = $waiting?->endsOn();
        $left = $inquiry->projects->whereNull('finished_at');
        $within = fn (CarbonInterface $day): array => $day->format('Y-m-d') >= $from->format('Y-m-d') && $day->format('Y-m-d') <= $to->format('Y-m-d') ? [$day->format('Y-m-d')] : [];
        $label = ['name' => 'Target completion', 'who' => $who];
        $found = [];

        if ($approved !== null && $ends !== null) {
            $isOverdue = ! $isClient && ScheduleService::overdue($inquiry);
            $isDone = $left->isEmpty() && $inquiry->projects->isNotEmpty();
            $on = $isDone ? self::date($inquiry->projects->max('finished_at')) : $ends;
            [$state, $word] = match (true) {
                $isDone => ['done', 'Done'],
                $isOverdue => ['attention', 'Overdue'],
                default => $going,
            };
            $last = $approved->projects->sortByDesc('ends_on')->first();
            $lastProject = $inquiry->projects->firstWhere('id', $last?->inquiry_project_id);
            $by = (int) CarbonImmutable::parse($ends->format('Y-m-d'))->diffInDays(CarbonImmutable::parse(LocalTime::now()->format('Y-m-d')));
            $found[] = $this->entry("completion-{$approved->id}", 'completion', $state, $word, $label, $within($on), [
                ...$about,
                'when' => (string) self::day($on),
                'rows' => $rows([
                    ['Target completion', self::day($ends), null],
                    ['Finished', $isDone ? self::day($on) : null, null],
                    ...($isOverdue ? [
                        [$left->count() === 1 ? 'Project' : 'Projects', $left->pluck('name')->implode(', ').', not finished', 'project'],
                        ['Overdue by', $by === 1 ? '1 day' : "{$by} days", null],
                    ] : [
                        ['Last project', $lastProject?->name, 'project'],
                        ['Project days', $last === null ? null : self::span($last->starts_on, $last->ends_on, false), 'project'],
                        ...($isDone ? [] : $late),
                    ]),
                    ...$pay['rows'],
                ]),
                'note' => $isOverdue ? 'The client does not see that it is overdue.' : ($isDone ? $pay['note'] : ($note ?? $pay['note'])),
                'action' => $isOverdue && $user->can(Permission::SchedulesManage->value)
                    ? ['label' => 'Change the dates', 'url' => route('project.projects.show', ['inquiry' => $inquiry, 'dates' => 1], absolute: false)]
                    : null,
            ]);
        }

        if ($waiting !== null && $new !== null && $new->format('Y-m-d') !== $ends?->format('Y-m-d')) {
            $found[] = $this->entry("completion-{$waiting->id}", 'completion', $asked[0], $asked[1], [...$label, 'url' => $answer], $within($new), [
                ...$about,
                'when' => (string) self::day($new),
                'rows' => $rows([
                    ['New completion', self::day($new), null],
                    ['Approved completion', self::day($ends), null],
                    ...$open['rows'],
                    ...$pay['rows'],
                ]),
                'note' => $open['note'],
                'action' => $open['action'],
            ]);
        }

        return $found;
    }

    /**
     * The page where the Records Coordinator records the answer.
     *
     * @return array{label: string, url: string}|null
     */
    private static function record(User $user, string $item): ?array
    {
        return $user->can(Permission::ApprovalsRecord->value)
            ? ['label' => 'Record the answer', 'url' => route('records.approvals', ['item' => $item], absolute: false)]
            : null;
    }

    /**
     * What the client pays next, for Accounting. The names of the steps are
     * free text, so the calendar cannot tell which day a step belongs to.
     *
     * @return array{note: string|null, rows: list<array{0: string, 1: string|null, 2: null}>}
     */
    private static function payment(Inquiry $inquiry): array
    {
        $ledger = PaymentLedger::of($inquiry);
        $due = PaymentPresenter::due($ledger);

        return $due === null ? ['note' => null, 'rows' => [['Next payment', 'Nothing due', null]]] : [
            'note' => $ledger->request === null ? 'Its billing statement is not sent yet.' : 'Its billing statement was sent, and waits for the payment.',
            'rows' => [['Next payment', $due['label'], null], ['Amount due', $due['amount'], null]],
        ];
    }

    /**
     * One schedule, the days it is drawn on, and its window. Rows without a
     * value are left out.
     *
     * @param  array<string, mixed>  $more
     * @param  list<string>  $days
     * @param  array<string, mixed>  $window
     * @return array{visit: array<string, mixed>, days: list<string>, window: array<string, mixed>}
     */
    private function entry(string $bar, string $kind, string $state, ?string $word, array $more, array $days, array $window): array
    {
        $rows = [];

        foreach ($window['rows'] as $row) {
            if (($row[1] ?? '') !== '') {
                $rows[] = [$row[0], $row[1]];
            }
        }

        // Why there is no link stays, whatever else the note says.
        $note = implode(' ', array_filter([$window['note'] ?? null, $window['closed'] ?? null]));
        unset($window['closed']);

        return [
            'visit' => ['bar' => $bar, 'kind' => $kind, 'state' => $state, 'word' => $word, 'start' => 0, 'minutes' => 0, 'time' => null, 'url' => null, ...$more],
            'days' => $days,
            'window' => ['url' => null, 'action' => null, ...$window, 'rows' => $rows, 'note' => $note === '' ? null : $note],
        ];
    }

    /**
     * The top of the window of an inquiry's schedule, and the inquiry itself
     * for who can open it.
     *
     * @return array{title: string, text: string, url: string|null, closed: string|null}
     */
    private function about(User $user, Inquiry $inquiry): array
    {
        if (self::role($user) === 'client') {
            return ['title' => $inquiry->title(), 'text' => $inquiry->reference, 'url' => null, 'closed' => null];
        }

        $url = $this->open($user, $inquiry);

        return [
            'title' => $inquiry->client->full_name,
            'text' => "{$inquiry->reference}, {$inquiry->title()}",
            'url' => $url,
            'closed' => $url === null ? 'You can open this inquiry once it reaches your step.' : null,
        ];
    }

    private function open(User $user, Inquiry $inquiry): ?string
    {
        return $user->can('view', $inquiry) ? $this->links->inquiryUrl($user, $inquiry) : null;
    }

    private static function who(Inquiry $inquiry, bool $isClient): string
    {
        return $isClient ? $inquiry->title() : $inquiry->client->full_name;
    }

    /**
     * A delivery within one day, at its time. One that goes on to other days
     * is on every day it covers, Sundays and holidays too, as it is on its way.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function delivery(Schedule $schedule, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $starts = LocalTime::from($schedule->delivery_starts_at);
        // One that ends at midnight does not take the day after.
        $last = LocalTime::from($schedule->delivery_ends_at)->subSecond();

        if ($starts->isSameDay($last)) {
            return [self::times($schedule->delivery_starts_at, $schedule->delivery_ends_at), $starts->between($from, $to) ? [$starts->format('Y-m-d')] : []];
        }

        $found = [];

        for ($day = $starts->max($from)->startOfDay(); $day->lte($last->min($to)); $day = $day->addDay()) {
            $found[] = $day->format('Y-m-d');
        }

        return [[], $found];
    }

    /**
     * The working days from one date to another that fall between the two
     * moments the calendar shows.
     *
     * @param  list<string>  $extra  Sundays and holidays worked.
     * @return list<string>
     */
    private static function workDays(CarbonInterface $starts, CarbonInterface $ends, CarbonImmutable $from, CarbonImmutable $to, WorkingDays $days, array $extra): array
    {
        $found = [];

        for ($day = CarbonImmutable::parse(max($starts->format('Y-m-d'), $from->format('Y-m-d'))); $day->format('Y-m-d') <= min($ends->format('Y-m-d'), $to->format('Y-m-d')); $day = $day->addDay()) {
            if ($days->isWorking($day, $extra)) {
                $found[] = $day->format('Y-m-d');
            }
        }

        return $found;
    }

    /**
     * "3 working days".
     *
     * @param  list<string>  $extra
     */
    private static function length(WorkingDays $days, CarbonInterface $starts, CarbonInterface $ends, array $extra): string
    {
        $count = $days->count($starts, $ends, $extra);

        return $count === 1 ? '1 working day' : "{$count} working days";
    }

    /**
     * The Sundays and holidays worked on a project.
     *
     * @return list<string>
     */
    private static function extra(?ScheduleProject $row): array
    {
        return $row === null ? [] : array_values($row->extraDays->map(fn ($day): string => $day->work_date->format('Y-m-d'))->all());
    }

    /** @return array{start: int, minutes: int, time: string} */
    private static function times(CarbonInterface $starts, CarbonInterface $ends): array
    {
        $local = LocalTime::from($starts);

        return ['start' => $local->hour * 60 + $local->minute, 'minutes' => (int) $starts->diffInMinutes($ends), 'time' => $local->format('g:i A')];
    }

    /** The day of a moment in Philippine time, as a date without one. */
    private static function date(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::parse(LocalTime::from($moment)->format('Y-m-d'));
    }

    /** "Wed, Jan 20", with the year when it is not this one. */
    public static function day(?CarbonInterface $day): ?string
    {
        return $day?->format($day->year === LocalTime::now()->year ? 'D, M j' : 'D, M j, Y');
    }

    /** "Tue, Jan 12, 10:00 AM to 12:00 PM", or by the day "Wed, Jan 13 to Wed, Jan 20". */
    public static function span(?CarbonInterface $starts, ?CarbonInterface $ends, bool $timed = true): ?string
    {
        if ($starts === null || $ends === null) {
            return null;
        }

        [$from, $to] = $timed ? [LocalTime::from($starts), LocalTime::from($ends)] : [$starts, $ends];

        return match (true) {
            ! $timed => $from->isSameDay($to) ? (string) self::day($from) : self::day($from).' to '.self::day($to),
            $from->isSameDay($to) => self::day($from).", {$from->format('g:i A')} to {$to->format('g:i A')}",
            default => self::day($from).", {$from->format('g:i A')} to ".self::day($to).", {$to->format('g:i A')}",
        };
    }
}
