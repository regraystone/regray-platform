<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Events\ConversationUpdated;
use App\Exceptions\ActionBlocked;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\InstallerChangeRequest;
use App\Models\Schedule;
use App\Models\ScheduleExtraDay;
use App\Models\ScheduleProject;
use App\Models\User;
use App\Policies\InquiryPolicy;
use App\Support\DateRange;
use App\Support\LocalTime;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Project Coordinator's schedule. Once every material is released, they
 * set the delivery, a start and a length in working days for each project,
 * and the dates of the installer, who does every project. The whole inquiry has one
 * schedule, which the client approves or answers with another date. A change
 * to the dates is a new version, which the client approves again, and the
 * approved one stays in force until then. The installer's days change with it,
 * once it is approved. On their own they are internal, so they change at once.
 */
class ScheduleService
{
    /** What it reads. */
    public const array LOAD = [
        'statusHistory', 'client.user', 'staff.user', 'projects.service',
        'installerAssignments.installer', 'installerAssignments.changeRequests',
        'schedules.projects.extraDays', 'schedules.response',
    ];

    /** The longest delivery, in hours: 90 days. Every hour counts, also at night and on Sundays and holidays. */
    public const int MAX_HOURS = 2160;

    /** Where all work on an inquiry has stopped. */
    private const array CLOSED = [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund];

    public function __construct(private readonly AuditLogger $audit, private readonly ConversationService $chats, private readonly WorkNotifier $notifier) {}

    /** Why its schedule cannot change now, or null when it can. Reads statusHistory. */
    public static function locked(Inquiry $inquiry): ?string
    {
        return match (true) {
            ! InquiryPolicy::reachedSchedule($inquiry) => "{$inquiry->reference} still waits for its materials, so it has no schedule yet.",
            in_array($inquiry->status, self::CLOSED, true) => "{$inquiry->reference} is at {$inquiry->status->label()}, so its schedule cannot change.",
            default => null,
        };
    }

    /** The version the client has not answered yet. Reads schedules.response. */
    public static function waiting(Inquiry $inquiry): ?Schedule
    {
        $latest = $inquiry->latestSchedule();

        return $latest !== null && $latest->response === null ? $latest : null;
    }

    /** Whether it waits for dates: none went to the client yet, they asked for others, or the ones sent have passed. Reads projects, schedules.projects and schedules.response. */
    public static function needsDates(Inquiry $inquiry): bool
    {
        $latest = $inquiry->latestSchedule();

        return $latest === null || $latest->response?->decision === ScheduleDecision::AnotherDate || self::lapsed($inquiry);
    }

    /** The latest version waits for the client, but its new dates have passed, so they can no longer approve it. Reads projects, schedules.projects and schedules.response. */
    public static function lapsed(Inquiry $inquiry): bool
    {
        $waiting = self::waiting($inquiry);

        return $waiting !== null && self::lapses($inquiry, $waiting)?->lte(LocalTime::now()) === true;
    }

    /** Its approved target completion passed with work unfinished. Not while it is On hold, or Delayed, which already says so. Reads projects, schedules.projects and schedules.response. */
    public static function overdue(Inquiry $inquiry): bool
    {
        return ! in_array($inquiry->status, [...self::CLOSED, InquiryStatus::OnHold, InquiryStatus::Delayed], true)
            && $inquiry->projects->contains('finished_at', null)
            && ($inquiry->approvedSchedule()?->endsOn()?->format('Y-m-d') ?? '9999') < LocalTime::now()->format('Y-m-d');
    }

    /** It is Delayed, and no new dates went to the client since. Once they did, needsDates() covers their answer. Reads projects, statusHistory, schedules.projects and schedules.response. */
    public static function needsNewCompletion(Inquiry $inquiry): bool
    {
        $since = self::delayedSince($inquiry);

        return $since !== null
            && $inquiry->projects->contains('finished_at', null)
            && $inquiry->approvedSchedule() !== null
            && self::waiting($inquiry) === null
            && ! self::needsDates($inquiry)
            && $inquiry->latestSchedule()?->sent_at->lt($since) === true;
    }

    /** Since when it is Delayed, or null when it is not. A hold or a refund that was declined in between does not start it again. Reads statusHistory. */
    public static function delayedSince(Inquiry $inquiry): ?CarbonInterface
    {
        return $inquiry->status !== InquiryStatus::Delayed ? null : $inquiry->statusHistory->sortByDesc('id')
            ->takeWhile(fn ($row): bool => in_array($row->status, [InquiryStatus::Delayed, InquiryStatus::OnHold, InquiryStatus::ForRefund, ...InquiryStatus::payments()], true))
            ->where('status', InquiryStatus::Delayed)->last()?->changed_at;
    }

    /**
     * When it is too late to approve a version: the day after its first new
     * date. A date the approved version also has, and one of a finished
     * project, never passes. Null when it has no other date.
     */
    public static function lapses(Inquiry $inquiry, Schedule $schedule): ?CarbonImmutable
    {
        $approved = $inquiry->approvedSchedule();
        $dates = [];
        $delivery = LocalTime::from($schedule->delivery_starts_at)->format('Y-m-d');

        if ($approved === null || LocalTime::from($approved->delivery_starts_at)->format('Y-m-d') !== $delivery) {
            $dates[] = $delivery;
        }

        foreach ($inquiry->projects->whereNull('finished_at') as $project) {
            $starts = $schedule->of($project)?->starts_on->format('Y-m-d');

            if ($starts !== null && $starts !== $approved?->of($project)?->starts_on->format('Y-m-d')) {
                $dates[] = $starts;
            }
        }

        return $dates === [] ? null : LocalTime::parse(min($dates))->addDay();
    }

    /** The version whose dates finished work keeps: the approved one, not a later one the client did not accept. Reads schedules.response. */
    public static function inForce(Inquiry $inquiry): ?Schedule
    {
        return $inquiry->approvedSchedule() ?? $inquiry->latestSchedule();
    }

    /**
     * Whether its form goes to the client even when nobody changes it: they wait
     * for dates, or finished work went back to its approved dates.
     *
     * @param  array<string, mixed>  $form
     */
    public static function mustSend(Inquiry $inquiry, array $form): bool
    {
        $latest = $inquiry->latestSchedule();

        return $latest === null || self::needsDates($inquiry) || ! self::sameDates($latest, self::plan($inquiry, $form));
    }

    /** The version new dates start from: the last one, or the approved one when the client turned down its change or let it pass. Reads schedules.response. */
    public static function basis(Inquiry $inquiry): ?Schedule
    {
        return self::needsDates($inquiry) ? self::inForce($inquiry) : $inquiry->latestSchedule();
    }

    /** Whether the delivery is done and work began after it, so its dates no longer change. */
    public static function deliverySettled(Inquiry $inquiry): bool
    {
        return self::inForce($inquiry)?->delivery_ends_at->isPast() === true
            && $inquiry->projects->contains(fn (InquiryProject $project): bool => $project->started_at !== null || $project->finished_at !== null);
    }

    /** The first day its dates need holidays from: today, or the earliest date it already has. */
    public static function firstDay(Inquiry $inquiry): CarbonImmutable
    {
        $dates = collect([
            LocalTime::now(),
            ...$inquiry->schedules->flatMap(fn (Schedule $one): array => [LocalTime::from($one->delivery_starts_at), $one->projects->min('starts_on')]),
            self::installer($inquiry)?->starts_on,
        ])->filter()->map(fn (CarbonInterface $day): string => $day->format('Y-m-d'));

        return CarbonImmutable::parse((string) $dates->min());
    }

    /** The holidays its dates need, also those before today, or the end of work under way would move. */
    public static function days(Inquiry $inquiry): WorkingDays
    {
        return WorkingDays::between(self::firstDay($inquiry), LocalTime::now()->addDays(WorkingDays::MAX * 2));
    }

    /** The installer, or null when nobody is on it or none of its projects is installed on site. Needs projects.service. */
    public static function installer(Inquiry $inquiry): ?InstallerAssignment
    {
        return InstallerService::projects($inquiry)->isEmpty() ? null : InstallerService::current($inquiry);
    }

    /**
     * The Sundays and holidays its installer works on their days in force. Until
     * a version is approved, those are from the dates sent last.
     * Needs projects.service, schedules.response and schedules.projects.extraDays.
     *
     * @return list<string> As "Y-m-d".
     */
    public static function workedDaysOff(Inquiry $inquiry): array
    {
        $waiting = self::waiting($inquiry);
        $rows = ($waiting === null || $waiting->installer_starts_on !== null ? self::inForce($inquiry) : $waiting)->projects ?? collect();

        return array_values($rows->whereIn('inquiry_project_id', InstallerService::projects($inquiry)->pluck('id'))
            ->flatMap(fn (ScheduleProject $row): Collection => $row->extraDays->toBase()->map(fn (ScheduleExtraDay $day): string => $day->work_date->format('Y-m-d')))
            ->unique()->all());
    }

    /**
     * The installer's days as a version has them: the new ones it keeps while
     * the client checks it, or those in force.
     *
     * @return array{starts_on: CarbonInterface, ends_on: CarbonInterface}|null
     */
    public static function installerDays(Inquiry $inquiry, ?Schedule $schedule): ?array
    {
        $one = self::installer($inquiry);
        [$starts, $ends] = $schedule !== null && $schedule->response === null && $schedule->installer_starts_on !== null
            ? [$schedule->installer_starts_on, $schedule->installer_ends_on]
            : [$one?->starts_on, $one?->ends_on];

        return $one === null || $starts === null || $ends === null ? null : ['starts_on' => $starts, 'ends_on' => $ends];
    }

    /**
     * The days its installer can work: from the first start to the last end of
     * the projects installed on site, with every Sunday and holiday worked on
     * them. Null until those projects have dates. Needs projects.service.
     *
     * @template T of CarbonInterface
     *
     * @param  array<int, array{starts_on: T, ends_on: T, extra: list<string>}>  $dates  By project id.
     * @return array{starts_on: T, ends_on: T, extra: list<string>}|null
     */
    public static function span(Inquiry $inquiry, array $dates): ?array
    {
        $ids = InstallerService::projects($inquiry)->pluck('id')->all();
        $mine = array_intersect_key($dates, array_flip($ids));

        return $mine === [] || count($mine) < count($ids) ? null : [
            'starts_on' => min(array_column($mine, 'starts_on')),
            'ends_on' => max(array_column($mine, 'ends_on')),
            'extra' => array_values(array_unique(array_merge(...array_column($mine, 'extra')))),
        ];
    }

    /**
     * Works out the dates from what the Project Coordinator typed, and what is
     * wrong with them. Error keys match the form's fields. A finished project
     * and a delivery that is done keep the dates in force. Anything else
     * keeps a date in the past only when the client already approved it.
     *
     * @param  array<string, mixed>  $data  delivery_date, delivery_time, delivery_hours, projects: list of {id, starts_on, days, extra}, installer: {starts_on, days}
     * @return array{delivery: array{0: CarbonImmutable, 1: CarbonImmutable}|null, projects: array<int, array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int, extra: list<string>}>, installer: array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int}|null, errors: array<string, string>}
     */
    public static function plan(Inquiry $inquiry, array $data): array
    {
        $errors = [];
        $today = LocalTime::now()->startOfDay();
        $approved = $inquiry->approvedSchedule();
        $inForce = self::inForce($inquiry);
        $delivery = null;

        try {
            $starts = LocalTime::parse((string) ($data['delivery_date'] ?? ''), (string) ($data['delivery_time'] ?? ''));
            $hours = (int) ($data['delivery_hours'] ?? 0);

            if ($inForce !== null && self::deliverySettled($inquiry)) {
                $delivery = [LocalTime::from($inForce->delivery_starts_at), LocalTime::from($inForce->delivery_ends_at)];
            } elseif ($starts->lt($today) && $approved?->delivery_starts_at->equalTo($starts) !== true) {
                $errors['delivery_date'] = 'Choose a day from today on.';
            } elseif ($hours < 1 || $hours > self::MAX_HOURS) {
                $errors['delivery_hours'] = 'Between 1 and '.self::MAX_HOURS.' hours.';
            } else {
                $delivery = [$starts, $starts->addHours($hours)];
            }
        } catch (\Throwable) {
            $errors['delivery_date'] = 'Choose the delivery date and time.';
        }

        $given = collect(is_array($data['projects'] ?? null) ? $data['projects'] : [])->values();
        $days = self::days($inquiry);
        $day = $today->format('Y-m-d');
        $projects = [];

        foreach ($inquiry->projects as $project) {
            $old = $inForce?->of($project);

            if ($old !== null && $project->finished_at !== null) {
                $worked = array_values($old->extraDays->map(fn (ScheduleExtraDay $one): string => $one->work_date->format('Y-m-d'))->all());
                $projects[$project->id] = [
                    'starts_on' => CarbonImmutable::parse($old->starts_on->format('Y-m-d')),
                    'ends_on' => CarbonImmutable::parse($old->ends_on->format('Y-m-d')),
                    'days' => $days->count($old->starts_on, $old->ends_on, $worked),
                    'extra' => $worked,
                ];

                continue;
            }

            $index = $given->search(fn (mixed $row): bool => is_array($row) && (int) ($row['id'] ?? 0) === $project->id);
            $row = $index === false ? [] : $given[$index];
            $key = 'projects.'.($index === false ? $project->id : $index);
            $extra = array_values(array_unique(array_filter(array_map('strval', is_array($row['extra'] ?? null) ? $row['extra'] : []))));
            sort($extra);
            $length = (int) ($row['days'] ?? 0);

            try {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($row['starts_on'] ?? '')) ?: throw new \InvalidArgumentException;
            } catch (\Throwable) {
                $errors["{$key}.starts_on"] = "Choose when {$project->name} starts.";

                continue;
            }

            $date = $start->format('Y-m-d');
            $kept = $date < $day && $date === $approved?->of($project)?->starts_on->format('Y-m-d');
            $arrives = $project->started_at === null && $project->finished_at === null ? ($delivery[1] ?? null) : null;

            $problem = match (true) {
                $date < $day && ! $kept => 'Choose a day from today on.',
                $length < 1 || $length > WorkingDays::MAX => 'Between 1 and '.WorkingDays::MAX.' working days.',
                $arrives !== null && $date < $arrives->format('Y-m-d') => "The delivery arrives {$arrives->format('M j')}. Start on that day or later.",
                ! $kept && ! $days->isWorking($start, $extra) => 'That is a Sunday or a holiday. Add it as a working day, or choose another.',
                default => null,
            };

            if ($problem !== null) {
                $errors[$length < 1 || $length > WorkingDays::MAX ? "{$key}.days" : "{$key}.starts_on"] = $problem;

                continue;
            }

            $end = $days->end($start, $length, $extra);

            foreach ($extra as $worked) {
                $added = CarbonImmutable::createFromFormat('!Y-m-d', $worked);

                if (! $added instanceof CarbonImmutable || $days->isWorking($added)) {
                    $errors["{$key}.extra"] = 'Add only Sundays and holidays.';
                } elseif ($added->lt($start) || $added->gt($end)) {
                    $errors["{$key}.extra"] = $added->format('M j').' is outside '.$project->name.', '.DateRange::of($start, $end).'.';
                }
            }

            $projects[$project->id] = ['starts_on' => $start, 'ends_on' => $end, 'days' => $length, 'extra' => $extra];
        }

        $installer = null;
        $one = self::installer($inquiry);
        $span = self::span($inquiry, $projects);

        // Nothing is left to plan for the installer once their projects are finished.
        if ($one !== null && $span !== null && InstallerService::projects($inquiry)->contains('finished_at', null)) {
            $row = is_array($data['installer'] ?? null) ? $data['installer'] : [];
            $length = (int) ($row['days'] ?? 0);

            try {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($row['starts_on'] ?? '')) ?: null;
            } catch (\Throwable) {
                $start = null;
            }

            if ($start === null) {
                $errors['installer.starts_on'] = "Choose when {$one->installer->name} starts.";
            } elseif ($length < 1 || $length > WorkingDays::MAX) {
                $errors['installer.days'] = 'Between 1 and '.WorkingDays::MAX.' working days.';
            } elseif ($start->format('Y-m-d') < $day && ! in_array($start->format('Y-m-d'), [$one->starts_on?->format('Y-m-d'), self::waiting($inquiry)?->installer_starts_on?->format('Y-m-d')], true)
                // Before versions kept them, their days moved with a change that the client turned down, so they may move back.
                && ! ($one->starts_on !== null && self::needsDates($inquiry) && $start->equalTo($span['starts_on']))) {
                $errors['installer.starts_on'] = 'Choose a day from today on.';
            } else {
                $end = $days->end($start, $length, $span['extra']);

                if ($start->lt($span['starts_on']) || $end->gt($span['ends_on'])) {
                    $errors['installer.starts_on'] = "{$one->installer->name} has to work within the project dates, ".DateRange::of($span['starts_on'], $span['ends_on']).'.';
                } elseif ($start->format('Y-m-d') >= $day && ! $days->isWorking($start, $span['extra'])) {
                    $errors['installer.starts_on'] = 'That is a Sunday or a holiday. Choose another day.';
                } else {
                    $installer = ['starts_on' => $start, 'ends_on' => $end, 'days' => $length];
                }
            }
        }

        return ['delivery' => $delivery, 'projects' => $projects, 'installer' => $installer, 'errors' => $errors];
    }

    /**
     * Where its installer is booked on other open work, the earliest first:
     * the days in force, and new ones that wait for a client's approval, so
     * an approval never clashes.
     *
     * @return Collection<int, array{reference: string, from: string, to: string}>
     */
    public static function bookings(Inquiry $inquiry): Collection
    {
        $installer = self::installer($inquiry);

        if ($installer === null) {
            return new Collection;
        }

        $rows = [];

        foreach (InstallerAssignment::query()->booked()
            ->where('installer_id', $installer->installer_id)
            ->where('inquiry_id', '!=', $inquiry->id)
            ->with('inquiry.schedules.response')
            ->get() as $one) {
            $waiting = self::waiting($one->inquiry);

            foreach ([[$one->starts_on, $one->ends_on], [$waiting?->installer_starts_on, $waiting?->installer_ends_on]] as [$from, $to]) {
                if ($from !== null && $to !== null) {
                    $rows[] = ['reference' => $one->inquiry->reference, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
                }
            }
        }

        return Collection::make($rows)->unique()->sortBy('from')->values();
    }

    /**
     * Where its installer is already booked on other open work on the same days.
     *
     * @param  array{starts_on: CarbonInterface, ends_on: CarbonInterface}|null  $dates
     * @return array{installer: string, reference: string, days: string}|null
     */
    public static function conflict(Inquiry $inquiry, ?array $dates): ?array
    {
        $one = self::installer($inquiry);

        if ($one === null || $dates === null) {
            return null;
        }

        [$starts, $ends] = [$dates['starts_on']->format('Y-m-d'), $dates['ends_on']->format('Y-m-d')];
        $other = self::bookings($inquiry)->first(fn (array $row): bool => $row['from'] <= $ends && $row['to'] >= $starts);

        if ($other === null) {
            return null;
        }

        return [
            'installer' => $one->installer->name,
            'reference' => $other['reference'],
            'days' => DateRange::days(CarbonImmutable::parse(max($starts, $other['from'])), CarbonImmutable::parse(min($ends, $other['to']))),
        ];
    }

    /**
     * Where the days its installer already has clash, also the new ones that
     * wait for the client. Only while they still have work on it. Needs LOAD.
     *
     * @return array{installer: string, reference: string, days: string}|null
     */
    public static function clash(Inquiry $inquiry): ?array
    {
        return InstallerService::projects($inquiry)->contains('finished_at', null)
            ? self::conflict($inquiry, self::installerDays($inquiry, null)) ?? self::conflict($inquiry, self::installerDays($inquiry, self::waiting($inquiry)))
            : null;
    }

    /**
     * Saves the dates. When the delivery or a project's dates differ from the
     * version the client saw last, a new version goes to the client, which
     * needs a reason once a version is approved. Returns that version, or null
     * when only installer dates changed.
     *
     * @param  array<string, mixed>  $data  As plan() reads it, and reason.
     */
    public function save(Inquiry $inquiry, User $by, array $data): ?Schedule
    {
        return DB::transaction(function () use ($inquiry, $by, $data): ?Schedule {
            $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($inquiry->id);
            $locked = self::locked($inquiry);

            if ($locked !== null) {
                throw new ActionBlocked($locked);
            }

            $plan = self::plan($inquiry, $data);

            if ($plan['errors'] !== []) {
                throw ValidationException::withMessages($plan['errors']);
            }

            // One order at a time for the same installer, or two saved together could both book them. InstallerService::assign locks in this order too.
            Installer::query()->whereKey(self::installer($inquiry)?->installer_id)->lockForUpdate()->first();
            $conflict = self::conflict($inquiry, $plan['installer']);

            if ($conflict !== null) {
                throw new ActionBlocked("{$conflict['installer']} is already booked on {$conflict['days']} for {$conflict['reference']}. Ask for another installer, or move the dates.");
            }

            $latest = $inquiry->latestSchedule();
            $isApproved = $inquiry->approvedSchedule() !== null;

            if ($latest !== null && ! self::needsDates($inquiry) && self::sameDates($latest, $plan)) {
                $isChanged = $this->saveInstaller($inquiry, $by, $plan['installer'], self::waiting($inquiry));

                if ($isChanged && $plan['installer'] !== null) {
                    $this->notifier->installerDaysChanged($inquiry, (string) self::installer($inquiry)?->installer->name, DateRange::of($plan['installer']['starts_on'], $plan['installer']['ends_on']), $by);
                }

                return null;
            }

            $reason = trim((string) ($data['reason'] ?? '')) ?: null;

            if ($isApproved && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Say why the dates change. The client approves them again.']);
            }

            // Nothing is in force yet, so the days are booked at once. Later ones wait with the version.
            if (! $isApproved) {
                $this->saveInstaller($inquiry, $by, $plan['installer']);
            }

            /** @var array{0: CarbonImmutable, 1: CarbonImmutable} $delivery */
            $delivery = $plan['delivery'];
            $schedule = $inquiry->schedules()->create([
                'version' => ($latest->version ?? 0) + 1,
                'delivery_starts_at' => $delivery[0]->utc(),
                'delivery_ends_at' => $delivery[1]->utc(),
                'installer_starts_on' => $isApproved ? ($plan['installer']['starts_on'] ?? null)?->format('Y-m-d') : null,
                'installer_ends_on' => $isApproved ? ($plan['installer']['ends_on'] ?? null)?->format('Y-m-d') : null,
                'reason' => $reason,
                'created_by' => $by->id,
                'sent_at' => now(),
            ]);

            foreach ($plan['projects'] as $projectId => $dates) {
                $row = $schedule->projects()->create([
                    'inquiry_project_id' => $projectId,
                    'starts_on' => $dates['starts_on']->format('Y-m-d'),
                    'ends_on' => $dates['ends_on']->format('Y-m-d'),
                ]);

                foreach ($dates['extra'] as $date) {
                    $row->extraDays()->create(['work_date' => $date]);
                }
            }

            $schedule->load('projects.extraDays');
            $this->audit->record($by, 'schedule.sent', $inquiry, self::changes($inquiry, $latest, $schedule), $reason);
            $inquiry->unsetRelation('schedules');
            $this->chats->join($inquiry->conversation, $by, 'Project');

            if ($inquiry->conversation !== null) {
                $this->chats->postCard($inquiry->conversation, $latest === null ? 'Schedule to approve' : 'New schedule to approve', $schedule);
            }

            $this->notifier->scheduleSent($inquiry, $schedule, $by, $latest !== null);

            return $schedule;
        });
    }

    /**
     * The client's answer to the latest version: their own, or one the
     * Records Coordinator records with proof.
     *
     * @param  CarbonInterface|null  $at  When a client who answered outside the app gave it.
     * @param  CarbonInterface|null  $preferred  The delivery date they would rather have.
     */
    public function respond(Schedule $schedule, User $by, ScheduleDecision $decision, ?string $reason = null, ?File $proof = null, ?CarbonInterface $at = null, ?CarbonInterface $preferred = null): void
    {
        DB::transaction(function () use ($schedule, $by, $decision, $reason, $proof, $at, $preferred): void {
            $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($schedule->inquiry_id);

            if (in_array($inquiry->status, self::CLOSED, true) || self::waiting($inquiry)?->id !== $schedule->id) {
                throw new ActionBlocked('This schedule is no longer waiting for an answer.');
            }

            $reason = trim((string) $reason) ?: null;

            if ($decision === ScheduleDecision::AnotherDate && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Say which dates suit them better.']);
            }

            $schedule = $inquiry->latestSchedule() ?? $schedule;

            if ($decision === ScheduleDecision::Approved && self::lapses($inquiry, $schedule)?->lte($at ?? now()) === true) {
                throw new ActionBlocked("The dates of {$schedule->name()} have passed, so it can no longer be approved. The Project Coordinator sends new ones.");
            }

            // The new days of whoever is the installer now. Work finished meanwhile keeps its days.
            if ($decision === ScheduleDecision::Approved && $schedule->installer_starts_on !== null && $schedule->installer_ends_on !== null
                && InstallerService::projects($inquiry)->contains('finished_at', null)) {
                $this->saveInstaller($inquiry, $by, ['starts_on' => $schedule->installer_starts_on, 'ends_on' => $schedule->installer_ends_on]);
            }

            $response = $schedule->response()->create([
                'decision' => $decision,
                'reason' => $reason,
                'recorded_by' => $by->isStaff() ? $by->id : null,
                'responded_at' => $at === null ? now() : CarbonImmutable::instance($at)->utc(),
                'proof_file_id' => $proof?->id,
                'preferred_on' => $preferred?->format('Y-m-d'),
            ]);

            $this->audit->record($by, $decision === ScheduleDecision::Approved ? 'schedule.approved' : 'schedule.another_date', $inquiry, [
                'schedule' => [null, $schedule->name()],
                ...($at === null ? [] : ['answered_at' => [null, $at->toIso8601String()]]),
            ], $response->said());
            $this->notifier->scheduleAnswered($inquiry, $schedule, $decision, $response->said());

            // Its card shows the answer.
            if ($inquiry->conversation !== null) {
                ConversationUpdated::dispatch($inquiry->conversation);
            }
        });
    }

    /** Asks the Installation Coordinator to put someone else in an installer's place. */
    public function requestChange(InstallerAssignment $assignment, User $by, string $reason): InstallerChangeRequest
    {
        return DB::transaction(function () use ($assignment, $by, $reason): InstallerChangeRequest {
            $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($assignment->inquiry_id);
            $locked = self::locked($inquiry);

            if ($locked !== null) {
                throw new ActionBlocked($locked);
            }

            $one = self::installer($inquiry);

            if ($one?->id !== $assignment->id) {
                throw new ActionBlocked("That installer is no longer on {$inquiry->reference}.");
            }

            if (InstallerService::changeAsked($inquiry) !== null) {
                throw new ActionBlocked("The Installation Coordinator was already asked to reassign {$one->installer->name}.");
            }

            $request = $one->changeRequests()->create(['requested_by' => $by->id, 'reason' => $reason]);
            $this->audit->record($by, 'installer.change_requested', $inquiry, [
                'installer' => [null, $one->installer->name],
            ], $reason);
            $this->notifier->installerChangeRequested($inquiry, $one, $by, $reason);

            return $request;
        });
    }

    /** The delivery: "Wed, Jan 6, 10:00 AM, 2 hours". */
    public static function deliveryText(Schedule $schedule): string
    {
        return LocalTime::day($schedule->delivery_starts_at).', '.LocalTime::clock($schedule->delivery_starts_at).', '.self::takes($schedule);
    }

    /** How long the delivery takes: "2 hours", "3 days" or "2 days 5 hours". */
    public static function takes(Schedule $schedule): string
    {
        $hours = (int) round($schedule->delivery_starts_at->diffInMinutes($schedule->delivery_ends_at) / 60);
        $days = intdiv($hours, 24);
        $left = $hours % 24;

        return implode(' ', array_filter([
            $days > 0 ? $days.' '.str('day')->plural($days) : null,
            $left > 0 || $days === 0 ? $left.' '.str('hour')->plural($left) : null,
        ]));
    }

    /**
     * Gives the installer other days: at once, or on the version that waits
     * for the client when it keeps its own.
     *
     * @param  array{starts_on: CarbonInterface, ends_on: CarbonInterface}|null  $new
     * @return bool Whether they changed.
     */
    private function saveInstaller(Inquiry $inquiry, User $by, ?array $new, ?Schedule $waiting = null): bool
    {
        $one = self::installer($inquiry);

        if ($one === null || $new === null) {
            return false;
        }

        $was = self::installerDays($inquiry, $waiting);
        $old = $was === null ? null : DateRange::of($was['starts_on'], $was['ends_on']);
        [$starts, $ends] = [$new['starts_on']->format('Y-m-d'), $new['ends_on']->format('Y-m-d')];

        if ($was !== null && $was['starts_on']->format('Y-m-d') === $starts && $was['ends_on']->format('Y-m-d') === $ends) {
            return false;
        }

        $waiting?->installer_starts_on === null
            ? $one->update(['starts_on' => $starts, 'ends_on' => $ends])
            : $waiting->update(['installer_starts_on' => $starts, 'installer_ends_on' => $ends]);
        $this->audit->record($by, 'installer.dates', $inquiry, [
            'installer' => [null, $one->installer->name],
            'dates' => [$old, DateRange::of($new['starts_on'], $new['ends_on'])],
        ]);

        return true;
    }

    /** @param  array{delivery: array{0: CarbonImmutable, 1: CarbonImmutable}|null, projects: array<int, array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int, extra: list<string>}>}  $plan */
    private static function sameDates(Schedule $schedule, array $plan): bool
    {
        if ($plan['delivery'] === null
            || ! $schedule->delivery_starts_at->equalTo($plan['delivery'][0])
            || ! $schedule->delivery_ends_at->equalTo($plan['delivery'][1])
            || $schedule->projects->count() !== count($plan['projects'])) {
            return false;
        }

        foreach ($plan['projects'] as $projectId => $dates) {
            $row = $schedule->of($projectId);

            if ($row === null
                || $row->starts_on->format('Y-m-d') !== $dates['starts_on']->format('Y-m-d')
                || $row->ends_on->format('Y-m-d') !== $dates['ends_on']->format('Y-m-d')
                || $row->extraDays->map(fn ($day): string => $day->work_date->format('Y-m-d'))->sort()->values()->all() !== $dates['extra']) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the log keeps: the delivery and each project, before and after.
     *
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    private static function changes(Inquiry $inquiry, ?Schedule $before, Schedule $after): array
    {
        $changes = ['schedule' => [$before?->name(), $after->name()], 'delivery' => [$before === null ? null : self::deliveryText($before), self::deliveryText($after)]];

        foreach ($inquiry->projects as $project) {
            $old = $before?->of($project);
            $new = $after->of($project);
            $changes[$project->name] = [
                $old === null ? null : DateRange::of($old->starts_on, $old->ends_on),
                $new === null ? null : DateRange::of($new->starts_on, $new->ends_on),
            ];
        }

        return array_filter($changes, fn (array $pair): bool => $pair[0] !== $pair[1]);
    }
}
