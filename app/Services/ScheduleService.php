<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ScheduleDecision;
use App\Exceptions\ActionBlocked;
use App\Models\File;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\InstallerAssignment;
use App\Models\InstallerChangeRequest;
use App\Models\Schedule;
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
 * and the dates of each installer within it. The whole inquiry has one
 * schedule, which the client approves or answers with another date. A change
 * to the dates is a new version, which the client approves again, and the
 * approved one stays in force until then. Installer dates are internal, so
 * they change without the client.
 */
class ScheduleService
{
    /** What it reads. */
    public const array LOAD = [
        'statusHistory', 'client.user', 'staff.user', 'projects.service',
        'projects.assignments.installer', 'projects.assignments.changeRequests',
        'schedules.projects.extraDays', 'schedules.response',
    ];

    /** The longest delivery, in hours. */
    public const int MAX_HOURS = 12;

    /** Where all work on an inquiry has stopped. */
    private const array CLOSED = [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund];

    public function __construct(private readonly AuditLogger $audit, private readonly WorkNotifier $notifier) {}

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

    /**
     * The installers of the projects installed on site, each with their project.
     *
     * @return Collection<int, InstallerAssignment>
     */
    public static function installers(Inquiry $inquiry): Collection
    {
        return Collection::make(InstallerService::projects($inquiry)
            ->flatMap(fn (InquiryProject $project): array => InstallerService::current($project)->each(fn (InstallerAssignment $one) => $one->setRelation('project', $project))->all())
            ->values()->all());
    }

    /**
     * Works out the dates from what the Project Coordinator typed, and what is
     * wrong with them. Error keys match the form's fields.
     *
     * @param  array<string, mixed>  $data  delivery_date, delivery_time, delivery_hours, projects: list of {id, starts_on, days, extra}, installers: list of {id, starts_on, days}
     * @return array{delivery: array{0: CarbonImmutable, 1: CarbonImmutable}|null, projects: array<int, array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int, extra: list<string>}>, installers: array<int, array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int}>, errors: array<string, string>}
     */
    public static function plan(Inquiry $inquiry, array $data): array
    {
        $errors = [];
        $today = LocalTime::now()->startOfDay();
        $delivery = null;

        try {
            $starts = LocalTime::parse((string) ($data['delivery_date'] ?? ''), (string) ($data['delivery_time'] ?? ''));
            $hours = (int) ($data['delivery_hours'] ?? 0);

            if ($starts->lt($today)) {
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
        $days = WorkingDays::from($today);
        $projects = [];

        foreach ($inquiry->projects as $project) {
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

            $problem = match (true) {
                $start->lt($today) => 'Choose a day from today on.',
                $length < 1 || $length > WorkingDays::MAX => 'Between 1 and '.WorkingDays::MAX.' working days.',
                ! $days->isWorking($start, $extra) => 'That is a Sunday or a holiday. Add it as a working day, or choose another.',
                default => null,
            };

            if ($problem !== null) {
                $errors[$length < 1 || $length > WorkingDays::MAX ? "{$key}.days" : "{$key}.starts_on"] = $problem;

                continue;
            }

            $end = $days->end($start, $length, $extra);

            foreach ($extra as $date) {
                $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

                if (! $day instanceof CarbonImmutable || $days->isWorking($day)) {
                    $errors["{$key}.extra"] = 'Add only Sundays and holidays.';
                } elseif ($day->lt($start) || $day->gt($end)) {
                    $errors["{$key}.extra"] = $day->format('M j').' is outside '.$project->name.', '.DateRange::of($start, $end).'.';
                }
            }

            $projects[$project->id] = ['starts_on' => $start, 'ends_on' => $end, 'days' => $length, 'extra' => $extra];
        }

        $installers = [];
        $typed = collect(is_array($data['installers'] ?? null) ? $data['installers'] : [])->values();

        foreach (self::installers($inquiry) as $one) {
            $index = $typed->search(fn (mixed $row): bool => is_array($row) && (int) ($row['id'] ?? 0) === $one->id);
            $row = $index === false ? [] : $typed[$index];
            $key = 'installers.'.($index === false ? $one->id : $index);
            $project = $projects[$one->inquiry_project_id] ?? null;

            if ($project === null) {
                continue;
            }

            $length = (int) ($row['days'] ?? 0);
            $start = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($row['starts_on'] ?? ''));

            if (! $start instanceof CarbonImmutable) {
                $errors["{$key}.starts_on"] = "Choose when {$one->installer->name} starts.";

                continue;
            }

            if ($length < 1 || $length > WorkingDays::MAX) {
                $errors["{$key}.days"] = 'Between 1 and '.WorkingDays::MAX.' working days.';

                continue;
            }

            $end = $days->end($start, $length, $project['extra']);

            if ($start->lt($project['starts_on']) || $end->gt($project['ends_on'])) {
                $errors["{$key}.starts_on"] = "{$one->installer->name} has to work within {$one->project->name}, ".DateRange::of($project['starts_on'], $project['ends_on']).'.';
            } elseif (! $days->isWorking($start, $project['extra'])) {
                $errors["{$key}.starts_on"] = 'That is a Sunday or a holiday. Choose another day.';
            } else {
                $installers[$one->id] = ['starts_on' => $start, 'ends_on' => $end, 'days' => $length];
            }
        }

        return ['delivery' => $delivery, 'projects' => $projects, 'installers' => $installers, 'errors' => $errors];
    }

    /**
     * The installers already booked on other open work on the same days.
     *
     * @param  array<int, array{starts_on: CarbonInterface, ends_on: CarbonInterface}>  $dates  By assignment id.
     * @return list<array{assignment_id: int, installer: string, project: string, reference: string, days: string, from: string, to: string}>
     */
    public static function conflicts(Inquiry $inquiry, array $dates): array
    {
        $mine = self::installers($inquiry)->keyBy('id');
        $people = $mine->only(array_keys($dates))->pluck('installer_id')->unique()->values()->all();

        if ($people === []) {
            return [];
        }

        $others = InstallerAssignment::query()->booked()
            ->whereIn('installer_id', $people)
            ->whereNotNull('starts_on')->whereNotNull('ends_on')
            ->whereHas('project', fn ($project) => $project->where('inquiry_id', '!=', $inquiry->id))
            ->with(['project.inquiry', 'installer'])
            ->get();

        $found = [];

        foreach ($dates as $id => $range) {
            $one = $mine->get($id);

            foreach ($others->where('installer_id', $one?->installer_id) as $other) {
                $from = max(CarbonImmutable::parse($range['starts_on']->format('Y-m-d')), CarbonImmutable::parse($other->starts_on?->format('Y-m-d')));
                $to = min(CarbonImmutable::parse($range['ends_on']->format('Y-m-d')), CarbonImmutable::parse($other->ends_on?->format('Y-m-d')));

                if ($one !== null && $from->lte($to)) {
                    $found[] = [
                        'assignment_id' => $one->id,
                        'installer' => $one->installer->name,
                        'project' => $one->project->name,
                        'reference' => $other->project->inquiry->reference,
                        'days' => DateRange::days($from, $to),
                        'from' => $from->format('Y-m-d'),
                        'to' => $to->format('Y-m-d'),
                    ];
                }
            }
        }

        return $found;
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

            $conflict = self::conflicts($inquiry, $plan['installers'])[0] ?? null;

            if ($conflict !== null) {
                throw new ActionBlocked("{$conflict['installer']} is already booked on {$conflict['days']} for {$conflict['reference']}. Ask for another installer, or move the dates.");
            }

            $this->saveInstallers($inquiry, $by, $plan['installers']);

            $latest = $inquiry->latestSchedule();

            if ($latest !== null && $latest->response?->decision !== ScheduleDecision::AnotherDate && self::sameDates($latest, $plan)) {
                return null;
            }

            $reason = trim((string) ($data['reason'] ?? '')) ?: null;

            if ($inquiry->approvedSchedule() !== null && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Say why the dates change. The client approves them again.']);
            }

            /** @var array{0: CarbonImmutable, 1: CarbonImmutable} $delivery */
            $delivery = $plan['delivery'];
            $schedule = $inquiry->schedules()->create([
                'version' => ($latest->version ?? 0) + 1,
                'delivery_starts_at' => $delivery[0]->utc(),
                'delivery_ends_at' => $delivery[1]->utc(),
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
            $this->notifier->scheduleSent($inquiry, $schedule, $by, $latest !== null);

            return $schedule;
        });
    }

    /**
     * The client's answer to the latest version: their own, or one the
     * Records Coordinator records with proof.
     *
     * @param  CarbonInterface|null  $at  When a client who answered outside the app gave it.
     */
    public function respond(Schedule $schedule, User $by, ScheduleDecision $decision, ?string $reason = null, ?File $proof = null, ?CarbonInterface $at = null): void
    {
        DB::transaction(function () use ($schedule, $by, $decision, $reason, $proof, $at): void {
            $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($schedule->inquiry_id);

            if (in_array($inquiry->status, self::CLOSED, true) || self::waiting($inquiry)?->id !== $schedule->id) {
                throw new ActionBlocked('This schedule is no longer waiting for an answer.');
            }

            $reason = trim((string) $reason) ?: null;

            if ($decision === ScheduleDecision::AnotherDate && $reason === null) {
                throw ValidationException::withMessages(['reason' => 'Say which dates suit them better.']);
            }

            $schedule = $inquiry->latestSchedule() ?? $schedule;
            $schedule->response()->create([
                'decision' => $decision,
                'reason' => $reason,
                'recorded_by' => $by->isStaff() ? $by->id : null,
                'responded_at' => $at === null ? now() : CarbonImmutable::instance($at)->utc(),
                'proof_file_id' => $proof?->id,
            ]);

            $this->audit->record($by, $decision === ScheduleDecision::Approved ? 'schedule.approved' : 'schedule.another_date', $inquiry, [
                'schedule' => [null, $schedule->name()],
                ...($at === null ? [] : ['answered_at' => [null, $at->toIso8601String()]]),
            ], $reason);
            $this->notifier->scheduleAnswered($inquiry, $schedule, $decision, $reason);
        });
    }

    /** Asks the Installation Coordinator to put someone else in an installer's place. */
    public function requestChange(InstallerAssignment $assignment, User $by, string $reason): InstallerChangeRequest
    {
        return DB::transaction(function () use ($assignment, $by, $reason): InstallerChangeRequest {
            $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($assignment->project->inquiry_id);
            $locked = self::locked($inquiry);

            if ($locked !== null) {
                throw new ActionBlocked($locked);
            }

            $one = self::installers($inquiry)->firstWhere('id', $assignment->id)
                ?? throw new ActionBlocked('That installer is no longer on the project.');

            if ($one->changeRequests->whereNull('resolved_at')->isNotEmpty()) {
                throw new ActionBlocked("The Installation Coordinator was already asked to reassign {$one->installer->name}.");
            }

            $request = $one->changeRequests()->create(['requested_by' => $by->id, 'reason' => $reason]);
            $this->audit->record($by, 'installer.change_requested', $inquiry, [
                'installer' => [null, $one->installer->name],
                'project' => [null, $one->project->name],
            ], $reason);
            $this->notifier->installerChangeRequested($inquiry, $one, $by, $reason);

            return $request;
        });
    }

    /** The delivery: "Wed, Jan 6, 10:00 AM, 2 hours". */
    public static function deliveryText(Schedule $schedule): string
    {
        $hours = (int) round($schedule->delivery_starts_at->diffInMinutes($schedule->delivery_ends_at) / 60);

        return LocalTime::day($schedule->delivery_starts_at).', '.LocalTime::clock($schedule->delivery_starts_at).', '.$hours.' '.str('hour')->plural($hours);
    }

    /**
     * @param  array<int, array{starts_on: CarbonImmutable, ends_on: CarbonImmutable, days: int}>  $dates
     */
    private function saveInstallers(Inquiry $inquiry, User $by, array $dates): void
    {
        foreach (self::installers($inquiry) as $one) {
            $new = $dates[$one->id] ?? null;

            if ($new === null) {
                continue;
            }

            $old = $one->starts_on === null || $one->ends_on === null ? null : DateRange::of($one->starts_on, $one->ends_on);
            $text = DateRange::of($new['starts_on'], $new['ends_on']);

            if ($one->starts_on !== null && $one->ends_on !== null && $one->starts_on->isSameDay($new['starts_on']) && $one->ends_on->isSameDay($new['ends_on'])) {
                continue;
            }

            $one->update(['starts_on' => $new['starts_on']->format('Y-m-d'), 'ends_on' => $new['ends_on']->format('Y-m-d')]);
            $this->audit->record($by, 'installer.dates', $inquiry, [
                'installer' => [null, $one->installer->name],
                'project' => [null, $one->project->name],
                'dates' => [$old, $text],
            ]);
        }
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
