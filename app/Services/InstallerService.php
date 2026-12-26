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
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\StockLevels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Installation Coordinator's side. They keep the installer list, assign the
 * one installer who does an inquiry, and type in the materials list the
 * installer gives, then or later: the installer checks the stone and furniture
 * of each project on the job order, and adds the supplies it needs. Submitting
 * the list sends the order on to Supply Operations. The list is internal and
 * never changes the quotation or the total.
 */
class InstallerService
{
    /** What it reads. */
    public const array LOAD = [
        ...JobOrderService::LOAD,
        'statusHistory', 'projects.service', 'projects.supplies.product', 'projects.checkedAssignment.installer', 'installerAssignments.installer',
    ];

    /** Where all work on an inquiry has stopped. */
    private const array CLOSED = [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund];

    /** What an inquiry only reaches once all its materials are released. */
    private const array RELEASED = [InquiryStatus::NotStarted, InquiryStatus::Production, InquiryStatus::ForDelivery, InquiryStatus::ForInstallation, InquiryStatus::Ongoing];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly ConversationService $chats,
        private readonly MaterialReleaseService $release,
        private readonly WorkNotifier $notifier,
    ) {}

    /**
     * The projects installed on site, the only ones an installer checks. Needs projects.service.
     *
     * @return Collection<int, InquiryProject>
     */
    public static function projects(Inquiry $inquiry): Collection
    {
        return Collection::make($inquiry->projects->filter(fn (InquiryProject $project): bool => $project->service->isInstalled())->values()->all());
    }

    /** The installer who does it, or null. Reads installerAssignments. */
    public static function current(Inquiry $inquiry): ?InstallerAssignment
    {
        return $inquiry->installerAssignments->firstWhere('removed_at', null);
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

    /**
     * Supply Operations released its materials. Until then the coordinator
     * changes the installer and the materials freely. Reads statusHistory.
     *
     * shortcut: goes by the inquiry's status, so a partial release does not count. Check each supply once Supply Operations is built.
     */
    public static function isReleased(Inquiry $inquiry): bool
    {
        return self::isListed($inquiry)
            && $inquiry->statusHistory->contains(fn ($row): bool => in_array($row->status, self::RELEASED, true));
    }

    /** The first project the installer still has to check, or null. Needs projects.service. */
    public static function unchecked(Inquiry $inquiry): ?InquiryProject
    {
        return self::projects($inquiry)->first(fn (InquiryProject $project): bool => $project->checked_assignment_id === null);
    }

    /** Why its installer or materials cannot change now, or null when they can. Reads statusHistory. */
    public static function locked(Inquiry $inquiry): ?string
    {
        return match (true) {
            ! self::reached($inquiry) => "{$inquiry->reference} has no installer to assign.",
            // A declined refund resumes the work, with the same installer.
            $inquiry->status === InquiryStatus::ForRefund => "{$inquiry->reference} waits for a refund decision, so its installer and materials cannot change now.",
            in_array($inquiry->status, self::CLOSED, true) => "{$inquiry->reference} is at {$inquiry->status->label()}, so its installer and materials cannot change now.",
            default => null,
        };
    }

    /** Why the materials list cannot be submitted now, or null when it can. Needs LOAD. */
    public static function blocker(Inquiry $inquiry): ?string
    {
        if ($inquiry->status !== InquiryStatus::AssigningInstallers) {
            return self::isListed($inquiry)
                ? 'The materials list is already with Supply Operations. You can still add materials.'
                : "{$inquiry->reference} is at {$inquiry->status->label()}, so its materials list cannot be submitted now.";
        }

        if (JobOrderService::needsUpdate($inquiry)) {
            return "{$inquiry->jobOrder?->number} is being updated for {$inquiry->acceptedQuotation()?->name()}. Submit the list once Operations updates it.";
        }

        $deciding = JobOrderService::decidingRevision($inquiry);

        if ($deciding !== null) {
            return "Revision {$deciding->name()} is being decided. Submit the list once the client approves it.";
        }

        if (self::current($inquiry) === null) {
            return 'Assign the installer first.';
        }

        if (self::projects($inquiry)->every(fn (InquiryProject $project): bool => $project->supplies->isEmpty())) {
            return 'Add the materials needed first. Until then, this order does not go to Supply Operations.';
        }

        $unchecked = self::unchecked($inquiry);

        return $unchecked === null ? null : "Tick the installer’s check on {$unchecked->name} first.";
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

    /**
     * Gives the inquiry its installer, in place of the one it has. Until the
     * materials are released that one was only a pick, so it goes. After that
     * it needs a reason and stays on the inquiry as a past assignment. The new
     * one takes over the dates.
     */
    public function assign(Inquiry $inquiry, Installer $installer, User $by, ?string $reason = null): InstallerAssignment
    {
        return DB::transaction(function () use ($inquiry, $installer, $by, $reason): InstallerAssignment {
            $inquiry = $this->lock($inquiry);
            $installer = Installer::query()->lockForUpdate()->findOrFail($installer->id);
            $was = self::current($inquiry);
            $isReleased = self::isReleased($inquiry);
            $reason = $isReleased && $was !== null ? trim((string) $reason) : null;

            if (! $installer->is_active) {
                throw new ActionBlocked("{$installer->name} is inactive. Reactivate them first.");
            }

            if ($was?->installer_id === $installer->id) {
                throw new ActionBlocked("{$installer->name} is already on {$inquiry->reference}.");
            }

            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'Say why they are replaced.']);
            }

            $isReleased
                ? $was?->update(['removed_at' => now(), 'removal_reason' => $reason])
                : $was?->delete();

            $assignment = $inquiry->installerAssignments()->create([
                'installer_id' => $installer->id,
                'starts_on' => $was?->starts_on,
                'ends_on' => $was?->ends_on,
                'assigned_by' => $by->id,
            ]);

            $this->audit->record($by, $was === null ? 'installer.assigned' : 'installer.reassigned', $inquiry, [
                'installer' => [$was?->installer->name, $installer->name],
            ], $reason);
            $this->chats->join($inquiry->conversation, $by, 'Installation');

            return $assignment;
        });
    }

    /** Records that the installer checked a project's stone and furniture on the job order, or not yet. */
    public function check(Inquiry $inquiry, InquiryProject $project, bool $isChecked, User $by): void
    {
        DB::transaction(function () use ($inquiry, $project, $isChecked, $by): void {
            $inquiry = $this->lock($inquiry);
            $project = $this->installed($inquiry, $project);
            $current = self::current($inquiry) ?? throw new ActionBlocked('Assign the installer first.');

            if (($project->checked_assignment_id !== null) === $isChecked) {
                return;
            }

            $project->update(['checked_assignment_id' => $isChecked ? $current->id : null]);
            $this->audit->record($by, $isChecked ? 'installer.checked' : 'installer.unchecked', $inquiry, [
                'installer' => [null, $current->installer->name],
                'project' => [null, $project->name],
            ]);
        });
    }

    /** Adds a material the installer needs. After the list is out, Supply Operations releases it the same way. */
    public function addSupply(Inquiry $inquiry, InquiryProject $project, Product $product, string $quantity, User $by, ?string $reason = null): ProjectSupply
    {
        return DB::transaction(function () use ($inquiry, $project, $product, $quantity, $by, $reason): ProjectSupply {
            $inquiry = $this->lock($inquiry);
            $project = $this->installed($inquiry, $project);

            self::mustBeSupply($product);
            $reason = self::reasonOnceReleased($inquiry, $reason);

            $supply = $project->supplies()->create([
                'product_id' => $product->id,
                'quantity' => $quantity,
                'added_by' => $by->id,
                'created_at' => now(),
            ]);

            $this->audit->record($by, 'supply.added', $inquiry, [
                'supply' => [null, self::supply($supply->setRelation('product', $product))],
                'project' => [null, $project->name],
            ], $reason);

            // One added after the list is out is released the same way.
            if (self::isListed($inquiry)) {
                $this->notifier->suppliesAdded($inquiry, self::supply($supply), $project->name, $by);
            }

            return $supply;
        });
    }

    /** Changes a material on the list. Once released it needs a reason. */
    public function updateSupply(Inquiry $inquiry, ProjectSupply $supply, Product $product, string $quantity, User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($inquiry, $supply, $product, $quantity, $by, $reason): void {
            $inquiry = $this->lock($inquiry);
            $project = $this->installed($inquiry, $supply->project);
            self::mustBeSupply($product);
            $reason = self::reasonOnceReleased($inquiry, $reason);

            $was = self::supply($supply->refresh()->load('product'));
            $released = self::releasedOf($supply);

            if ($released !== null && $product->id !== $supply->product_id) {
                throw new ActionBlocked("{$supply->product->name} was already released, so it cannot become another material. Add the other one instead.");
            }

            if ((float) $quantity < (float) $released) {
                throw new ActionBlocked(StockItem::number((float) $released)." of {$supply->product->name} are already released. Supply Operations takes the extra back first.");
            }

            $supply->update(['product_id' => $product->id, 'quantity' => $quantity]);
            $now = self::supply($supply->refresh()->load('product'));

            if ($was !== $now) {
                $this->audit->record($by, 'supply.changed', $inquiry, [
                    'supply' => [$was, $now],
                    'project' => [null, $project->name],
                ], $reason);
            }
        });
    }

    /** Takes a material off the list. Once released it needs a reason. A list with Supply Operations keeps at least one. */
    public function removeSupply(Inquiry $inquiry, ProjectSupply $supply, User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($inquiry, $supply, $by, $reason): void {
            $inquiry = $this->lock($inquiry);
            $project = $this->installed($inquiry, $supply->project);

            $reason = self::reasonOnceReleased($inquiry, $reason);

            if (self::isListed($inquiry) && self::projects($inquiry)->sum(fn (InquiryProject $one): int => $one->supplies->count()) <= 1) {
                throw new ActionBlocked('The materials list is submitted, so it needs at least one material. Change this one, or add another first.');
            }

            if (self::releasedOf($supply) !== null) {
                throw new ActionBlocked("{$supply->product->name} was already released, so it stays on the list. Supply Operations takes back what is not needed.");
            }

            $supply->delete();
            $this->audit->record($by, 'supply.removed', $inquiry, [
                'supply' => [self::supply($supply), null],
                'project' => [null, $project->name],
            ], $reason);
        });
    }

    /** Sends the materials list to Supply Operations, once the installer checked every project. */
    public function submit(Inquiry $inquiry, User $by): void
    {
        DB::transaction(function () use ($inquiry, $by): void {
            $inquiry = Inquiry::query()->lockForUpdate()
                ->with([...self::LOAD, 'client', 'staff.user', 'conversation'])
                ->findOrFail($inquiry->id);
            $blocker = self::blocker($inquiry);

            if ($blocker !== null) {
                throw new ActionBlocked($blocker);
            }

            $this->audit->record($by, 'materials.submitted', $inquiry, [
                'installers' => [null, self::current($inquiry)?->installer->name],
                'supplies' => [null, (string) self::projects($inquiry)->sum(fn (InquiryProject $project): int => $project->supplies->count())],
            ], 'The installer checked the stone and furniture on the job order.');
            $this->chats->join($inquiry->conversation, $by, 'Installation');

            $this->inquiries->changeStatus($inquiry, InquiryStatus::PreparingMaterials, $by);
            $this->release->started($inquiry, $by, listed: true);
        });
    }

    private static function mustBeSupply(Product $product): void
    {
        if ($product->type !== ProductType::Supply || ! $product->is_active) {
            throw new ActionBlocked("{$product->name} is not a supply in the inventory.");
        }
    }

    /** The reason for changing the materials, which only counts, and is required, once they are released. */
    private static function reasonOnceReleased(Inquiry $inquiry, ?string $reason): ?string
    {
        if (! self::isReleased($inquiry)) {
            return null;
        }

        return blank($reason)
            ? throw ValidationException::withMessages(['reason' => 'Say why the released materials change.'])
            : trim($reason);
    }

    /** How much of it is out of the inventory now, or null when none ever left. Its stock record needs the row. */
    private static function releasedOf(ProjectSupply $supply): ?float
    {
        if (StockMovement::query()->where('project_supply_id', $supply->id)->doesntExist()) {
            return null;
        }

        return (float) collect(StockLevels::forSupplies([$supply->id]))->sum('released');
    }

    /** "12 × Floor adhesive, 25 kg bag". Needs product. */
    public static function supply(ProjectSupply $supply): string
    {
        return QuotationPresenter::input($supply->quantity).' × '.$supply->product->name;
    }

    /** Locks the inquiry while its installer or materials change. */
    private function lock(Inquiry $inquiry): Inquiry
    {
        $inquiry = Inquiry::query()->lockForUpdate()->with([...self::LOAD, 'conversation'])->findOrFail($inquiry->id);
        $locked = self::locked($inquiry);

        if ($locked !== null) {
            throw new ActionBlocked($locked);
        }

        return $inquiry;
    }

    private function installed(Inquiry $inquiry, InquiryProject $project): InquiryProject
    {
        return self::projects($inquiry)->firstWhere('id', $project->id)
            ?? throw new ActionBlocked("{$project->name} is not installed on site.");
    }
}
