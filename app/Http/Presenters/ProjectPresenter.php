<?php

namespace App\Http\Presenters;

use App\Enums\DeliveryMethod;
use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\InstallerAssignment;
use App\Models\Schedule;
use App\Models\ScheduleExtraDay;
use App\Models\ScheduleProject;
use App\Queries\ProjectWork;
use App\Services\InstallerService;
use App\Services\MaterialReleaseService;
use App\Services\PrivateFiles;
use App\Services\ProgressService;
use App\Services\ScheduleService;
use App\Support\DateRange;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** The Project Coordinator's pages: the lists of orders, and the order that is open. */
class ProjectPresenter
{
    public const array LOAD = [
        ...ScheduleService::LOAD,
        'address.barangay.city.province', 'projects.photos', 'projects.items.product.images.file',
        'schedules.createdBy', 'schedules.response.recordedBy',
    ];

    /** The delivery times offered, every half hour. */
    private const array TIMES = ['07:00', '17:30'];

    /**
     * One of the two lists. Needs what ProjectWork::lists() loads.
     *
     * @return array<string, mixed>
     */
    public static function card(Inquiry $inquiry): array
    {
        $done = $inquiry->projects->whereNotNull('finished_at')->count();
        [$kind, $amount] = match (true) {
            $inquiry->latestSchedule() === null => ['Schedule', 'Set the dates'],
            ScheduleService::needsDates($inquiry) => ['New dates', ScheduleService::lapsed($inquiry) ? 'The dates passed' : 'Another date asked'],
            $inquiry->approvedSchedule() === null => ['Dates sent', 'Client is checking'],
            ScheduleService::needsNewCompletion($inquiry) => [$inquiry->status->label(), 'Needs a new completion date'],
            ScheduleService::overdue($inquiry) => ['Overdue', 'Was due '.$inquiry->approvedSchedule()->endsOn()?->format('M j')],
            default => [$inquiry->status->label(), "{$done} of {$inquiry->projects->count()} finished"],
        };

        return [
            'url' => route('project.projects.show', $inquiry, absolute: false),
            'kind' => $kind,
            'waiting' => self::waited($inquiry),
            'heading' => $inquiry->reference,
            'who' => "{$inquiry->client->full_name}, {$inquiry->title()}",
            'amount' => $amount,
        ];
    }

    /**
     * The order that is open on Projects. Needs LOAD and MaterialReleaseService::LOAD.
     *
     * @return array<string, mixed>
     */
    public static function order(Inquiry $inquiry): array
    {
        $latest = $inquiry->latestSchedule();
        $approved = $inquiry->approvedSchedule();
        // Dates that have passed no longer wait for the client.
        $lapsed = ScheduleService::lapsed($inquiry);
        $waiting = $lapsed ? null : ScheduleService::waiting($inquiry);
        $shown = $waiting ?? $approved ?? $latest;
        $stage = match (true) {
            ScheduleService::locked($inquiry) !== null => 'closed',
            $approved !== null => 'work',
            $latest === null => 'schedule',
            $waiting !== null => 'sent',
            default => 'another',
        };
        $late = match (true) {
            ScheduleService::needsNewCompletion($inquiry) => 'needs_date',
            ScheduleService::overdue($inquiry) => 'overdue',
            default => null,
        };

        return [
            'stage' => $stage,
            'badge' => match ($stage) {
                'schedule' => ['label' => 'To schedule', 'tone' => 'slate'],
                'sent' => ['label' => 'Dates sent', 'tone' => 'amber'],
                'another' => ['label' => $lapsed ? 'Dates passed' : 'Another date asked', 'tone' => 'rose'],
                default => match ($late) {
                    'needs_date' => ['label' => 'Needs a new completion date', 'tone' => 'rose'],
                    'overdue' => ['label' => 'Overdue', 'tone' => 'rose'],
                    default => InquiryPresenter::status($inquiry),
                },
            },
            'late' => $late,
            'due' => $approved?->endsOn()?->format('M j'),
            'line' => "For {$inquiry->client->full_name}".self::line($inquiry, $stage),
            'note' => self::note($inquiry, $stage),
            'timeline' => $shown === null ? null : self::timeline($inquiry, $shown),
            'planned_finish' => $shown?->endsOn()?->format('M j, Y'),
            'sent' => $waiting === null || $stage === 'closed' ? null : LocalTime::shortDay($waiting->sent_at).', '.LocalTime::clock($waiting->sent_at),
            'schedule' => self::schedule($inquiry),
            'progress' => self::progress($inquiry),
        ];
    }

    /**
     * Its progress: each project, the status and completing the order. Needs LOAD and MaterialReleaseService::LOAD.
     *
     * @return array<string, mixed>
     */
    public static function progress(Inquiry $inquiry): array
    {
        $approved = $inquiry->approvedSchedule();
        $latest = $inquiry->latestSchedule();
        $installer = ScheduleService::installer($inquiry)?->installer->name;
        $choices = ProgressService::choices($inquiry);
        $left = $inquiry->projects->whereNull('finished_at')->count();
        $locked = ProgressService::locked($inquiry);
        $before = ProgressService::before($inquiry);
        $paused = ProgressService::paused($inquiry) !== null;
        $unpaid = ProgressService::unpaid($inquiry);
        $blocked = $locked === null && $left === 0 ? ProgressService::unsettled($inquiry) : null;

        return [
            'reference' => $inquiry->reference,
            'status' => InquiryPresenter::status($inquiry),
            'locked' => $locked,
            'state' => self::state($inquiry),
            'choices' => array_map(fn (InquiryStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'needs_reason' => in_array($status, ProgressService::WITH_REASON, true),
            ], $choices),
            // After Delayed or On hold, the order goes back to where it was.
            'back_to' => in_array($before, $choices, true) ? $before->value : null,
            // The rest of the initial payment, which holds new work after a revision raised it.
            'unpaid' => $unpaid,
            'can_complete' => $locked === null && $left === 0 && $blocked === null,
            // Why it cannot be completed though every project is finished.
            'blocked' => $blocked,
            'left' => $left,
            'projects' => $inquiry->projects->map(function (InquiryProject $project) use ($approved, $latest, $installer, $locked, $paused, $unpaid): array {
                $dates = $approved?->of($project);
                $planned = $latest?->of($project);

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'photo' => QuotationPresenter::photo($project),
                    'state' => match (true) {
                        $project->finished_at !== null => ['label' => 'Finished', 'tone' => 'green'],
                        $project->started_at !== null => ['label' => 'In progress', 'tone' => 'yellow'],
                        default => ['label' => 'Not started', 'tone' => 'slate'],
                    },
                    'line' => collect([
                        match (true) {
                            $project->finished_at !== null => 'Finished '.LocalTime::from($project->finished_at)->format('F j'),
                            $project->started_at !== null => 'Started '.LocalTime::from($project->started_at)->format('F j'),
                            $dates !== null => 'Starts '.$dates->starts_on->format('F j'),
                            $planned === null => 'No dates yet',
                            $latest->response === null => 'Planned '.DateRange::of($planned->starts_on, $planned->ends_on).', not approved yet',
                            default => 'Was planned '.DateRange::of($planned->starts_on, $planned->ends_on),
                        },
                        $dates === null || $project->finished_at !== null ? null : 'Target '.$dates->ends_on->format('F j'),
                        $project->service->isInstalled() ? $installer : null,
                    ])->filter()->join('. ').'.',
                    'photos' => array_values($project->photos->map(fn ($file): array => PrivateFiles::present($file))->all()),
                    'can_start' => $locked === null && ! $paused && $unpaid === null && $project->started_at === null && $project->finished_at === null,
                    'can_finish' => $locked === null && ! $paused && ($unpaid === null || $project->started_at !== null) && $project->finished_at === null,
                    'can_undo_start' => $locked === null && $project->started_at !== null && $project->finished_at === null,
                    'can_undo_finish' => $locked === null && $project->finished_at !== null,
                ];
            })->all(),
        ];
    }

    /**
     * Its schedule, with what the form starts with. Needs LOAD and MaterialReleaseService::LOAD.
     *
     * @return array<string, mixed>
     */
    public static function schedule(Inquiry $inquiry): array
    {
        $today = LocalTime::now()->startOfDay();
        $latest = $inquiry->latestSchedule();
        $approved = $inquiry->approvedSchedule();
        $inForce = ScheduleService::inForce($inquiry);
        $form = self::form($inquiry, ScheduleService::installer($inquiry));
        $address = $inquiry->address;
        $installer = ScheduleService::installer($inquiry);
        $installed = InstallerService::projects($inquiry)->pluck('id')->all();

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target_date' => $inquiry->target_date?->format('Y-m-d'),
            'pickup' => $inquiry->delivery_method === DeliveryMethod::Pickup,
            'locked' => ScheduleService::locked($inquiry),
            'needs_reason' => $approved !== null,
            'must_send' => ScheduleService::mustSend($inquiry, $form),
            'outstanding' => MaterialReleaseService::outstanding($inquiry),
            'delivery_settled' => $inForce !== null && ScheduleService::deliverySettled($inquiry) ? 'Done '.LocalTime::shortDay($inForce->delivery_ends_at) : null,
            'site' => [
                'address' => $address?->line(),
                'contact' => $address === null ? null : (trim(collect([$address->contact_name, $address->contact_phone === null ? null : PhoneNumber::display($address->contact_phone)])->filter()->join(', ')) ?: null),
                'pinned' => $address?->latitude !== null && $address->longitude !== null,
                // The pin when there is one, otherwise a search for the address.
                'map' => match (true) {
                    $address === null => null,
                    $address->latitude !== null && $address->longitude !== null => "https://www.google.com/maps/search/?api=1&query={$address->latitude},{$address->longitude}",
                    default => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address->line()),
                },
            ],
            'state' => self::state($inquiry),
            'projects' => $inquiry->projects->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'installed' => in_array($project->id, $installed, true),
                'settled' => $project->finished_at === null ? null : 'Finished '.LocalTime::shortDay($project->finished_at),
            ])->all(),
            'installer' => $installer === null ? null : [
                'id' => $installer->id,
                'name' => $installer->installer->name,
                'phone' => $installer->installer->phone === null ? null : PhoneNumber::display($installer->installer->phone),
                'change_asked' => InstallerService::changeAsked($inquiry)?->reason,
            ],
            'form' => $form,
            // Also those before today, for the work under way.
            'holidays' => self::holidays(ScheduleService::firstDay($inquiry), $today->addDays(WorkingDays::MAX * 2)),
            'bookings' => ScheduleService::bookings($inquiry)->all(),
            'times' => self::times(),
            'versions' => $inquiry->schedules->sortByDesc('version')->map(fn (Schedule $schedule): array => [
                'name' => $schedule->name(),
                'sent' => LocalTime::shortDay($schedule->sent_at).', '.LocalTime::clock($schedule->sent_at),
                'by' => $schedule->createdBy->name,
                'delivery' => ScheduleService::deliveryText($schedule),
                'done' => $schedule->endsOn()?->format('D, M j, Y'),
                'reason' => $schedule->reason,
                'answer' => self::answer($schedule),
                'in_force' => $approved?->is($schedule) ?? false,
            ])->values()->all(),
            'today' => $today->format('Y-m-d'),
            'max_hours' => ScheduleService::MAX_HOURS,
            'max_days' => WorkingDays::MAX,
        ];
    }

    /**
     * What the form starts with: the version new dates start from, or the next
     * working day. A date that passed before the client approved it cannot be
     * sent again, so it starts on the next working day too.
     *
     * @return array<string, mixed>
     */
    private static function form(Inquiry $inquiry, ?InstallerAssignment $installer): array
    {
        $first = LocalTime::now()->addDay()->startOfDay();
        $days = ScheduleService::days($inquiry);
        $start = $first;

        while (! $days->isWorking($start)) {
            $start = $start->addDay();
        }

        $inForce = ScheduleService::inForce($inquiry);
        $basis = ScheduleService::basis($inquiry);
        $delivery = ScheduleService::deliverySettled($inquiry) ? $inForce : $basis;
        $today = LocalTime::now()->format('Y-m-d');
        $leaves = $delivery === null ? null : LocalTime::from($delivery->delivery_starts_at)->format('Y-m-d');
        // No project starts before a delivery that moves.
        $earliest = $leaves !== null && $leaves < $today ? $start->format('Y-m-d') : $today;
        $passed = fn (string $date): bool => $date < $earliest && $inquiry->approvedSchedule() === null;

        $projects = $inquiry->projects->map(function (InquiryProject $project) use ($basis, $inForce, $days, $start, $passed): array {
            $row = ($project->finished_at === null ? $basis : $inForce)?->of($project);
            $extra = $row === null ? [] : self::extra($row);
            $isPassed = $row !== null && $passed($row->starts_on->format('Y-m-d'));

            return [
                'id' => $project->id,
                'starts_on' => $row === null || $isPassed ? $start->format('Y-m-d') : $row->starts_on->format('Y-m-d'),
                'days' => (string) ($row === null ? 1 : max(1, $days->count($row->starts_on, $row->ends_on, $extra))),
                'extra' => $isPassed ? [] : $extra,
            ];
        })->all();

        // Until they have dates of their own, the installer works on all of the projects' days.
        $span = $installer === null ? null : ScheduleService::span($inquiry, collect($projects)->mapWithKeys(function (array $row) use ($days): array {
            $starts = CarbonImmutable::parse($row['starts_on']);

            return [$row['id'] => ['starts_on' => $starts, 'ends_on' => $days->end($starts, (int) $row['days'], $row['extra']), 'extra' => $row['extra']]];
        })->all());
        $set = ScheduleService::installerDays($inquiry, $basis);
        $starts = $set['starts_on'] ?? $span['starts_on'] ?? null;

        // One who takes over work under way cannot start in the past.
        if ($starts !== null && $set === null && $starts->format('Y-m-d') < LocalTime::now()->format('Y-m-d')) {
            $starts = $start;
        }

        $ends = $set['ends_on'] ?? $span['ends_on'] ?? null;

        // Before versions kept them, their days moved with a change that the client turned down.
        if ($set !== null && $span !== null && ($starts->lt($span['starts_on']) || $ends->gt($span['ends_on']))) {
            [$starts, $ends] = [$span['starts_on'], $span['ends_on']];
        }

        return [
            'delivery_date' => $leaves === null || $passed($leaves) ? $start->format('Y-m-d') : $leaves,
            'delivery_time' => $delivery === null ? '09:00' : LocalTime::from($delivery->delivery_starts_at)->format('H:i'),
            'delivery_hours' => (string) ($delivery === null ? 2 : max(1, (int) round($delivery->delivery_starts_at->diffInMinutes($delivery->delivery_ends_at) / 60))),
            'projects' => $projects,
            'installer' => $starts === null || $ends === null ? null : [
                'starts_on' => $starts->format('Y-m-d'),
                'days' => (string) max(1, $days->count($starts, $ends, $span['extra'] ?? [])),
            ],
            'reason' => '',
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private static function times(): array
    {
        $times = [];

        for ($at = CarbonImmutable::parse(self::TIMES[0]); $at->format('H:i') <= self::TIMES[1]; $at = $at->addMinutes(30)) {
            $times[] = ['value' => $at->format('H:i'), 'label' => $at->format('g:i A')];
        }

        return $times;
    }

    /**
     * Where the schedule stands with the client.
     *
     * @return array{label: string, tone: string, text: string}
     */
    private static function state(Inquiry $inquiry): array
    {
        $latest = $inquiry->latestSchedule();
        $approved = $inquiry->approvedSchedule();

        return match (true) {
            $latest === null => ['label' => 'Not sent', 'tone' => 'slate', 'text' => 'Set the dates, then send them to the client. Work starts only after they approve.'],
            ScheduleService::lapsed($inquiry) => ['label' => 'Dates passed', 'tone' => 'rose', 'text' => "The dates of {$latest->name()} passed before the client answered. Send them new dates.".($approved === null ? '' : " Until then, {$approved->name()} stays in force.")],
            $latest->response === null => ['label' => 'With the client', 'tone' => 'amber', 'text' => $approved === null
                ? "{$latest->name()} was sent ".LocalTime::since($latest->sent_at).'. The client is checking the dates.'
                : "{$latest->name()} was sent ".LocalTime::since($latest->sent_at).". Until the client approves it, {$approved->name()} stays in force."],
            $latest->response->decision === ScheduleDecision::AnotherDate => ['label' => 'Another date asked', 'tone' => 'rose', 'text' => 'The client asked for another date: '.rtrim($latest->response->said() ?? 'no reason given', '.').'. Send them new dates.'],
            default => ['label' => 'Approved', 'tone' => 'green', 'text' => "The client approved {$latest->name()}. A change to the dates needs a reason and their approval again."],
        };
    }

    /** @return array{label: string, tone: string, reason: string|null, when: string, by: string|null}|null */
    private static function answer(Schedule $schedule): ?array
    {
        $response = $schedule->response;

        if ($response === null) {
            return null;
        }

        return [
            'label' => $response->decision->label(),
            'tone' => $response->decision === ScheduleDecision::Approved ? 'green' : 'rose',
            'reason' => $response->said(),
            'when' => LocalTime::shortDay($response->responded_at),
            'by' => $response->recordedBy === null ? null : "Recorded by {$response->recordedBy->name}",
        ];
    }

    /** Delayed or On hold. */
    private static function held(Inquiry $inquiry): bool
    {
        return in_array($inquiry->status, ProgressService::WITH_REASON, true);
    }

    /** "2 days", since it waits as it is now. */
    private static function waited(Inquiry $inquiry): ?string
    {
        return ProjectWork::since($inquiry)?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
    }

    /** What happened last, after the client's name: " · sent Dec 26, waiting 2 days". */
    private static function line(Inquiry $inquiry, string $stage): string
    {
        $latest = $inquiry->latestSchedule();
        $history = $inquiry->statusHistory->sortByDesc('id')->first();
        [$text, $at] = match (true) {
            $stage === 'closed' => [$inquiry->status === InquiryStatus::ForRefund ? 'for refund since' : lcfirst($inquiry->status->label()), $history?->changed_at],
            $stage === 'schedule' => ['materials released', ProjectWork::since($inquiry)],
            $stage === 'sent' => ['sent', $latest?->sent_at],
            $stage === 'another' => $latest?->response === null ? ['sent', $latest?->sent_at] : ['asked', $latest->response->responded_at],
            self::held($inquiry) => [lcfirst($inquiry->status->label()).' since', $history?->changed_at],
            default => ['client approved the dates', $inquiry->approvedSchedule()?->response?->responded_at],
        };

        if ($at === null) {
            return '';
        }

        return " · {$text} ".($stage === 'another' ? LocalTime::since($at) : LocalTime::shortDay($at)).($stage === 'sent' ? ', waiting '.self::waited($inquiry) : '');
    }

    /**
     * Why it is delayed or on hold, or why it needs other dates.
     *
     * @return array{title: string, text: string}|null
     */
    private static function note(Inquiry $inquiry, string $stage): ?array
    {
        $reason = $inquiry->statusHistory->sortByDesc('id')->first()?->reason;
        $answer = $inquiry->latestSchedule()?->response;

        return match (true) {
            $stage === 'closed' => null,
            $stage !== 'another' && self::held($inquiry) && $reason !== null => ['title' => $inquiry->status === InquiryStatus::Delayed ? 'Why it is delayed' : 'Why it is on hold', 'text' => $reason],
            // These also when an approved version stays in force meanwhile.
            ScheduleService::lapsed($inquiry) => ['title' => 'The dates have passed', 'text' => "They passed before {$inquiry->client->full_name} answered. Send new dates."],
            $answer?->decision === ScheduleDecision::AnotherDate => ['title' => "{$inquiry->client->full_name} asked for another date", 'text' => $answer->said() ?? 'No reason given.'],
            default => null,
        };
    }

    /**
     * The dates of one version, with the installer's days in it.
     *
     * @return array<string, mixed>
     */
    private static function timeline(Inquiry $inquiry, Schedule $schedule): array
    {
        $days = ScheduleService::days($inquiry);
        $from = LocalTime::from($schedule->delivery_starts_at);
        $to = LocalTime::from($schedule->delivery_ends_at);
        $installer = ScheduleService::installer($inquiry);
        $projects = [];

        foreach ($inquiry->projects as $project) {
            $row = $schedule->of($project);

            if ($row !== null) {
                $projects[] = [
                    'name' => $project->name,
                    'from' => $row->starts_on->format('Y-m-d'),
                    'to' => $row->ends_on->format('Y-m-d'),
                    'days' => $days->count($row->starts_on, $row->ends_on, self::extra($row)),
                ];
            }
        }

        $delivery = ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'text' => $from->format('M j').', '.ScheduleService::takes($schedule)];
        $set = ScheduleService::installerDays($inquiry, $schedule);
        $person = $installer === null || $set === null ? null : [
            'name' => $installer->installer->name,
            'from' => $set['starts_on']->format('Y-m-d'),
            'to' => $set['ends_on']->format('Y-m-d'),
        ];
        $drawn = collect([$delivery, $person, ...$projects])->filter();

        return [
            'delivery' => $delivery,
            'projects' => $projects,
            'installer' => $person,
            // In whole weeks, as they are drawn.
            'holidays' => self::holidays(
                CarbonImmutable::parse((string) $drawn->min('from'))->startOfWeek(CarbonInterface::MONDAY),
                CarbonImmutable::parse((string) $drawn->max('to'))->endOfWeek(CarbonInterface::SUNDAY),
            ),
        ];
    }

    /** @return list<array{date: string, name: string}> */
    private static function holidays(CarbonInterface $from, CarbonInterface $to): array
    {
        return array_values(Holiday::query()->whereBetween('holiday_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->orderBy('holiday_date')->get()->map(fn (Holiday $day): array => ['date' => $day->holiday_date->format('Y-m-d'), 'name' => $day->name])->all());
    }

    /** @return list<string> The Sundays and holidays worked, as "Y-m-d". */
    private static function extra(ScheduleProject $row): array
    {
        return array_values($row->extraDays->map(fn (ScheduleExtraDay $day): string => $day->work_date->format('Y-m-d'))->all());
    }
}
