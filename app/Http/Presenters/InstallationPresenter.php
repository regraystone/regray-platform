<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The Installation Coordinator's pages: an order's projects with their
 * installers and supplies, and the installers with where they are booked.
 */
class InstallationPresenter
{
    public const array LOAD = [
        ...InstallerService::LOAD,
        'client', 'address.barangay.city.province', 'jobOrder.file',
        'projects.assignments.assignedBy', 'projects.assignments.changeRequests.requestedBy', 'projects.supplies.addedBy', 'projects.items.product.images.file',
    ];

    /** How near another booking has to be to the target date to get in the way. */
    private const int DAYS = 7;

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry): array
    {
        $jobOrder = $inquiry->jobOrder;
        $lines = JobOrderService::lines($inquiry);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'address' => $inquiry->address?->line(),
            'job_order' => $jobOrder === null ? null : [
                'number' => $jobOrder->number,
                'file' => $jobOrder->file === null ? null : JobOrderPresenter::file($jobOrder->file),
            ],
            'listed' => InstallerService::isListed($inquiry),
            'locked' => InstallerService::locked($inquiry),
            'blocker' => InstallerService::blocker($inquiry),
            'projects' => InstallerService::projects($inquiry)->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service' => $project->service->name,
                'photo' => QuotationPresenter::photo($project),
                'lines' => array_values($lines->where('inquiry_project_id', $project->id)->map(fn (QuotationItem $line): array => [
                    'name' => $line->name,
                    'details' => $line->details,
                    'quantity' => QuotationPresenter::input($line->quantity).' '.$line->unit->value,
                ])->all()),
                'installers' => InstallerService::current($project)->map(fn (InstallerAssignment $one): array => [
                    'id' => $one->id,
                    'installer_id' => $one->installer_id,
                    'name' => $one->installer->name,
                    'phone' => $one->installer->phone === null ? null : PhoneNumber::display($one->installer->phone),
                    'lead' => $one->is_lead,
                    'dates' => self::dates($one),
                    // The Project Coordinator asked for someone else in their place.
                    'change_asked' => ($asked = $one->changeRequests->whereNull('resolved_at')->first()) === null ? null : [
                        'by' => $asked->requestedBy->name,
                        'reason' => $asked->reason,
                        'when' => LocalTime::shortDay($asked->created_at),
                    ],
                ])->all(),
                'past' => array_values($project->assignments->whereNotNull('removed_at')->sortByDesc('removed_at')->map(fn (InstallerAssignment $one): array => [
                    'name' => $one->installer->name,
                    'reason' => $one->removal_reason,
                    'when' => $one->removed_at === null ? null : LocalTime::shortDay($one->removed_at),
                ])->all()),
                'supplies' => $project->supplies->map(fn (ProjectSupply $supply): array => [
                    'id' => $supply->id,
                    'name' => $supply->product->name,
                    'quantity' => QuotationPresenter::input($supply->quantity),
                    'by' => $supply->addedBy->name,
                    'when' => LocalTime::shortDay($supply->created_at),
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * The active installers, with where else each is booked and whether that
     * gets in the way of this order's target date.
     *
     * @return list<array<string, mixed>>
     */
    public static function choices(Inquiry $inquiry): array
    {
        $installers = Installer::query()->active()->orderBy('name')->get();
        $bookings = self::bookings($installers->map(fn (Installer $installer): int => $installer->id)->values()->all(), $inquiry);

        return array_values($installers->map(function (Installer $installer) use ($bookings, $inquiry): array {
            $mine = $bookings->get($installer->id, collect());
            $busy = $inquiry->target_date !== null && $mine->contains(fn (InstallerAssignment $one): bool => self::near($one, $inquiry->target_date));

            return [
                'id' => $installer->id,
                'name' => $installer->name,
                'phone' => $installer->phone === null ? null : PhoneNumber::display($installer->phone),
                'free' => match (true) {
                    $mine->isEmpty() => ['label' => 'Free', 'tone' => 'green'],
                    $inquiry->target_date === null => ['label' => 'On '.self::count($mine), 'tone' => 'slate'],
                    $busy => ['label' => 'Busy around '.$inquiry->target_date->format('M j'), 'tone' => 'amber'],
                    default => ['label' => 'Free around '.$inquiry->target_date->format('M j'), 'tone' => 'green'],
                },
                'bookings' => self::booked($mine),
            ];
        })->sortBy(fn (array $row): int => $row['free']['tone'] === 'green' ? 0 : 1)->values()->all());
    }

    /**
     * The installer list: each with where they are booked and when they are next free.
     *
     * @param  Collection<int, Installer>  $installers
     * @return list<array<string, mixed>>
     */
    public static function installers(Collection $installers): array
    {
        $bookings = self::bookings($installers->map(fn (Installer $installer): int => $installer->id)->values()->all(), null);
        $today = LocalTime::now()->startOfDay();

        return array_values($installers->map(function (Installer $installer) use ($bookings, $today): array {
            $mine = $bookings->get($installer->id, collect());
            $now = $mine->first(fn (InstallerAssignment $one): bool => $one->starts_on !== null && $one->ends_on !== null && $one->starts_on->lte($today) && $one->ends_on->gte($today));
            $last = $mine->every(fn (InstallerAssignment $one): bool => $one->ends_on !== null) ? $mine->max('ends_on') : null;

            return [
                'id' => $installer->id,
                'name' => $installer->name,
                'phone' => $installer->phone,
                'phone_display' => $installer->phone === null ? null : PhoneNumber::display($installer->phone),
                'active' => $installer->is_active,
                'working' => $now === null ? null : "{$now->project->inquiry->reference}, {$now->project->name}",
                'next_free' => match (true) {
                    ! $installer->is_active => null,
                    $mine->isEmpty() => 'Free now',
                    $last !== null => 'Free from '.$last->copy()->addDay()->format('M j'),
                    default => 'Dates not set yet',
                },
                'bookings' => self::booked($mine),
                'booked' => $mine->isNotEmpty(),
            ];
        })->all());
    }

    /**
     * A row of the assignments list. Needs InstallerService::LOAD and client.
     *
     * @return array<string, mixed>
     */
    public static function row(Inquiry $inquiry): array
    {
        $projects = InstallerService::projects($inquiry);
        $listed = InstallerService::isListed($inquiry);
        $picked = $projects->filter(fn (InquiryProject $project): bool => InstallerService::current($project)->isNotEmpty())->count();
        $asked = $projects->contains(fn (InquiryProject $project): bool => InstallerService::current($project)->contains(fn (InstallerAssignment $one): bool => $one->changeRequests->whereNull('resolved_at')->isNotEmpty()));

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'job_order' => $inquiry->jobOrder?->number,
            'issued' => $inquiry->jobOrder?->issued_at === null ? null : LocalTime::shortDay($inquiry->jobOrder->issued_at),
            'projects' => $projects->map(fn (InquiryProject $project): array => [
                'name' => $project->name,
                'installers' => InstallerService::current($project)->map(fn (InstallerAssignment $one): string => $one->installer->name)->join(', ') ?: null,
            ])->all(),
            'state' => match (true) {
                $asked => ['label' => 'Reassign asked', 'tone' => 'rose'],
                $listed => ['label' => 'List submitted', 'tone' => 'green'],
                $picked === 0 => ['label' => 'Not started', 'tone' => 'slate'],
                $picked < $projects->count() => ['label' => "{$picked} of {$projects->count()} projects", 'tone' => 'amber'],
                default => ['label' => 'Materials list next', 'tone' => 'blue'],
            },
            'action' => match (true) {
                $asked => 'Reassign',
                $listed => 'Open',
                $picked === 0 => 'Assign',
                default => 'Continue',
            },
            'waiting' => $inquiry->status === InquiryStatus::AssigningInstallers || $asked,
        ];
    }

    /**
     * The open work each installer is booked on, other than this inquiry's.
     *
     * @param  array<int, int>  $installers
     * @return Collection<int, Collection<int, InstallerAssignment>>
     */
    private static function bookings(array $installers, ?Inquiry $except): Collection
    {
        return Collection::make(InstallerAssignment::query()->booked()
            ->whereIn('installer_id', $installers)
            ->when($except !== null, fn ($query) => $query->whereHas('project', fn ($project) => $project->where('inquiry_id', '!=', $except?->id)))
            ->with('project.inquiry')
            ->orderBy('starts_on')->orderBy('id')
            ->get()->all())
            ->groupBy('installer_id');
    }

    /**
     * @param  Collection<int, InstallerAssignment>  $bookings
     * @return list<array{reference: string, project: string, when: string, lead: bool}>
     */
    private static function booked(Collection $bookings): array
    {
        return array_values($bookings->map(fn (InstallerAssignment $one): array => [
            'reference' => $one->project->inquiry->reference,
            'project' => $one->project->name,
            'when' => self::dates($one) ?? ($one->project->inquiry->target_date === null ? 'No dates yet' : 'Target '.$one->project->inquiry->target_date->format('M j')),
            'lead' => $one->is_lead,
        ])->all());
    }

    /** "Jan 4 to 14", once the Project Coordinator sets them. */
    private static function dates(InstallerAssignment $one): ?string
    {
        if ($one->starts_on === null || $one->ends_on === null) {
            return null;
        }

        return $one->starts_on->format('M j').' to '.($one->starts_on->isSameMonth($one->ends_on) ? $one->ends_on->format('j') : $one->ends_on->format('M j'));
    }

    /** Whether a booking falls within a week of the target date. Its own dates, or its order's target date until those are set. */
    private static function near(InstallerAssignment $one, CarbonInterface $target): bool
    {
        $from = $target->copy()->subDays(self::DAYS);
        $to = $target->copy()->addDays(self::DAYS);
        $starts = $one->starts_on ?? $one->project->inquiry->target_date;
        $ends = $one->ends_on ?? $one->project->inquiry->target_date;

        return $starts !== null && $ends !== null && $starts->lte($to) && $ends->gte($from);
    }

    /** @param  Collection<int, InstallerAssignment>  $bookings */
    private static function count(Collection $bookings): string
    {
        $count = $bookings->count();

        return $count === 1 ? '1 project' : "{$count} projects";
    }
}
