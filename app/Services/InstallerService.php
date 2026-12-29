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
use App\Models\InstallerChangeRequest;
use App\Models\Product;
use App\Models\ProjectSupply;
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
        'statusHistory', 'projects.service', 'projects.supplies.product', 'projects.checkedAssignment.installer', 'installerAssignments.installer', 'installerAssignments.changeRequests',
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

    /** The Project Coordinator's open request for someone else in its installer's place, while they can be replaced. Reads installerAssignments.changeRequests and statusHistory. */
    public static function changeAsked(Inquiry $inquiry): ?InstallerChangeRequest
    {
        return self::locked($inquiry) === null ? self::current($inquiry)?->changeRequests->firstWhere('resolved_at', null) : null;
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
     * Supply Operations released any of its materials, even if they came back.
     * Until then the coordinator changes the installer and the materials
     * freely. Reads statusHistory.
     */
    public static function isReleased(Inquiry $inquiry): bool
    {
        return self::isListed($inquiry) && (self::isAllReleased($inquiry) || StockLevels::everReleased($inquiry));
    }

    /** It moved past material release. Reads statusHistory. */
    public static function isAllReleased(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => in_array($row->status, self::RELEASED, true));
    }

    /** The first project the installer still has to check, or null. Needs projects.service. */
    public static function unchecked(Inquiry $inquiry): ?InquiryProject
    {
        return self::projects($inquiry)->first(fn (InquiryProject $project): bool => $project->checked_assignment_id === null);
    }

    /** Something changed after its list was submitted, so the installer checks a project again. Needs projects.service, reads statusHistory. */
    public static function needsCheck(Inquiry $inquiry): bool
    {
        return self::isListed($inquiry) && self::locked($inquiry) === null && self::unchecked($inquiry) !== null;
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

        $unpaid = PaymentService::initialLeft($inquiry);

        if ($unpaid !== null) {
            return $unpaid;
        }

        if (self::current($inquiry) === null) {
            return 'Assign the installer first.';
        }

        if (self::projects($inquiry)->every(fn (InquiryProject $project): bool => $project->neededSupplies()->isEmpty())) {
            return 'Add the materials needed first. Until then, this order does not go to Supply Operations.';
        }

        $unchecked = self::unchecked($inquiry);

        return $unchecked === null ? null : "Tick the installer’s check on {$unchecked->name} first.";
    }

    public function add(User $by, string $name, ?string $phone): Installer
    {
        return DB::transaction(function () use ($by, $name, $phone): Installer {
            $installer = Installer::create(['name' => $name, 'phone' => $phone]);
            $this->audit->record($by, 'installer.added', $installer, ['name' => [null, $name], 'phone' => [null, $phone]]);

            return $installer;
        });
    }

    /** Changes their details. One who stops working with Regray cannot still be booked. */
    public function update(Installer $installer, User $by, string $name, ?string $phone, bool $isActive): void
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
     * one takes over the dates, also when they are booked elsewhere then: the
     * Project Coordinator hears about it and moves the dates.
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
            // The Project Coordinator's request to reassign them is done.
            $was?->changeRequests()->whereNull('resolved_at')->update(['resolved_at' => now()]);

            // Deleting an assignment clears its checks. One that is kept leaves them, but the new installer checks what is still to go out.
            if ($isReleased && ! self::isAllReleased($inquiry)) {
                $inquiry->projects()->update(['checked_assignment_id' => null]);
            }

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

            if ($was !== null) {
                $inquiry->load(ScheduleService::LOAD);
                $this->notifier->installerReplaced($inquiry, $was->installer->name, $installer->name, ScheduleService::clash($inquiry), $by);
            }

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
            // The last check may be all a released order waited for.
            $this->release->recheck($inquiry);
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
            $this->listChanged($inquiry, $project, self::supply($supply).' added', $by);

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

            $was = $this->onList($supply);

            // What went out stays on its own line, for Supply Operations to take back.
            if ($product->id !== $supply->product_id && self::hasLeft($supply)) {
                $supply->update(['quantity' => 0, 'came_back' => 0]);
                $supply = $project->supplies()->create(['product_id' => $product->id, 'quantity' => $quantity, 'added_by' => $by->id, 'created_at' => now()]);
            } else {
                // What came back counts only as far as the new quantity is not still out.
                $out = array_sum(array_column(StockLevels::forSupplies([$supply->id]), 'released'));
                $supply->update(['product_id' => $product->id, 'quantity' => $quantity, 'came_back' => min((float) $supply->came_back, max(0, (float) $quantity - $out))]);
            }

            $now = self::supply($supply->refresh()->load('product'));

            if ($was !== $now) {
                $this->audit->record($by, 'supply.changed', $inquiry, [
                    'supply' => [$was, $now],
                    'project' => [null, $project->name],
                ], $reason);
                $this->listChanged($inquiry, $project, "{$was} is now {$now}", $by);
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
            $was = $this->onList($supply);

            if (self::isListed($inquiry) && self::projects($inquiry)->sum(fn (InquiryProject $one): int => $one->neededSupplies()->count()) <= 1) {
                throw new ActionBlocked('The materials list is submitted, so it needs at least one material. Change this one, or add another first.');
            }

            // Its stock record needs the line, so one that went out stays with nothing needed.
            self::hasLeft($supply) ? $supply->update(['quantity' => 0, 'came_back' => 0]) : $supply->delete();
            $this->audit->record($by, 'supply.removed', $inquiry, [
                'supply' => [$was, null],
                'project' => [null, $project->name],
            ], $reason);
            $this->listChanged($inquiry, $project, "{$was} removed", $by);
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
                'supplies' => [null, (string) self::projects($inquiry)->sum(fn (InquiryProject $project): int => $project->neededSupplies()->count())],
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

    /** Any of it ever left the inventory. */
    private static function hasLeft(ProjectSupply $supply): bool
    {
        return StockMovement::query()->where('project_supply_id', $supply->id)->exists();
    }

    /** The material as it is on the list now, in words. */
    private function onList(ProjectSupply $supply): string
    {
        $supply->refresh()->load('product');

        if (! $supply->isNeeded()) {
            throw new ActionBlocked("{$supply->product->name} was already removed.");
        }

        return self::supply($supply);
    }

    /** Tells Supply Operations what changed on a list they have, and moves the order on when nothing is left to release. */
    private function listChanged(Inquiry $inquiry, InquiryProject $project, string $change, User $by): void
    {
        if (self::isListed($inquiry)) {
            $this->notifier->suppliesChanged($inquiry, "{$project->name}: {$change}.", $by);
            $this->release->recheck($inquiry);
        }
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
