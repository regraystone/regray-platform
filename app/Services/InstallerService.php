<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Exceptions\ActionBlocked;
use App\Http\Presenters\QuotationPresenter;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\InstallerAssignment;
use App\Models\Product;
use App\Models\ProjectSupply;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Installation Coordinator's side. They keep the installer list, pick the
 * installers for each project that is installed on site and name a lead, and
 * type in the materials list the installers give: the installers check the
 * stone and furniture on the job order, and add the supplies each project
 * needs. Submitting the list sends the order on to Supply Operations. The list
 * is internal and never changes the quotation or the total.
 */
class InstallerService
{
    /** What it reads. */
    public const array LOAD = [
        ...JobOrderService::LOAD,
        'statusHistory', 'projects.service', 'projects.assignments.installer', 'projects.assignments.changeRequests', 'projects.supplies.product',
    ];

    /** Where all work on an inquiry has stopped. */
    private const array CLOSED = [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly MaterialReleaseService $release,
        private readonly WorkNotifier $notifier,
    ) {}

    /**
     * The projects installed on site, the only ones with installers. Needs projects.service.
     *
     * @return Collection<int, InquiryProject>
     */
    public static function projects(Inquiry $inquiry): Collection
    {
        return Collection::make($inquiry->projects->filter(fn (InquiryProject $project): bool => $project->service->isInstalled())->values()->all());
    }

    /**
     * A project's installers now, the lead first. Needs projects.assignments.
     *
     * @return Collection<int, InstallerAssignment>
     */
    public static function current(InquiryProject $project): Collection
    {
        return Collection::make($project->assignments->whereNull('removed_at')->sortByDesc('is_lead')->values()->all());
    }

    /** It was at Assigning installers at some point. Reads statusHistory. */
    public static function reached(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => $row->status === InquiryStatus::AssigningInstallers);
    }

    /** Its materials list went to Supply Operations. Reads statusHistory. */
    public static function isListed(Inquiry $inquiry): bool
    {
        return self::reached($inquiry)
            && $inquiry->statusHistory->contains(fn ($row): bool => $row->status === InquiryStatus::PreparingMaterials);
    }

    /** Why its installers or supplies cannot change now, or null when they can. Reads statusHistory. */
    public static function locked(Inquiry $inquiry): ?string
    {
        return match (true) {
            ! self::reached($inquiry) => "{$inquiry->reference} has no installers to assign.",
            in_array($inquiry->status, self::CLOSED, true) => "{$inquiry->reference} is at {$inquiry->status->label()}, so its installers and materials cannot change now.",
            default => null,
        };
    }

    /**
     * Why the materials list cannot be submitted now, or null when it can.
     * The projects the installers checked are those in $checked. Needs LOAD.
     *
     * @param  list<int>|null  $checked  Null to leave the check out, as the page does before it is ticked.
     */
    public static function blocker(Inquiry $inquiry, ?array $checked = null): ?string
    {
        if ($inquiry->status !== InquiryStatus::AssigningInstallers) {
            return self::isListed($inquiry)
                ? 'The materials list is already with Supply Operations. You can still add supplies.'
                : "{$inquiry->reference} is at {$inquiry->status->label()}, so its materials list cannot be submitted now.";
        }

        if (JobOrderService::needsUpdate($inquiry)) {
            return "{$inquiry->jobOrder?->number} is being updated for {$inquiry->acceptedQuotation()?->name()}. Submit the list once Operations updates it.";
        }

        $deciding = JobOrderService::decidingRevision($inquiry);

        if ($deciding !== null) {
            return "Revision {$deciding->name()} is being decided. Submit the list once the client approves it.";
        }

        foreach (self::projects($inquiry) as $project) {
            $installers = self::current($project);

            if ($installers->isEmpty()) {
                return "Assign installers to {$project->name} first.";
            }

            if ($checked !== null && ! in_array($project->id, $checked, true)) {
                return "The installers have to check the stone and furniture for {$project->name}.";
            }
        }

        return null;
    }

    public function add(User $by, string $name, string $phone): Installer
    {
        return DB::transaction(function () use ($by, $name, $phone): Installer {
            $installer = Installer::create(['name' => $name, 'phone' => $phone]);
            $this->audit->record($by, 'installer.added', $installer, ['name' => [null, $name], 'phone' => [null, $phone]]);

            return $installer;
        });
    }

    /** Changes their details. One who stops working with Regray cannot still be booked. */
    public function update(Installer $installer, User $by, string $name, string $phone, bool $isActive): void
    {
        DB::transaction(function () use ($installer, $by, $name, $phone, $isActive): void {
            $installer = Installer::query()->lockForUpdate()->findOrFail($installer->id);

            if ($installer->is_active && ! $isActive && $installer->assignments()->booked()->exists()) {
                throw new ActionBlocked("{$installer->name} is still on open work. Give that work to someone else first.");
            }

            $values = array_filter([
                'name' => [$installer->name, $name],
                'phone' => [$installer->phone, $phone],
                'is_active' => [$installer->is_active, $isActive],
            ], fn (array $pair): bool => $pair[0] !== $pair[1]);

            if ($values === []) {
                return;
            }

            $installer->update(['name' => $name, 'phone' => $phone, 'is_active' => $isActive]);
            $this->audit->record($by, 'installer.updated', $installer, $values);
        });
    }

    /** Puts an installer on a project. The first one on it leads. */
    public function assign(Inquiry $inquiry, InquiryProject $project, Installer $installer, User $by, bool $lead = false): InstallerAssignment
    {
        return DB::transaction(function () use ($inquiry, $project, $installer, $by, $lead): InstallerAssignment {
            [$inquiry, $project] = $this->lock($inquiry, $project);

            if (! $installer->is_active) {
                throw new ActionBlocked("{$installer->name} no longer works with Regray.");
            }

            $current = self::current($project);

            if ($current->contains('installer_id', $installer->id)) {
                throw new ActionBlocked("{$installer->name} is already on {$project->name}.");
            }

            $lead = $lead || $current->isEmpty();

            if ($lead) {
                $project->assignments()->whereNull('removed_at')->update(['is_lead' => false]);
            }

            $assignment = $project->assignments()->create([
                'installer_id' => $installer->id,
                'is_lead' => $lead,
                'assigned_by' => $by->id,
            ]);

            $this->audit->record($by, 'installer.assigned', $inquiry, [
                'installer' => [null, $installer->name],
                'project' => [null, $project->name],
                'is_lead' => [null, $lead],
            ]);

            return $assignment;
        });
    }

    /** Makes one of a project's installers its lead. */
    public function makeLead(Inquiry $inquiry, InstallerAssignment $assignment, User $by): void
    {
        DB::transaction(function () use ($inquiry, $assignment, $by): void {
            [$inquiry, $project] = $this->lock($inquiry, $assignment->project);
            $assignment = self::current($project)->firstWhere('id', $assignment->id) ?? throw new ActionBlocked('That installer is no longer on the project.');

            if ($assignment->is_lead) {
                return;
            }

            $was = self::current($project)->firstWhere('is_lead', true);
            $project->assignments()->whereNull('removed_at')->update(['is_lead' => false]);
            $assignment->update(['is_lead' => true]);

            $this->audit->record($by, 'installer.lead', $inquiry, [
                'lead' => [$was?->installer->name, $assignment->installer->name],
                'project' => [null, $project->name],
            ]);
        });
    }

    /**
     * Takes an installer off a project. Until the list is submitted it is
     * only a pick, so it goes. After that it needs a reason and stays on the
     * project as a past assignment. A project keeps at least one installer
     * once the list is out: replace the last one instead.
     */
    public function remove(Inquiry $inquiry, InstallerAssignment $assignment, User $by, ?string $reason): void
    {
        DB::transaction(function () use ($inquiry, $assignment, $by, $reason): void {
            [$inquiry, $project] = $this->lock($inquiry, $assignment->project);
            $current = self::current($project);
            $assignment = $current->firstWhere('id', $assignment->id) ?? throw new ActionBlocked('That installer is no longer on the project.');
            $isListed = self::isListed($inquiry);
            $wasLead = $assignment->is_lead;

            if ($isListed && $current->count() === 1) {
                throw new ActionBlocked("{$assignment->installer->name} is the only installer on {$project->name}. Replace them instead.");
            }

            if ($isListed && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Say why they come off the project.']);
            }

            if ($isListed) {
                $assignment->update(['removed_at' => now(), 'removal_reason' => trim((string) $reason), 'is_lead' => false]);
                $assignment->changeRequests()->whereNull('resolved_at')->update(['resolved_at' => now()]);
            } else {
                $assignment->delete();
            }

            $next = $wasLead ? $current->first(fn (InstallerAssignment $one): bool => $one->isNot($assignment)) : null;
            $next?->update(['is_lead' => true]);

            $this->audit->record($by, 'installer.removed', $inquiry, array_filter([
                'installer' => [$assignment->installer->name, null],
                'project' => [null, $project->name],
                'lead' => $next === null ? null : [$assignment->installer->name, $next->installer->name],
            ]), $isListed ? trim((string) $reason) : null);
        });
    }

    /** Gives an installer's place on a project to another, with a reason. The old one stays as a past assignment. */
    public function replace(Inquiry $inquiry, InstallerAssignment $assignment, Installer $installer, User $by, string $reason): InstallerAssignment
    {
        return DB::transaction(function () use ($inquiry, $assignment, $installer, $by, $reason): InstallerAssignment {
            [$inquiry, $project] = $this->lock($inquiry, $assignment->project);
            $current = self::current($project);
            $assignment = $current->firstWhere('id', $assignment->id) ?? throw new ActionBlocked('That installer is no longer on the project.');

            if (! $installer->is_active) {
                throw new ActionBlocked("{$installer->name} no longer works with Regray.");
            }

            if ($current->contains('installer_id', $installer->id)) {
                throw new ActionBlocked("{$installer->name} is already on {$project->name}.");
            }

            $wasLead = $assignment->is_lead;
            $assignment->update(['removed_at' => now(), 'removal_reason' => $reason, 'is_lead' => false]);
            // The Project Coordinator's request to reassign them is done.
            $assignment->changeRequests()->whereNull('resolved_at')->update(['resolved_at' => now()]);
            $new = $project->assignments()->create([
                'installer_id' => $installer->id,
                'is_lead' => $wasLead,
                'assigned_by' => $by->id,
            ]);

            $this->audit->record($by, 'installer.reassigned', $inquiry, [
                'installer' => [$assignment->installer->name, $installer->name],
                'project' => [null, $project->name],
            ], $reason);

            return $new;
        });
    }

    /** Adds a supply the installers need. After the list is out, Supply Operations releases it the same way. */
    public function addSupply(Inquiry $inquiry, InquiryProject $project, Product $product, string $quantity, User $by): ProjectSupply
    {
        return DB::transaction(function () use ($inquiry, $project, $product, $quantity, $by): ProjectSupply {
            [$inquiry, $project] = $this->lock($inquiry, $project);

            if ($product->type !== ProductType::Supply || ! $product->is_active) {
                throw new ActionBlocked("{$product->name} is not a supply in the inventory.");
            }

            $supply = $project->supplies()->create([
                'product_id' => $product->id,
                'quantity' => $quantity,
                'added_by' => $by->id,
                'created_at' => now(),
            ]);

            $this->audit->record($by, 'supply.added', $inquiry, [
                'supply' => [null, self::supply($supply->setRelation('product', $product))],
                'project' => [null, $project->name],
            ]);

            // One added after the list is out is released the same way.
            if (self::isListed($inquiry)) {
                $this->notifier->suppliesAdded($inquiry, self::supply($supply), $project->name, $by);
            }

            return $supply;
        });
    }

    /** Takes a supply off the list. Only before the list goes to Supply Operations. */
    public function removeSupply(Inquiry $inquiry, ProjectSupply $supply, User $by): void
    {
        DB::transaction(function () use ($inquiry, $supply, $by): void {
            [$inquiry, $project] = $this->lock($inquiry, $supply->project);

            if (self::isListed($inquiry)) {
                throw new ActionBlocked('The list is with Supply Operations, so its supplies stay. Message them if one is not needed.');
            }

            $supply->delete();
            $this->audit->record($by, 'supply.removed', $inquiry, [
                'supply' => [self::supply($supply), null],
                'project' => [null, $project->name],
            ]);
        });
    }

    /**
     * Sends the materials list to Supply Operations. The installers checked
     * the stone and furniture on the job order for each project in $checked.
     *
     * @param  list<int>  $checked
     */
    public function submit(Inquiry $inquiry, User $by, array $checked): void
    {
        DB::transaction(function () use ($inquiry, $by, $checked): void {
            $inquiry = Inquiry::query()->lockForUpdate()
                ->with([...self::LOAD, 'client', 'staff.user', 'conversation'])
                ->findOrFail($inquiry->id);
            $blocker = self::blocker($inquiry, $checked);

            if ($blocker !== null) {
                throw new ActionBlocked($blocker);
            }

            $projects = self::projects($inquiry);
            $this->audit->record($by, 'materials.submitted', $inquiry, [
                'installers' => [null, $projects->map(fn (InquiryProject $project): string => "{$project->name}: ".self::current($project)->map(fn (InstallerAssignment $one): string => $one->installer->name.($one->is_lead ? ' (lead)' : ''))->join(', '))->join('. ')],
                'supplies' => [null, (string) $projects->sum(fn (InquiryProject $project): int => $project->supplies->count())],
            ], 'The installers checked the stone and furniture on the job order.');

            $this->inquiries->changeStatus($inquiry, InquiryStatus::PreparingMaterials, $by);
            $this->release->started($inquiry, $by, listed: true);
        });
    }

    /** "12 × Floor adhesive, 25 kg bag". Needs product. */
    public static function supply(ProjectSupply $supply): string
    {
        return QuotationPresenter::input($supply->quantity).' × '.$supply->product->name;
    }

    /**
     * Locks the inquiry while its installers or supplies change, and checks
     * the project is one of its installed ones.
     *
     * @return array{0: Inquiry, 1: InquiryProject}
     */
    private function lock(Inquiry $inquiry, InquiryProject $project): array
    {
        $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($inquiry->id);
        $locked = self::locked($inquiry);

        if ($locked !== null) {
            throw new ActionBlocked($locked);
        }

        $project = self::projects($inquiry)->firstWhere('id', $project->id)
            ?? throw new ActionBlocked("{$project->name} is not installed on site, so it has no installers.");

        return [$inquiry, $project];
    }
}
