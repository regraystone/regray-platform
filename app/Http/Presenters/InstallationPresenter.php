<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Support\LocalTime;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;

/**
 * The Installation Coordinator's orders: the one that is open with its
 * installer, checks and materials, and the others that wait.
 */
class InstallationPresenter
{
    public const array LOAD = [
        ...InstallerService::LOAD,
        'client.contacts', 'address.barangay.city.province', 'jobOrder.createdBy', 'conversation.members', 'installerAssignments.changeRequests.requestedBy',
        'projects.application', 'projects.items.product.images.file',
    ];

    /** How near another booking has to be to the target date to get in the way. */
    private const int DAYS = 7;

    /** @return array<string, mixed> */
    public static function of(Inquiry $inquiry, User $user): array
    {
        $jobOrder = $inquiry->jobOrder;
        $lines = JobOrderService::lines($inquiry);
        $current = InstallerService::current($inquiry);
        $listed = self::listed($inquiry);
        $asked = InstallerService::changeAsked($inquiry);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'state' => self::state($inquiry),
            'waiting' => $inquiry->status === InquiryStatus::AssigningInstallers ? self::waiting($inquiry) : null,
            'job_order' => $jobOrder === null ? null : [
                'number' => $jobOrder->number,
                'by' => $jobOrder->createdBy->name,
                'file' => $jobOrder->file === null ? null : JobOrderPresenter::file($jobOrder->file),
            ],
            'chat_id' => $inquiry->chatIdFor($user),
            'listed' => $listed === null ? null : LocalTime::shortDay($listed->changed_at),
            'released' => InstallerService::isReleased($inquiry),
            'locked' => InstallerService::locked($inquiry),
            'blocker' => InstallerService::blocker($inquiry),
            'installer' => $current === null ? null : [
                'id' => $current->installer_id,
                'name' => $current->installer->name,
                'phone' => $current->installer->phone === null ? null : PhoneNumber::display($current->installer->phone),
            ],
            // The Project Coordinator asked for someone else in their place.
            'change_asked' => $asked === null ? null : [
                'by' => $asked->requestedBy->name,
                'reason' => $asked->reason,
                'when' => LocalTime::shortDay($asked->created_at),
            ],
            'past' => array_values($inquiry->installerAssignments->whereNotNull('removed_at')->sortByDesc('id')->map(fn (InstallerAssignment $one): array => [
                'name' => $one->installer->name,
                'reason' => $one->removal_reason,
                'when' => $one->removed_at === null ? null : LocalTime::shortDay($one->removed_at),
            ])->all()),
            'projects' => InstallerService::projects($inquiry)->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service' => implode(', ', array_filter([$project->service->name, $project->application?->name])),
                'photo' => QuotationPresenter::photo($project),
                'lines' => array_values($lines->where('inquiry_project_id', $project->id)->map(fn (QuotationItem $line): array => [
                    'name' => $line->name,
                    'details' => implode(', ', array_filter([$line->details, QuotationPresenter::input($line->quantity).' '.$line->unit->value])),
                ])->all()),
                'checked' => $project->checked_assignment_id !== null,
                'checked_by' => $project->checkedAssignment?->installer->name,
                'supplies' => self::supplies($project),
            ])->all(),
            'site' => [
                'address' => $inquiry->address?->line(),
                'contact' => JobOrderPresenter::contact($inquiry),
                'target_date' => $inquiry->target_date?->format('M j, Y'),
                'target_day' => $inquiry->target_date?->format('M j'),
            ],
        ];
    }

    /**
     * Its installer and materials list, for all staff to read. Null until its
     * job order sends it to the installers. Needs InquiryPresenter::DETAIL.
     *
     * @return array<string, mixed>|null
     */
    public static function summary(Inquiry $inquiry): ?array
    {
        if (! InstallerService::reached($inquiry)) {
            return null;
        }

        $installer = InstallerService::current($inquiry)?->installer;
        $listed = self::listed($inquiry);

        return [
            'state' => self::state($inquiry),
            'installer' => $installer === null ? null : [
                'name' => $installer->name,
                'phone' => $installer->phone === null ? null : PhoneNumber::display($installer->phone),
            ],
            'listed' => $listed === null ? null : LocalTime::shortDay($listed->changed_at).($listed->changedBy === null ? '' : " by {$listed->changedBy->name}"),
            'projects' => InstallerService::projects($inquiry)->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'checked' => $project->checked_assignment_id !== null,
                'supplies' => self::supplies($project),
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
        $bookings = InstallerPresenter::bookings($installers->map(fn (Installer $installer): int => $installer->id)->values()->all(), $inquiry);

        return array_values($installers->map(function (Installer $installer) use ($bookings, $inquiry): array {
            $mine = $bookings->get($installer->id, collect());
            $busy = $inquiry->target_date !== null && $mine->contains(fn (InstallerAssignment $one): bool => self::near($one, $inquiry->target_date));

            return [
                'id' => $installer->id,
                'name' => $installer->name,
                'free' => match (true) {
                    $busy => ['label' => 'Busy', 'tone' => 'amber'],
                    $inquiry->target_date === null && $mine->isNotEmpty() => ['label' => 'Booked', 'tone' => 'slate'],
                    default => ['label' => 'Free', 'tone' => 'green'],
                },
                'bookings' => array_values($mine->map(fn (InstallerAssignment $one): string => "{$one->inquiry->reference}, {$one->inquiry->title()}, ".(InstallerPresenter::dates($one) ?? lcfirst(InstallerPresenter::when($one))))->all()),
            ];
        })->sortBy(fn (array $row): int => $row['free']['tone'] === 'green' ? 0 : 1)->values()->all());
    }

    /**
     * One that waits, in the queue. Needs InstallerService::LOAD and client.
     *
     * @return array<string, mixed>
     */
    public static function card(Inquiry $inquiry): array
    {
        return [
            'url' => route('installation.assignments.show', $inquiry, absolute: false),
            'kind' => self::state($inquiry)['label'],
            'waiting' => self::waiting($inquiry),
            'heading' => $inquiry->reference,
            'who' => $inquiry->client->full_name,
            'amount' => $inquiry->target_date === null ? 'No target date' : 'Due '.$inquiry->target_date->format('M j, Y'),
        ];
    }

    /**
     * What happens next on the inquiry page, while the order waits for the
     * coordinator or for a new check. Needs LOAD.
     *
     * @return array{title: string, text: string}|null
     */
    public static function next(Inquiry $inquiry): ?array
    {
        $current = InstallerService::current($inquiry);
        $unchecked = InstallerService::unchecked($inquiry);

        if ($current !== null && InstallerService::changeAsked($inquiry) !== null) {
            return ['title' => "{$current->installer->name} has to be replaced.", 'text' => 'The Project Coordinator asked for another installer.'];
        }

        if ($inquiry->status !== InquiryStatus::AssigningInstallers) {
            return $current === null || ! InstallerService::needsCheck($inquiry) ? null : [
                'title' => "{$current->installer->name} still has to check {$unchecked?->name}.",
                'text' => 'The job order or the installer changed after the list was submitted.',
            ];
        }

        $blocker = InstallerService::blocker($inquiry);

        return match (true) {
            $current === null => ['title' => 'It needs an installer.', 'text' => 'One installer does the whole inquiry.'],
            $blocker === null => ['title' => 'The materials list is ready.', 'text' => 'Submit it to Supply Operations.'],
            JobOrderService::needsUpdate($inquiry), JobOrderService::decidingRevision($inquiry) !== null => ['title' => "{$current->installer->name} is assigned.", 'text' => $blocker],
            self::state($inquiry)['label'] === 'Materials needed' => ['title' => "{$current->installer->name} is assigned.", 'text' => 'Add the materials needed, then submit the list.'],
            default => ['title' => "{$current->installer->name} still has to check {$unchecked?->name}.", 'text' => 'Then submit the materials list.'],
        };
    }

    /**
     * What the coordinator can do with its installer, in the inquiries list.
     *
     * @return array{label: string, url: string}|null
     */
    public static function action(Inquiry $inquiry): ?array
    {
        $current = InstallerService::current($inquiry);
        $assignment = route('installation.assignments.show', $inquiry, absolute: false);

        return match (true) {
            InstallerService::locked($inquiry) !== null => $current === null ? null : ['label' => 'See installer', 'url' => route('installation.installers.show', $current->installer_id, absolute: false)],
            $current === null => ['label' => 'Assign installer', 'url' => $assignment],
            InstallerService::isReleased($inquiry) => ['label' => 'Replace installer', 'url' => $assignment],
            InstallerService::isListed($inquiry) => ['label' => 'Change installer', 'url' => $assignment],
            default => ['label' => 'Continue assignment', 'url' => $assignment],
        };
    }

    /** When its materials list went to Supply Operations. It returns to that status when a preorder arrives. */
    private static function listed(Inquiry $inquiry): ?InquiryStatusHistory
    {
        return $inquiry->statusHistory->first(fn (InquiryStatusHistory $row): bool => $row->status === InquiryStatus::PreparingMaterials);
    }

    /** @return list<array{id: int, product_id: string, name: string, quantity: string}> */
    private static function supplies(InquiryProject $project): array
    {
        return array_values($project->neededSupplies()->map(fn (ProjectSupply $supply): array => [
            'id' => $supply->id,
            'product_id' => (string) $supply->product_id,
            'name' => $supply->product->name,
            'quantity' => QuotationPresenter::input($supply->quantity),
        ])->all());
    }

    /** @return array{label: string, tone: string} */
    private static function state(Inquiry $inquiry): array
    {
        return match (true) {
            InstallerService::changeAsked($inquiry) !== null => ['label' => 'Reassign asked', 'tone' => 'rose'],
            InstallerService::needsCheck($inquiry) => ['label' => 'Check again', 'tone' => 'amber'],
            InstallerService::isListed($inquiry) => ['label' => 'List submitted', 'tone' => 'green'],
            $inquiry->status !== InquiryStatus::AssigningInstallers => InquiryPresenter::status($inquiry),
            InstallerService::current($inquiry) === null => ['label' => 'New', 'tone' => 'slate'],
            $inquiry->projects->every(fn (InquiryProject $project): bool => $project->neededSupplies()->isEmpty()) => ['label' => 'Materials needed', 'tone' => 'amber'],
            default => ['label' => 'Materials started', 'tone' => 'amber'],
        };
    }

    /** Since another installer was asked for, its job order went out, or what was checked changed when the query brings changed_at. */
    private static function waiting(Inquiry $inquiry): ?string
    {
        $since = InstallerService::changeAsked($inquiry)->created_at
            ?? ($inquiry->status === InquiryStatus::AssigningInstallers ? $inquiry->jobOrder?->issued_at : $inquiry->getAttribute('changed_at'));

        return $since?->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
    }

    /** Whether a booking falls within a week of the target date. Its own dates, or its order's target date until those are set. */
    private static function near(InstallerAssignment $one, CarbonInterface $target): bool
    {
        $from = $target->copy()->subDays(self::DAYS);
        $to = $target->copy()->addDays(self::DAYS);
        $starts = $one->starts_on ?? $one->inquiry->target_date;
        $ends = $one->ends_on ?? $one->inquiry->target_date;

        return $starts !== null && $ends !== null && $starts->lte($to) && $ends->gte($from);
    }
}
