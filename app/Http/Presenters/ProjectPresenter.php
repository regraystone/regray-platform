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
use App\Models\ScheduleProject;
use App\Services\InstallerService;
use App\Services\MaterialReleaseService;
use App\Services\PrivateFiles;
use App\Services\ProgressService;
use App\Services\ScheduleService;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;

/** The Project Coordinator's pages: their list of orders, and each order's schedule. */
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
     * A row of the projects list. Needs LOAD.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        $approved = $inquiry->approvedSchedule();
        $latest = $inquiry->latestSchedule();
        $shown = $approved ?? $latest;
        $done = $inquiry->projects->whereNotNull('finished_at')->count();
        $ends = $shown?->endsOn();
        $needsDates = $approved === null && ($latest === null || $latest->response?->decision === ScheduleDecision::AnotherDate);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target' => $ends?->format('M j, Y') ?? $inquiry->target_date?->format('M j, Y') ?? 'No date yet',
            'note' => self::note($inquiry, $approved, $latest),
            'finished' => $done,
            'projects' => $inquiry->projects->count(),
            'action' => $needsDates && $inquiry->status !== InquiryStatus::Completed ? 'Schedule' : 'Open',
        ];
    }

    /**
     * The progress page: each project, the status and completing the order. Needs LOAD.
     *
     * @return array<string, mixed>
     */
    public static function progress(Inquiry $inquiry): array
    {
        $approved = $inquiry->approvedSchedule();
        $installer = ScheduleService::installer($inquiry)?->installer->name;
        $choices = ProgressService::choices($inquiry);
        $left = $inquiry->projects->whereNull('finished_at')->count();
        $locked = ProgressService::locked($inquiry);
        $held = in_array($inquiry->status, ProgressService::WITH_REASON, true);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target' => $approved?->endsOn()?->format('M j, Y'),
            'delivery' => $approved === null ? null : ScheduleService::deliveryText($approved),
            'locked' => $locked,
            'state' => self::state($inquiry),
            'completed' => $inquiry->status === InquiryStatus::Completed,
            'reason' => $held ? $inquiry->statusHistory->sortByDesc('id')->first()?->reason : null,
            'choices' => array_map(fn (InquiryStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'needs_reason' => in_array($status, ProgressService::WITH_REASON, true),
            ], $choices),
            // After Delayed or On hold, the order goes back to where it was.
            'back_to' => $held && $choices !== [] ? $inquiry->statusBefore($inquiry->status)->value : null,
            'can_complete' => $locked === null && $left === 0 && $inquiry->status !== InquiryStatus::Completed,
            'left' => $left,
            'projects' => $inquiry->projects->map(function (InquiryProject $project) use ($approved, $installer, $locked): array {
                $dates = $approved?->of($project);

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
                            default => 'No dates yet',
                        },
                        $dates === null || $project->finished_at !== null ? null : 'Target '.$dates->ends_on->format('F j'),
                        $project->service->isInstalled() ? $installer : null,
                    ])->filter()->join('. ').'.',
                    'photos' => array_values($project->photos->map(fn ($file): array => PrivateFiles::present($file))->all()),
                    'can_start' => $locked === null && $project->started_at === null && $project->finished_at === null,
                    'can_finish' => $locked === null && $project->finished_at === null,
                ];
            })->all(),
        ];
    }

    /**
     * The schedule page. Needs LOAD and MaterialReleaseService::LOAD.
     *
     * @return array<string, mixed>
     */
    public static function schedule(Inquiry $inquiry): array
    {
        $today = LocalTime::now()->startOfDay();
        $latest = $inquiry->latestSchedule();
        $approved = $inquiry->approvedSchedule();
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
            // Whether unchanged dates still go to the client: none went yet, or they asked for others.
            'must_send' => $latest === null || $latest->response?->decision === ScheduleDecision::AnotherDate,
            'outstanding' => MaterialReleaseService::outstanding($inquiry),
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
                'finished' => $project->finished_at !== null,
            ])->all(),
            'installer' => $installer === null ? null : [
                'id' => $installer->id,
                'name' => $installer->installer->name,
                'phone' => $installer->installer->phone === null ? null : PhoneNumber::display($installer->installer->phone),
                'change_asked' => InstallerService::changeAsked($inquiry)?->reason,
            ],
            'form' => self::form($inquiry, $latest, $installer),
            'holidays' => Holiday::query()->whereBetween('holiday_date', [$today->format('Y-m-d'), $today->addDays(WorkingDays::MAX * 2)->format('Y-m-d')])
                ->orderBy('holiday_date')->get()->map(fn (Holiday $day): array => ['date' => $day->holiday_date->format('Y-m-d'), 'name' => $day->name])->all(),
            'bookings' => self::bookings($inquiry),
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
     * What the form starts with: the version the client saw last, or the target date.
     *
     * @return array<string, mixed>
     */
    private static function form(Inquiry $inquiry, ?Schedule $latest, ?InstallerAssignment $installer): array
    {
        $first = LocalTime::now()->addDay()->startOfDay();
        $days = WorkingDays::from($first);
        $start = $first;

        while (! $days->isWorking($start)) {
            $start = $start->addDay();
        }

        $projects = $inquiry->projects->map(function (InquiryProject $project) use ($latest, $days, $start): array {
            $row = $latest?->of($project);
            $extra = $row === null ? [] : array_values($row->extraDays->map(fn ($day): string => $day->work_date->format('Y-m-d'))->all());

            return [
                'id' => $project->id,
                'starts_on' => $row?->starts_on->format('Y-m-d') ?? $start->format('Y-m-d'),
                'days' => (string) ($row === null ? 1 : $days->count($row->starts_on, $row->ends_on, $extra)),
                'extra' => $extra,
            ];
        })->all();

        // Until they have dates of their own, the installer works on all of the projects' days.
        $span = $installer === null ? null : ScheduleService::span($inquiry, collect($projects)->mapWithKeys(function (array $row) use ($days): array {
            $starts = CarbonImmutable::parse($row['starts_on']);

            return [$row['id'] => ['starts_on' => $starts, 'ends_on' => $days->end($starts, (int) $row['days'], $row['extra']), 'extra' => $row['extra']]];
        })->all());
        $starts = $installer->starts_on ?? $span['starts_on'] ?? null;
        $ends = $installer->ends_on ?? $span['ends_on'] ?? null;

        return [
            'delivery_date' => $latest === null ? $start->format('Y-m-d') : LocalTime::from($latest->delivery_starts_at)->format('Y-m-d'),
            'delivery_time' => $latest === null ? '09:00' : LocalTime::from($latest->delivery_starts_at)->format('H:i'),
            'delivery_hours' => (string) ($latest === null ? 2 : max(1, (int) round($latest->delivery_starts_at->diffInMinutes($latest->delivery_ends_at) / 60))),
            'projects' => $projects,
            'installer' => $starts === null || $ends === null ? null : [
                'starts_on' => $starts->format('Y-m-d'),
                'days' => (string) $days->count($starts, $ends, $span['extra'] ?? []),
            ],
            'reason' => '',
        ];
    }

    /**
     * Where this order's installer is booked on other open work, to warn of clashes.
     *
     * @return list<array{reference: string, from: string, to: string}>
     */
    private static function bookings(Inquiry $inquiry): array
    {
        $installer = ScheduleService::installer($inquiry);

        return $installer === null ? [] : array_values(InstallerAssignment::query()->booked()
            ->where('installer_id', $installer->installer_id)
            ->where('inquiry_id', '!=', $inquiry->id)
            ->whereNotNull('starts_on')->whereNotNull('ends_on')
            ->with('inquiry')
            ->orderBy('starts_on')
            ->get()
            ->map(fn (InstallerAssignment $one): array => [
                'reference' => $one->inquiry->reference,
                'from' => $one->starts_on?->format('Y-m-d') ?? '',
                'to' => $one->ends_on?->format('Y-m-d') ?? '',
            ])->all());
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
            $latest->response === null => ['label' => 'With the client', 'tone' => 'amber', 'text' => $approved === null
                ? "{$latest->name()} was sent ".LocalTime::since($latest->sent_at).'. The client is checking the dates.'
                : "{$latest->name()} was sent ".LocalTime::since($latest->sent_at).". Until the client approves it, {$approved->name()} stays in force."],
            $latest->response->decision === ScheduleDecision::AnotherDate => ['label' => 'Another date asked', 'tone' => 'rose', 'text' => 'The client asked for another date: '.($latest->response->reason ?? 'no reason given').'. Send them new dates.'],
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
            'reason' => $response->reason,
            'when' => LocalTime::shortDay($response->responded_at),
            'by' => $response->recordedBy === null ? null : "Recorded by {$response->recordedBy->name}",
        ];
    }

    /** The line under the target date in the list. */
    private static function note(Inquiry $inquiry, ?Schedule $approved, ?Schedule $latest): ?string
    {
        $reason = $inquiry->statusHistory->sortByDesc('id')->first()?->reason;

        return match (true) {
            $inquiry->status === InquiryStatus::Completed => 'Completed '.LocalTime::shortDay($inquiry->statusHistory->sortByDesc('id')->first()->changed_at ?? now()),
            in_array($inquiry->status, [InquiryStatus::Delayed, InquiryStatus::OnHold], true) && $reason !== null => $reason,
            $latest === null => 'Set the schedule',
            $latest->response?->decision === ScheduleDecision::AnotherDate => 'The client asked for another date',
            $latest->response === null && $approved === null => 'The client is checking the dates',
            $latest->response === null => 'New dates are with the client',
            $approved !== null && LocalTime::from($approved->delivery_starts_at)->isFuture() => 'Delivery on '.LocalTime::shortDay($approved->delivery_starts_at),
            default => self::current($inquiry, $approved),
        };
    }

    /** Which project is under way, from the approved dates. */
    private static function current(Inquiry $inquiry, ?Schedule $schedule): ?string
    {
        $today = LocalTime::now()->startOfDay();
        $now = $schedule?->projects->first(fn (ScheduleProject $row): bool => $row->starts_on->lte($today) && $row->ends_on->gte($today));
        $project = $now === null ? null : $inquiry->projects->firstWhere('id', $now->inquiry_project_id);

        return $now === null || $project === null ? null : "{$project->name} until ".$now->ends_on->format('M j');
    }
}
