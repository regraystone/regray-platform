<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\RefundType;
use App\Enums\StockMovementType;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Preorder;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Models\Refund;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\User;
use App\Policies\InquiryPolicy;
use App\Support\StockLevels;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supply Operations hands the order's materials to its projects: the stone
 * on the job order and the supplies on the installers' list, with finished
 * furniture and preorder stone waiting until they arrive. A partial release
 * is allowed. When nothing is outstanding the order moves to Not started.
 */
class MaterialReleaseService
{
    public const array LOAD = [
        ...JobOrderService::LOAD,
        'statusHistory', 'client',
        'projects.items.product.stone', 'projects.items.product.brand', 'projects.items.finish', 'projects.items.preorders',
        'projects.supplies.product',
    ];

    /** Where nothing can be released. */
    private const array STOPPED = [InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::OnHold];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InquiryService $inquiries,
        private readonly WorkNotifier $notifier,
        private readonly StockService $stock,
    ) {}

    /** It was at Preparing materials at some point. Reads statusHistory. */
    public static function reached(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => $row->status === InquiryStatus::PreparingMaterials);
    }

    /**
     * What each line of the order needs: its kind (slab, quantity or
     * furniture), how much, and how much is held and released. Needs LOAD.
     *
     * @return Collection<int, array{item: InquiryItem, line: QuotationItem, project: InquiryProject, kind: string, need: float, reserved: float, released: float, waiting: Collection<int, Preorder>}>
     */
    public static function lines(Inquiry $inquiry): Collection
    {
        $lines = JobOrderService::lines($inquiry)->whereNotNull('inquiry_item_id')->keyBy('inquiry_item_id');
        $items = $inquiry->projects->flatMap(fn (InquiryProject $project) => $project->items->map(fn (InquiryItem $item): InquiryItem => $item->setRelation('project', $project)));
        $held = collect(StockLevels::forInquiryItems($items->pluck('id')->all()))->groupBy('inquiry_item_id');

        return Collection::make($items->filter(fn (InquiryItem $item): bool => $lines->has($item->id))->map(function (InquiryItem $item) use ($lines, $held): array {
            $line = $lines[$item->id];
            $kind = match (true) {
                $item->product->type === ProductType::Furniture => 'furniture',
                StockItem::isSlabProduct($item->product) => 'slab',
                default => 'quantity',
            };
            $mine = $held->get($item->id, collect());

            return [
                'item' => $item,
                'line' => $line,
                'project' => $item->project,
                'kind' => $kind,
                'need' => $kind === 'furniture' ? (float) $line->quantity : StockService::need($item, $line),
                'reserved' => (float) $mine->sum('reserved'),
                'released' => (float) $mine->sum('released'),
                'waiting' => Collection::make($item->preorders->whereNull('arrived_at')->values()->all()),
            ];
        })->values()->all());
    }

    /**
     * What is released to each supply on the installers' list. Needs LOAD.
     *
     * @return array<int, float>
     */
    public static function suppliesReleased(Inquiry $inquiry): array
    {
        $ids = $inquiry->projects->flatMap->supplies->pluck('id')->all();

        return collect(StockLevels::forSupplies($ids))->groupBy('project_supply_id')->map(fn ($rows): float => (float) $rows->sum('released'))->all();
    }

    /**
     * What still has to be released or arrive, in words. Empty when nothing is outstanding. Needs LOAD.
     *
     * @return list<string>
     */
    public static function outstanding(Inquiry $inquiry): array
    {
        $left = [];

        foreach (self::lines($inquiry) as $row) {
            $name = $row['item']->product->name;

            if ($row['kind'] === 'furniture') {
                if ($row['waiting']->isNotEmpty()) {
                    $left[] = "{$name} has not arrived";
                }
            } elseif ($row['need'] - $row['released'] > 0.001) {
                $left[] = $row['waiting']->isNotEmpty() ? "{$name} has not arrived" : "{$name} is not released";
            }
        }

        $released = self::suppliesReleased($inquiry);

        foreach ($inquiry->projects->flatMap->supplies as $supply) {
            if ((float) $supply->quantity - ($released[$supply->id] ?? 0) > 0.001) {
                $left[] = "{$supply->product->name} is not released";
            }
        }

        return $left;
    }

    /** Whether a preorder of the order has not arrived. Needs LOAD. */
    public static function isSourcing(Inquiry $inquiry): bool
    {
        return self::lines($inquiry)->contains(fn (array $row): bool => $row['waiting']->isNotEmpty());
    }

    /** Why nothing can be released now, or null when it can. Needs LOAD. */
    public static function blocker(Inquiry $inquiry): ?string
    {
        if (! self::reached($inquiry)) {
            return "{$inquiry->reference} has not reached material release yet.";
        }

        if (in_array($inquiry->status, self::STOPPED, true)) {
            return "{$inquiry->reference} is at {$inquiry->status->label()}, so nothing can be released now.";
        }

        if (JobOrderService::needsUpdate($inquiry)) {
            return "{$inquiry->jobOrder?->number} is being updated for {$inquiry->acceptedQuotation()?->name()}. Release once Operations updates it.";
        }

        $deciding = JobOrderService::decidingRevision($inquiry);

        if ($deciding !== null) {
            return "Revision {$deciding->name()} is being decided. Release once the client approves it.";
        }

        return InstallerService::needsCheck($inquiry)
            ? 'The installer has to check '.InstallerService::unchecked($inquiry)?->name.' again before anything is released.'
            : null;
    }

    /**
     * The order reached material release: from the installers' list, or from
     * a job order with nothing to install. It shows Sourcing while a preorder
     * has not arrived.
     */
    public function started(Inquiry $inquiry, User $by, bool $listed): void
    {
        $inquiry->load(self::LOAD);
        $this->notifier->materialsReady($inquiry, $by, $listed);

        // It moves on only once Supply Operations releases something, or confirms nothing needs it.
        if (self::isSourcing($inquiry)) {
            $this->inquiries->changeStatus($inquiry, InquiryStatus::Sourcing, null, 'Waiting for '.$this->waitingNames($inquiry).' to arrive.');
        }
    }

    /** For an order with nothing in the inventory to release, such as lines Sales typed in. */
    public function confirmNothingLeft(Inquiry $inquiry, User $by): void
    {
        DB::transaction(function () use ($inquiry, $by): void {
            $inquiry = $this->lockOrder($inquiry);
            $left = self::outstanding($inquiry);

            if ($inquiry->status !== InquiryStatus::PreparingMaterials || $left !== []) {
                throw new ActionBlocked($left === [] ? "{$inquiry->reference} is at {$inquiry->status->label()}." : implode('. ', $left).'.');
            }

            $this->audit->record($by, 'materials.confirmed', $inquiry, [], 'Nothing on the order is kept in the inventory.');
            $this->finishIfDone($inquiry);
        });
    }

    /**
     * Releases slabs to the project. Supply Operations can pick other slabs
     * than the ones the system held, and the ones not picked are let go.
     *
     * @param  list<int>  $slabs
     */
    public function releaseSlabs(Inquiry $inquiry, InquiryItem $item, array $slabs, User $by): void
    {
        DB::transaction(function () use ($inquiry, $item, $slabs, $by): void {
            [$inquiry, $row] = $this->lockLine($inquiry, $item);

            if ($row['kind'] !== 'slab') {
                throw new ActionBlocked("{$row['item']->product->name} is not kept per slab.");
            }

            $left = (int) round($row['need'] - $row['released']);

            if ($slabs === [] || count($slabs) > $left) {
                throw new ActionBlocked($left === 0 ? "Every slab of {$row['item']->product->name} is already released." : "Pick up to {$left} ".str('slab')->plural($left).'.');
            }

            $stock = StockItem::query()->with(['product', 'location'])->whereKey($slabs)->lockForUpdate()->get()->keyBy('id');
            $held = collect(StockLevels::forInquiryItems(StockLevels::holdersOf($stock->keys()->all())));
            $mine = $held->where('inquiry_item_id', $row['item']->id)->keyBy('stock_item_id');

            foreach ($slabs as $id) {
                $slab = $stock->get($id);

                if ($slab === null || $slab->product_id !== $row['item']->product_id || ! $slab->isSlab()) {
                    throw new ActionBlocked('Pick slabs of '.$row['item']->product->name.'.');
                }

                $other = $held->where('stock_item_id', $slab->id)->where('inquiry_item_id', '!=', $row['item']->id)->where('reserved', '>', 0)->first();

                if ($other !== null) {
                    throw new ActionBlocked("{$slab->code} is held for another order.");
                }

                if (($mine->get($slab->id)['reserved'] ?? 0) < 1) {
                    // Throws when the slab is not available, so one slab never goes to two projects.
                    $this->stock->record($slab, StockMovementType::Reserved, 1, $by, "Picked for {$inquiry->reference}.", $row['item']);
                }

                $this->stock->record($slab, StockMovementType::Released, 1, $by, "Released to {$row['project']->name}.", $row['item']);
            }

            $this->letGoExtra($row['item'], $row['need'], $by);
            $this->audit->record($by, 'materials.released', $inquiry, [
                'stone' => [null, $row['item']->product->name],
                'slabs' => [null, $stock->only($slabs)->pluck('code')->implode(', ')],
                'project' => [null, $row['project']->name],
            ]);
            $this->finishIfDone($inquiry->refresh()->load(self::LOAD));
        });
    }

    /** Releases other stone, counted by quantity, from one stock row. */
    public function releaseQuantity(Inquiry $inquiry, InquiryItem $item, StockItem $from, float $quantity, User $by): void
    {
        DB::transaction(function () use ($inquiry, $item, $from, $quantity, $by): void {
            [$inquiry, $row] = $this->lockLine($inquiry, $item);
            $from = StockItem::query()->with('product')->lockForUpdate()->findOrFail($from->id);

            if ($row['kind'] !== 'quantity' || $from->product_id !== $row['item']->product_id || $from->unit === null) {
                throw new ActionBlocked('Release '.$row['item']->product->name.' from its own stock.');
            }

            $left = round($row['need'] - $row['released'], 2);

            if ($quantity <= 0 || $quantity - $left > 0.001) {
                throw ValidationException::withMessages(['quantity' => 'Release up to '.StockItem::number(max(0, $left)).' '.$from->unit->value.'.']);
            }

            $mine = collect(StockLevels::forInquiryItems([$row['item']->id]))->firstWhere('stock_item_id', $from->id)['reserved'] ?? 0;

            if ($mine < $quantity) {
                $this->stock->record($from, StockMovementType::Reserved, $quantity - $mine, $by, "Picked for {$inquiry->reference}.", $row['item']);
            }

            $this->stock->record($from, StockMovementType::Released, $quantity, $by, "Released to {$row['project']->name}.", $row['item']);
            $this->letGoExtra($row['item'], $row['need'], $by);
            $this->audit->record($by, 'materials.released', $inquiry, [
                'stone' => [null, $row['item']->product->name],
                'quantity' => [null, $this->stock->amount($from, $quantity)],
                'project' => [null, $row['project']->name],
            ]);
            $this->finishIfDone($inquiry->refresh()->load(self::LOAD));
        });
    }

    /** Releases what is left of a supply on the installers' list. Supplies are never held first. */
    public function releaseSupply(Inquiry $inquiry, ProjectSupply $supply, User $by): void
    {
        DB::transaction(function () use ($inquiry, $supply, $by): void {
            $inquiry = $this->lockOrder($inquiry);
            $supply = $this->supplyOf($inquiry, $supply);
            $left = round((float) $supply->quantity - (self::suppliesReleased($inquiry)[$supply->id] ?? 0), 2);

            if ($left <= 0) {
                throw new ActionBlocked("{$supply->product->name} is already released.");
            }

            $rows = StockLevels::items()->with('product')->where('stock_items.product_id', $supply->product_id)
                ->whereRaw('coalesce(levels.available, 0) > 0')->orderByDesc('available')->lock('for update of stock_items')->get();
            $available = (float) $rows->sum(fn (StockItem $row): float => (float) $row->getAttribute('available'));

            if ($available + 0.001 < $left) {
                throw new ActionBlocked("Only {$this->number($available)} of {$supply->product->name} is in stock and {$this->number($left)} are needed. Add the rest to the inventory first.");
            }

            $toGo = $left;

            foreach ($rows as $row) {
                $take = min((float) $row->getAttribute('available'), $toGo);

                if ($take > 0) {
                    $this->stock->record($row, StockMovementType::Released, $take, $by, "Released to {$supply->project->name}.", supply: $supply);
                    $toGo -= $take;
                }
            }

            $this->audit->record($by, 'materials.released', $inquiry, [
                'supply' => [null, "{$this->number($left)} × {$supply->product->name}"],
                'project' => [null, $supply->project->name],
            ]);
            $this->finishIfDone($inquiry->refresh()->load(self::LOAD));
        });
    }

    /** Tools and unused supplies come back to the inventory. */
    public function takeBack(Inquiry $inquiry, ProjectSupply $supply, float $quantity, User $by): void
    {
        DB::transaction(function () use ($inquiry, $supply, $quantity, $by): void {
            $inquiry = $this->lockOrder($inquiry, stoppedToo: true);
            $supply = $this->supplyOf($inquiry, $supply);
            $out = self::suppliesReleased($inquiry)[$supply->id] ?? 0;

            if ($quantity <= 0 || $quantity - $out > 0.001) {
                throw ValidationException::withMessages(['quantity' => "Up to {$this->number($out)} can come back."]);
            }

            $this->returnSupply($supply, $quantity, $by, "Back from {$supply->project->name}.");
            $this->audit->record($by, 'supply.returned', $inquiry, [
                'supply' => [null, "{$this->number($quantity)} × {$supply->product->name}"],
                'project' => [null, $supply->project->name],
            ]);
        });
    }

    /**
     * Released stone that broke in production or delivery. A replacement is
     * held from the inventory; with none, the rest becomes a preorder.
     */
    public function damaged(Inquiry $inquiry, InquiryItem $item, StockItem $stock, float $quantity, string $reason, User $by, ?string $expected): void
    {
        DB::transaction(function () use ($inquiry, $item, $stock, $quantity, $reason, $by, $expected): void {
            [$inquiry, $row] = $this->lockLine($inquiry, $item, stoppedToo: false);
            $stock = StockItem::query()->with('product')->lockForUpdate()->findOrFail($stock->id);
            $out = collect(StockLevels::forInquiryItems([$row['item']->id]))->firstWhere('stock_item_id', $stock->id)['released'] ?? 0;
            $quantity = $stock->isSlab() ? 1.0 : $quantity;

            if ($quantity <= 0 || $quantity - $out > 0.001) {
                throw new ActionBlocked("{$this->stock->label($stock)} was not released to this order.");
            }

            $this->stock->record($stock, StockMovementType::Damaged, $quantity, $by, $reason, $row['item']);
            $missing = $this->stock->hold($row['item'], $quantity, $by, "Replaces {$this->stock->label($stock)}, which was damaged.");

            if ($missing > 0) {
                if ($expected === null) {
                    throw ValidationException::withMessages(['expected_at' => 'There is no replacement in stock. Enter when one arrives, so it becomes a preorder.']);
                }

                $row['item']->preorders()->create(['quantity' => $missing, 'ordered_at' => now(), 'expected_at' => $expected]);
            }

            $this->audit->record($by, 'stock.damaged', $inquiry, [
                'stock' => [null, $this->stock->label($stock)],
                'quantity' => [null, $this->stock->amount($stock, $quantity)],
                'replacement' => [null, $missing > 0 ? 'Preorder, arrives '.CarbonImmutable::parse((string) $expected)->format('M j, Y') : 'From the inventory'],
            ], $reason);

            // Before its schedule, it waits at Sourcing. After, the Project Coordinator marks it Delayed if a date will be missed.
            if ($missing > 0 && $inquiry->status === InquiryStatus::PreparingMaterials) {
                $this->inquiries->changeStatus($inquiry, InquiryStatus::Sourcing, null, "Waiting for a new {$row['item']->product->name} to arrive.");
            } elseif ($missing > 0 && InquiryPolicy::reachedSchedule($inquiry->loadMissing('statusHistory'))) {
                $this->notifier->replacementOrdered($inquiry, $row['item']->product->name, CarbonImmutable::parse((string) $expected)->format('M j, Y'));
            }
        });
    }

    /** Finished furniture ordered from its brand. */
    public function ordered(Preorder $preorder, User $by): void
    {
        DB::transaction(function () use ($preorder, $by): void {
            [$preorder, $inquiry] = $this->lockPreorder($preorder);

            if ($preorder->ordered_at !== null) {
                throw new ActionBlocked("{$preorder->inquiryItem->product->name} is already ordered.");
            }

            $preorder->update(['ordered_at' => now()]);
            $this->audit->record($by, 'preorder.ordered', $inquiry, ['item' => [null, $this->preorderName($preorder)]]);
        });
    }

    /** A new arrival date, with why. Sales and the client hear it. */
    public function changeDate(Preorder $preorder, User $by, string $date, string $reason): void
    {
        DB::transaction(function () use ($preorder, $by, $date, $reason): void {
            [$preorder, $inquiry] = $this->lockPreorder($preorder);
            $new = CarbonImmutable::parse($date);

            if ($preorder->expected_at?->toDateString() === $new->toDateString()) {
                throw ValidationException::withMessages(['expected_at' => 'Pick a date other than the one it has.']);
            }

            $this->audit->record($by, 'preorder.date_changed', $inquiry, [
                'item' => [null, $this->preorderName($preorder)],
                'expected_at' => [$preorder->expected_at?->format('M j, Y'), $new->format('M j, Y')],
            ], $reason);
            $preorder->update(['expected_at' => $new->toDateString()]);
            $this->notifier->preorderDateChanged($preorder, $inquiry, $preorder->inquiryItem->product->name, $new->format('F j, Y'), $reason, $by);
        });
    }

    /**
     * The preorder arrived. A stone goes into the inventory, held for its
     * order. Finished furniture, once checked, goes straight to its project.
     *
     * @param  array{width?: string|null, length?: string|null, thickness?: string|null, location?: string|null}  $data
     */
    public function arrived(Preorder $preorder, User $by, array $data): void
    {
        DB::transaction(function () use ($preorder, $by, $data): void {
            [$preorder, $inquiry] = $this->lockPreorder($preorder);
            $item = $preorder->inquiryItem;
            $product = $item->product;

            if ($product->type === ProductType::Furniture && $preorder->ordered_at === null) {
                throw new ActionBlocked("Mark {$product->name} as ordered first.");
            }

            if (StockItem::isSlabProduct($product)) {
                foreach (['width', 'length', 'thickness'] as $field) {
                    if (blank($data[$field] ?? null)) {
                        throw ValidationException::withMessages([$field => 'Enter the size of the slabs that arrived.']);
                    }
                }

                $this->stock->addSlabs($product, $by, [
                    'finish_id' => $item->finish_id,
                    'width' => (string) $data['width'],
                    'length' => (string) $data['length'],
                    'thickness' => (string) $data['thickness'],
                    'count' => max(1, (int) round((float) $preorder->quantity)),
                    'location' => $data['location'] ?? null,
                ], $item);
            } elseif ($product->type === ProductType::Stone) {
                $line = $inquiry->acceptedQuotation()?->items->firstWhere('inquiry_item_id', $item->id);
                $this->stock->addQuantity($product, $by, [
                    'finish_id' => $item->finish_id,
                    'unit' => $line?->unit,
                    'quantity' => (string) $preorder->quantity,
                    'location' => $data['location'] ?? null,
                ], $item);
            }

            $preorder->update(['arrived_at' => now()]);
            $this->audit->record($by, 'preorder.arrived', $inquiry, ['item' => [null, $this->preorderName($preorder)]]);
            $this->notifier->preorderArrived($inquiry, $product->name, $by);
            $this->afterArrival($inquiry->refresh()->load(self::LOAD), $by);
        });
    }

    /** Finished furniture that arrived damaged, or was damaged later, is ordered again from its brand. */
    public function reorder(Preorder $preorder, User $by, string $reason): void
    {
        DB::transaction(function () use ($preorder, $by, $reason): void {
            [$preorder, $inquiry] = $this->lockPreorder($preorder, arrivedToo: true);

            if ($preorder->inquiryItem->product->type !== ProductType::Furniture || $preorder->arrived_at === null) {
                throw new ActionBlocked('Only finished furniture that arrived is ordered again. Damaged stone is marked on its order.');
            }

            $preorder->update(['arrived_at' => null, 'ordered_at' => null]);
            $this->audit->record($by, 'preorder.reordered', $inquiry, ['item' => [null, $this->preorderName($preorder)]], $reason);

            if ($inquiry->status === InquiryStatus::PreparingMaterials) {
                $this->inquiries->changeStatus($inquiry, InquiryStatus::Sourcing, null, "Waiting for {$preorder->inquiryItem->product->name} to arrive again.");
            }
        });
    }

    /**
     * Supply Operations decides what comes back from a cancelled order whose
     * refund is paid. What was cut or used stays with it. The order then
     * moves to Cancelled.
     *
     * @param  array<int, array{inquiry_item_id: int, stock_item_id: int, back: float, damaged: float, location?: string|null}>  $stone
     * @param  array<int, float>  $supplies  What comes back of each supply, by its id.
     */
    public function confirmReturns(Inquiry $inquiry, User $by, array $stone, array $supplies, ?string $note): void
    {
        DB::transaction(function () use ($inquiry, $by, $stone, $supplies, $note): void {
            $inquiry = Inquiry::query()->lockForUpdate()->with([...self::LOAD, 'staff.user', 'conversation'])->findOrFail($inquiry->id);
            $refund = self::refundOf($inquiry);

            if ($inquiry->status !== InquiryStatus::ForRefund || $refund === null || ! $refund->isPaid()) {
                throw new ActionBlocked("{$inquiry->reference} has no paid refund waiting for its returns.");
            }

            $items = $inquiry->projects->flatMap->items->keyBy('id');
            $out = collect(StockLevels::forInquiryItems($items->keys()->all()));
            $back = [];
            $damaged = [];

            foreach ($stone as $choice) {
                $released = $out->where('inquiry_item_id', $choice['inquiry_item_id'])->where('stock_item_id', $choice['stock_item_id'])->first()['released'] ?? 0;

                if ($choice['back'] < 0 || $choice['damaged'] < 0 || $choice['back'] + $choice['damaged'] - $released > 0.001) {
                    throw new ActionBlocked('Only what was released to this order can come back.');
                }

                $item = $items[$choice['inquiry_item_id']];
                $stock = StockItem::query()->with('product')->lockForUpdate()->findOrFail($choice['stock_item_id']);

                if ($choice['back'] > 0) {
                    $this->stock->record($stock, StockMovementType::Returned, $choice['back'], $by, "Back from {$inquiry->reference}, which was cancelled.", $item);
                    $to = $this->stock->location($choice['location'] ?? null);

                    if ($to !== null) {
                        $stock->update(['stock_location_id' => $to->id]);
                    }

                    $back[] = $this->stock->label($stock).($stock->isSlab() ? '' : ', '.$this->stock->amount($stock, $choice['back']));
                }

                if ($choice['damaged'] > 0) {
                    $this->stock->record($stock, StockMovementType::Damaged, $choice['damaged'], $by, "Damaged when it came back from {$inquiry->reference}.", $item);
                    $damaged[] = $this->stock->label($stock);
                }
            }

            $released = self::suppliesReleased($inquiry);

            foreach ($inquiry->projects->flatMap->supplies as $supply) {
                $quantity = $supplies[$supply->id] ?? 0;

                if ($quantity < 0 || $quantity - ($released[$supply->id] ?? 0) > 0.001) {
                    throw new ActionBlocked("Up to {$this->number($released[$supply->id] ?? 0)} of {$supply->product->name} can come back.");
                }

                if ($quantity > 0) {
                    $this->returnSupply($supply, $quantity, $by, "Back from {$inquiry->reference}, which was cancelled.");
                    $back[] = "{$this->number($quantity)} × {$supply->product->name}";
                }
            }

            $this->audit->record($by, 'stock.returns_checked', $inquiry, [
                'back' => [null, $back === [] ? 'Nothing' : implode('; ', $back)],
                'damaged' => [null, $damaged === [] ? 'None' : implode('; ', $damaged)],
            ], $note);
            $this->inquiries->changeStatus($inquiry, InquiryStatus::Cancelled, $by, $refund->reason);
            $this->notifier->inquiryCancelled($inquiry, $by);
        });
    }

    /** The cancellation refund of an order. */
    public static function refundOf(Inquiry $inquiry): ?Refund
    {
        return Refund::query()->with('payments')
            ->where('type', RefundType::Cancellation)
            ->whereHas('quotation', fn ($quotation) => $quotation->where('inquiry_id', $inquiry->id))
            ->latest('id')
            ->first();
    }

    /** Whether Supply Operations has to check the returns of this order now. */
    public static function returnsWaiting(Inquiry $inquiry): bool
    {
        return $inquiry->status === InquiryStatus::ForRefund
            && (self::refundOf($inquiry)?->isPaid() ?? false)
            && StockLevels::hasReleased($inquiry);
    }

    /** "Crema Marfil, 4 slabs" or "Walk-in wardrobe, Faer Ambienti". */
    public function preorderName(Preorder $preorder): string
    {
        $product = $preorder->inquiryItem->product;

        return $product->type === ProductType::Furniture
            ? $product->name.($product->brand === null ? '' : ", {$product->brand->name}")
            : $product->name.', '.StockItem::number((float) $preorder->quantity).(StockItem::isSlabProduct($product) ? ' '.str('slab')->plural((int) ceil((float) $preorder->quantity)) : '');
    }

    /** Once every material is released and everything arrived, the order moves to Not started. */
    private function finishIfDone(Inquiry $inquiry): void
    {
        if ($inquiry->status !== InquiryStatus::PreparingMaterials || self::outstanding($inquiry) !== [] || InstallerService::needsCheck($inquiry)) {
            return;
        }

        $this->inquiries->changeStatus($inquiry, InquiryStatus::NotStarted, null, 'Every material is released.');
        $this->notifier->materialsReleased($inquiry);
    }

    /** The materials list or the installer's checks changed, which may leave nothing to release. */
    public function recheck(Inquiry $inquiry): void
    {
        $inquiry = $inquiry->refresh()->load(self::LOAD);

        if (self::blocker($inquiry) === null) {
            $this->finishIfDone($inquiry);
        }
    }

    private function afterArrival(Inquiry $inquiry, User $by): void
    {
        if ($inquiry->status === InquiryStatus::Sourcing && ! self::isSourcing($inquiry)) {
            $this->inquiries->changeStatus($inquiry, InquiryStatus::PreparingMaterials, null, 'Every preorder arrived.');
        }

        $this->finishIfDone($inquiry);
    }

    /** Lets go of slabs held beyond what the line still needs, after others were picked. */
    private function letGoExtra(InquiryItem $item, float $need, User $by): void
    {
        $mine = collect(StockLevels::forInquiryItems([$item->id]));
        $extra = (float) $mine->sum('reserved') + (float) $mine->sum('released') - $need;

        if ($extra > 0.001) {
            $this->stock->letGo($item, $extra, $by, 'Other stock was picked.');
        }
    }

    private function returnSupply(ProjectSupply $supply, float $quantity, User $by, string $reason): void
    {
        $rows = collect(StockLevels::forSupplies([$supply->id]))->sortByDesc('released');

        foreach ($rows as $row) {
            $take = min($row['released'], $quantity);

            if ($take > 0) {
                $this->stock->record(StockItem::query()->with('product')->findOrFail($row['stock_item_id']), StockMovementType::Returned, $take, $by, $reason, supply: $supply);
                $quantity -= $take;
            }
        }
    }

    /** @return array{Inquiry, array{item: InquiryItem, line: QuotationItem, project: InquiryProject, kind: string, need: float, reserved: float, released: float, waiting: Collection<int, Preorder>}} */
    private function lockLine(Inquiry $inquiry, InquiryItem $item, bool $stoppedToo = false): array
    {
        $inquiry = $this->lockOrder($inquiry, $stoppedToo);
        $row = self::lines($inquiry)->first(fn (array $row): bool => $row['item']->id === $item->id);

        if ($row === null) {
            throw new ActionBlocked('That stone is not on this order.');
        }

        return [$inquiry, $row];
    }

    private function lockOrder(Inquiry $inquiry, bool $stoppedToo = false): Inquiry
    {
        $inquiry = Inquiry::query()->lockForUpdate()->with(self::LOAD)->findOrFail($inquiry->id);
        $blocker = self::blocker($inquiry);

        if ($blocker !== null && ! ($stoppedToo && self::reached($inquiry))) {
            throw new ActionBlocked($blocker);
        }

        return $inquiry;
    }

    private function supplyOf(Inquiry $inquiry, ProjectSupply $supply): ProjectSupply
    {
        $mine = $inquiry->projects->flatMap->supplies->firstWhere('id', $supply->id);

        if ($mine === null) {
            throw new ActionBlocked('That supply is not on this order.');
        }

        return $mine->setRelation('project', $inquiry->projects->firstWhere('id', $mine->inquiry_project_id));
    }

    /** @return array{Preorder, Inquiry} */
    private function lockPreorder(Preorder $preorder, bool $arrivedToo = false): array
    {
        $preorder = Preorder::query()->with(['inquiryItem.product.stone', 'inquiryItem.product.brand', 'inquiryItem.project'])->lockForUpdate()->findOrFail($preorder->id);
        $inquiry = Inquiry::query()->lockForUpdate()->with([...self::LOAD, 'staff.user'])->findOrFail($preorder->inquiryItem->project->inquiry_id);

        if (in_array($inquiry->status, [InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::Completed], true)) {
            throw new ActionBlocked("{$inquiry->reference} is at {$inquiry->status->label()}, so its preorders cannot change now.");
        }

        if (! $arrivedToo && $preorder->arrived_at !== null) {
            throw new ActionBlocked("{$preorder->inquiryItem->product->name} already arrived.");
        }

        return [$preorder, $inquiry];
    }

    private function waitingNames(Inquiry $inquiry): string
    {
        return self::lines($inquiry)->filter(fn (array $row): bool => $row['waiting']->isNotEmpty())
            ->map(fn (array $row): string => $row['item']->product->name)->unique()->join(', ', ' and ');
    }

    private function number(float $value): string
    {
        return StockItem::number($value);
    }

    /** @return list<string> */
    public static function locations(): array
    {
        return array_values(StockLocation::query()->orderBy('name')->pluck('name')->map(fn ($name): string => (string) $name)->all());
    }
}
