<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Enums\StockMovementType;
use App\Exceptions\ActionBlocked;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\Preorder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProjectSupply;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\StockLevels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The inventory: stock coming in, counted, moved, damaged, and held for paid
 * inquiries. Every change is a movement with a reason, and stock never goes
 * below zero. Holding and checking stock only applies to a stone once it has
 * been counted into the inventory, so stones not counted yet are not stopped.
 */
class StockService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly PrivateFiles $files,
    ) {}

    /**
     * Adds slabs of a natural stone, each with its own code.
     *
     * @param  array{variant?: ProductVariant|null, finish_id?: int|null, width: string, length: string, thickness: string, count: int, location?: string|null, reason?: string|null, photo?: UploadedFile|null}  $data
     * @param  InquiryItem|null  $for  A preorder that arrived: the slabs are held for it.
     * @return Collection<int, StockItem>
     */
    public function addSlabs(Product $product, User $by, array $data, ?InquiryItem $for = null): Collection
    {
        return DB::transaction(function () use ($product, $by, $data, $for): Collection {
            $product->loadMissing('stone');

            if (! StockItem::isSlabProduct($product)) {
                throw new ActionBlocked("{$product->name} is not kept per slab.");
            }

            $location = $this->location($data['location'] ?? null);
            $photo = isset($data['photo']) ? $this->files->store($data['photo'], 'stock', $by) : null;
            $reason = self::reason($data['reason'] ?? null, $for);
            $slabs = new Collection;

            for ($i = 0; $i < $data['count']; $i++) {
                $slab = StockItem::query()->create([
                    'product_id' => $product->id,
                    'product_variant_id' => ($data['variant'] ?? null)?->id,
                    'finish_id' => $data['finish_id'] ?? null,
                    'width' => $data['width'],
                    'length' => $data['length'],
                    'thickness' => $data['thickness'],
                    'code' => $this->nextCode($product),
                    'stock_location_id' => $location?->id,
                    'photo_file_id' => $photo?->id,
                ]);
                $slab->setRelation('product', $product);
                $this->record($slab, StockMovementType::Received, 1, $by, $reason);

                if ($for !== null) {
                    $this->record($slab, StockMovementType::Reserved, 1, $by, "Held for {$this->reference($for)}.", $for);
                }

                $slabs->push($slab);
            }

            $this->audit->record($by, 'stock.received', $product, [
                'quantity' => [null, $data['count'].' '.str('slab')->plural($data['count'])],
                'codes' => [null, $slabs->pluck('code')->implode(', ')],
            ], $reason);

            return $slabs;
        });
    }

    /**
     * Adds other stone or supplies, counted by quantity, to the row of that kind in that place.
     *
     * @param  array{finish_id?: int|null, unit?: QuotationUnit|null, quantity: string, location?: string|null, reason?: string|null}  $data
     */
    public function addQuantity(Product $product, User $by, array $data, ?InquiryItem $for = null): StockItem
    {
        return DB::transaction(function () use ($product, $by, $data, $for): StockItem {
            $product->loadMissing('stone');

            if ($product->type === ProductType::Furniture || StockItem::isSlabProduct($product)) {
                throw new ActionBlocked($product->type === ProductType::Furniture ? 'Furniture is never kept in the inventory.' : "{$product->name} is kept per slab.");
            }

            $isSupply = $product->type === ProductType::Supply;
            $location = $this->location($data['location'] ?? null);
            $item = StockItem::query()->lockForUpdate()->firstOrCreate([
                'product_id' => $product->id,
                'finish_id' => $isSupply ? null : ($data['finish_id'] ?? null),
                'unit' => $isSupply ? null : ($data['unit'] ?? QuotationUnit::SquareMetre),
                'stock_location_id' => $location?->id,
            ], [
                'product_variant_id' => $isSupply ? $this->supplyLevel($product)->id : null,
            ]);
            $item->setRelation('product', $product);
            $reason = self::reason($data['reason'] ?? null, $for);
            $this->record($item, StockMovementType::Received, (float) $data['quantity'], $by, $reason);

            if ($for !== null) {
                $this->record($item, StockMovementType::Reserved, (float) $data['quantity'], $by, "Held for {$this->reference($for)}.", $for);
            }

            $this->audit->record($by, 'stock.received', $product, [
                'quantity' => [null, $this->amount($item, (float) $data['quantity'])],
            ], $reason);

            return $item;
        });
    }

    /** A new installation supply. It never shows on the website or in a quotation. */
    public function newSupply(User $by, string $name, ?int $lowStock): Product
    {
        return DB::transaction(function () use ($by, $name, $lowStock): Product {
            if (Product::query()->where('type', ProductType::Supply)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                throw new ActionBlocked("{$name} is already a supply.");
            }

            $slug = Str::slug($name);
            $base = $slug;

            for ($i = 2; Product::query()->where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }

            $product = Product::query()->create(['type' => ProductType::Supply, 'name' => $name, 'slug' => $slug, 'is_active' => true]);
            $product->variants()->create(['low_stock_level' => $lowStock, 'position' => 0]);
            $this->audit->record($by, 'supply.created', $product, ['name' => [null, $name], 'low_stock_level' => [null, $lowStock]]);

            return $product;
        });
    }

    /** When a supply sends its low-stock alert. */
    public function setLowStock(Product $supply, User $by, ?int $level): void
    {
        $variant = $this->supplyLevel($supply);

        if ($variant->low_stock_level === $level) {
            return;
        }

        $this->audit->record($by, 'supply.updated', $supply, ['low_stock_level' => [$variant->low_stock_level, $level]]);
        $variant->update(['low_stock_level' => $level]);
    }

    /** Puts right what is available after a count. A slab counts as one or none. */
    public function count(StockItem $item, User $by, float $counted, string $reason): void
    {
        DB::transaction(function () use ($item, $by, $counted, $reason): void {
            $item = StockItem::query()->with('product.stone')->lockForUpdate()->findOrFail($item->id);
            $available = StockLevels::available([$item->id])[$item->id] ?? 0;

            if ($counted < 0 || ($item->isSlab() && $counted > 1)) {
                throw new ActionBlocked($item->isSlab() ? 'A slab is counted as one or none.' : 'A count cannot be below zero.');
            }

            if ($item->isSlab() && $counted > 0 && $available === 0.0) {
                throw new ActionBlocked("{$item->code} is not available, so it cannot be counted back in.");
            }

            $change = round($counted - $available, 2);

            if ($change === 0.0) {
                throw new ActionBlocked('The count matches the stock, so nothing changes.');
            }

            $this->record($item, StockMovementType::Adjusted, $change, $by, $reason);
            $this->audit->record($by, 'stock.adjusted', $item->product, [
                'stock' => [$this->label($item), null],
                'available' => [$this->amount($item, $available), $this->amount($item, $counted)],
            ], $reason);
        });
    }

    public function move(StockItem $item, User $by, string $location): void
    {
        DB::transaction(function () use ($item, $by, $location): void {
            $item = StockItem::query()->with(['product', 'location'])->lockForUpdate()->findOrFail($item->id);
            $to = $this->location($location);

            if ($to?->id === $item->stock_location_id) {
                throw new ActionBlocked("{$this->label($item)} is already at {$to?->name}.");
            }

            $this->audit->record($by, 'stock.moved', $item->product, ['stock' => [$this->label($item), null], 'location' => [$item->location?->name, $to?->name]]);
            $item->update(['stock_location_id' => $to?->id]);
        });
    }

    /**
     * Stock that broke in the inventory. A slab held for an order is replaced
     * by another one when there is one.
     */
    public function damage(StockItem $item, User $by, float $quantity, string $reason): void
    {
        DB::transaction(function () use ($item, $by, $quantity, $reason): void {
            $item = StockItem::query()->with('product.stone')->lockForUpdate()->findOrFail($item->id);
            $holds = collect(StockLevels::forInquiryItems(StockLevels::holdersOf([$item->id])))
                ->where('stock_item_id', $item->id)->where('reserved', '>', 0);
            $available = StockLevels::available([$item->id])[$item->id] ?? 0;

            if ($item->isSlab()) {
                $quantity = 1;
            }

            if ($quantity <= 0 || $quantity > $available + $holds->sum('reserved')) {
                throw new ActionBlocked('Only stock that is in the inventory can be marked damaged here. Released stock is marked on its order.');
            }

            // What is held for an order is let go first, then held again from other stock.
            $freed = [];

            foreach ($holds as $hold) {
                $lift = min($hold['reserved'], max(0, $quantity - $available));

                if ($lift > 0) {
                    $inquiryItem = InquiryItem::query()->findOrFail($hold['inquiry_item_id']);
                    $this->record($item, StockMovementType::Reserved, -$lift, $by, "{$this->label($item)} was damaged.", $inquiryItem);
                    $freed[] = [$inquiryItem, $lift];
                    $available += $lift;
                }
            }

            $this->record($item, StockMovementType::Damaged, $quantity, $by, $reason);
            $this->audit->record($by, 'stock.damaged', $item->product, ['stock' => [$this->label($item), null], 'quantity' => [null, $this->amount($item, $quantity)]], $reason);

            foreach ($freed as [$inquiryItem, $lift]) {
                $this->hold($inquiryItem, $lift, $by, "Replaces {$this->label($item)}, which was damaged.", except: $item->id);
            }
        });
    }

    /**
     * Holds the stock a paid order needs, and records its preorders. Run again
     * when a revision changes the order: what it no longer needs is let go.
     *
     * @return list<string> What could not be held, in words.
     */
    public function holdFor(Inquiry $inquiry, ?User $by): array
    {
        return DB::transaction(function () use ($inquiry, $by): array {
            $quotation = $inquiry->load(['quotations.response', 'quotations.items', 'projects.items.product.stone', 'projects.items.preorders'])->acceptedQuotation();

            if ($quotation === null) {
                return [];
            }

            $lines = $quotation->items->whereNotNull('inquiry_item_id')->keyBy('inquiry_item_id');
            $items = $inquiry->projects->flatMap->items->keyBy('id');
            $held = collect(StockLevels::forInquiryItems($items->keys()->all()))->groupBy('inquiry_item_id');
            $short = [];

            foreach ($items as $id => $item) {
                /** @var InquiryItem $item */
                $line = $lines->get($id);
                $mine = $held->get($id, collect());
                $have = (float) $mine->sum('reserved') + (float) $mine->sum('released');

                if ($line !== null && $line->is_preorder) {
                    $this->recordPreorder($item, $line);
                }

                $this->dropPreorder($item, $line);
                $need = $line === null || $line->is_preorder || $item->product->type !== ProductType::Stone || ! StockLevels::isCounted($item->product_id)
                    ? 0.0
                    : self::need($item, $line);

                if ($have < $need) {
                    $missing = $this->hold($item, $need - $have, $by, "Held for {$inquiry->reference}.");

                    if ($missing > 0) {
                        $short[] = "{$item->product->name}: ".self::shortBy($item, $line, $missing).' short';
                    }
                } elseif ($have > $need) {
                    $this->letGo($item, $have - $need, $by, $line === null ? 'No longer in the order.' : ($line->is_preorder ? 'Now a preorder.' : 'The order needs less.'));
                }
            }

            if ($short !== []) {
                $this->notifier->stockShort($inquiry, $short);
            }

            return $short;
        });
    }

    /** Lets go of everything held for a cancelled order. What was released stays with it until it is returned. */
    public function letGoAll(Inquiry $inquiry, ?User $by): void
    {
        $items = InquiryItem::query()->whereHas('project', fn ($project) => $project->where('inquiry_id', $inquiry->id))->get();

        foreach ($items as $item) {
            $reserved = collect(StockLevels::forInquiryItems([$item->id]))->sum('reserved');

            if ($reserved > 0) {
                $this->letGo($item, $reserved, $by, 'The inquiry was cancelled.');
            }
        }
    }

    /**
     * The stone in this quotation that is no longer in stock, so the client
     * cannot approve it now. Only stones counted into the inventory are checked.
     */
    public static function approvalBlocker(Quotation $quotation): ?string
    {
        return self::shortStones($quotation)[0] ?? null;
    }

    /**
     * Every stone in this quotation that its order cannot get from stock now,
     * by name, in the quotation's order.
     *
     * @return list<string>
     */
    public static function shortStones(Quotation $quotation): array
    {
        $quotation->loadMissing(['items', 'inquiry.projects.items.product.stone']);
        $items = $quotation->inquiry->projects->flatMap->items->keyBy('id');
        $held = collect(StockLevels::forInquiryItems($items->keys()->all()))->groupBy('inquiry_item_id');
        $taken = [];
        $short = [];

        foreach ($quotation->items->sortBy('position') as $line) {
            $item = $line->inquiry_item_id === null ? null : $items->get($line->inquiry_item_id);

            if ($item === null || $line->is_preorder || $item->product->type !== ProductType::Stone || ! StockLevels::isCounted($item->product_id)) {
                continue;
            }

            $mine = $held->get($item->id, collect());
            $missing = self::need($item, $line) - (float) $mine->sum('reserved') - (float) $mine->sum('released');

            foreach (self::candidates($item, $line)->all() as $id => $available) {
                $use = min($available - ($taken[$id] ?? 0), $missing);

                if ($use > 0) {
                    $taken[$id] = ($taken[$id] ?? 0) + $use;
                    $missing -= $use;
                }
            }

            if ($missing > 0.001) {
                $short[] = $item->product->name;
            }
        }

        return array_values(array_unique($short));
    }

    /** How much an order line needs: slabs for natural stone, or the line's own quantity for other stone. */
    public static function need(InquiryItem $item, ?QuotationItem $line): float
    {
        return StockItem::isSlabProduct($item->product)
            ? (float) max(1, (int) $item->quantity)
            : (float) ($line->quantity ?? 0);
    }

    /**
     * The stock that could go to an inquiry item, with how much of each is
     * available: slabs of the same stone, finish and thickness, or other stone
     * counted in the line's unit.
     *
     * @return Collection<int, float>
     */
    public static function candidates(InquiryItem $item, ?QuotationItem $line): Collection
    {
        $isSlab = StockItem::isSlabProduct($item->product);
        $query = StockLevels::items()->where('stock_items.product_id', $item->product_id)
            ->whereRaw('coalesce(levels.available, 0) > 0')
            ->orderBy('stock_items.code')->orderBy('stock_items.id');

        if ($item->finish_id !== null) {
            $query->where(fn ($q) => $q->whereNull('stock_items.finish_id')->orWhere('stock_items.finish_id', $item->finish_id));
        }

        if ($isSlab) {
            $query->whereNull('stock_items.unit');
            $thickness = $item->thicknessMm();

            if ($thickness !== null) {
                $query->where(fn ($q) => $q->whereNull('stock_items.thickness')->orWhere('stock_items.thickness', $thickness));
            }
        } else {
            $query->where('stock_items.unit', $line->unit ?? QuotationUnit::SquareMetre);
        }

        return $query->get()->mapWithKeys(fn (StockItem $stock): array => [$stock->id => (float) $stock->getAttribute('available')]);
    }

    /**
     * Holds up to this much stock for an inquiry item.
     *
     * @return float What could not be held.
     */
    public function hold(InquiryItem $item, float $quantity, ?User $by, string $reason, ?int $except = null): float
    {
        $item->loadMissing(['product.stone', 'project.inquiry']);
        $line = $item->project->inquiry->load(['quotations.response', 'quotations.items'])->acceptedQuotation()?->items->firstWhere('inquiry_item_id', $item->id);
        $candidates = self::candidates($item, $line)->except($except === null ? [] : [$except]);
        $stock = StockItem::query()->with('product')->whereKey($candidates->keys())->lockForUpdate()->get()->keyBy('id');

        foreach ($candidates as $id => $available) {
            if ($quantity <= 0.001) {
                break;
            }

            $take = min($available, $quantity);
            $this->record($stock[$id], StockMovementType::Reserved, $take, $by, $reason, $item);
            $quantity -= $take;
        }

        return max(0, round($quantity, 2));
    }

    /** Lets go of up to this much of what is held for an inquiry item. */
    public function letGo(InquiryItem $item, float $quantity, ?User $by, string $reason): void
    {
        $holds = collect(StockLevels::forInquiryItems([$item->id]))->where('reserved', '>', 0)->sortByDesc('stock_item_id');
        $stock = StockItem::query()->with('product')->whereKey($holds->pluck('stock_item_id'))->lockForUpdate()->get()->keyBy('id');

        foreach ($holds as $hold) {
            if ($quantity <= 0.001) {
                break;
            }

            $lift = min($hold['reserved'], $quantity);
            $this->record($stock[$hold['stock_item_id']], StockMovementType::Reserved, -$lift, $by, $reason, $item);
            $quantity -= $lift;
        }
    }

    /**
     * Writes one movement. Stock never goes below zero, and Supply Operations
     * hears when a size drops to its low-stock level.
     */
    public function record(StockItem $item, StockMovementType $type, float $quantity, ?User $by, ?string $reason, ?InquiryItem $for = null, ?ProjectSupply $supply = null): StockMovement
    {
        $takesAvailable = match ($type) {
            StockMovementType::Reserved => max(0, $quantity),
            StockMovementType::Adjusted => max(0, -$quantity),
            StockMovementType::Released => $supply !== null ? $quantity : 0,
            StockMovementType::Damaged => $for === null && $supply === null ? $quantity : 0,
            default => 0,
        };
        $before = $takesAvailable > 0 ? (StockLevels::available([$item->id])[$item->id] ?? 0) : null;

        if ($before !== null && $takesAvailable - $before > 0.001) {
            throw new ActionBlocked("Only {$this->amount($item, $before)} of {$this->label($item)} is available.");
        }

        $variantBefore = $before !== null && $item->product_variant_id !== null ? StockLevels::ofVariant($item->product_variant_id) : null;

        $movement = StockMovement::query()->create([
            'stock_item_id' => $item->id,
            'inquiry_item_id' => $for?->id,
            'project_supply_id' => $supply?->id,
            'type' => $type,
            'quantity' => round($quantity, 2),
            'reason' => $reason === null ? null : Str::limit($reason, 497),
            'user_id' => $by?->id,
            'moved_at' => now(),
        ]);

        if ($variantBefore !== null) {
            $this->checkLow($item, $variantBefore);
        }

        $item->loadMissing('product');

        if ($takesAvailable > 0 && $item->product->type === ProductType::Stone) {
            $this->warnWaiting($item->product, $for);
        }

        return $movement;
    }

    /** "TJM-0231, Taj Mahal" or "Stone adhesive, Shelf S-01". */
    public function label(StockItem $item): string
    {
        return $item->code !== null ? "{$item->code}, {$item->product->name}" : $item->product->name;
    }

    /** "36", "12.5 sqm" or "1 slab". */
    public function amount(StockItem $item, float $quantity): string
    {
        $number = StockItem::number($quantity);

        return match (true) {
            $item->isSlab() => $number.' '.str('slab')->plural((int) ceil($quantity)),
            $item->unit !== null => "{$number} {$item->unit->value}",
            default => $number,
        };
    }

    public function location(?string $name): ?StockLocation
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        return StockLocation::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? StockLocation::query()->create(['name' => $name]);
    }

    /** The size row of a supply, which holds its low-stock level. */
    public function supplyLevel(Product $supply): ProductVariant
    {
        return $supply->variants()->firstOrCreate([], ['position' => 0]);
    }

    /**
     * An order the client approved but has not paid holds no stock, so another
     * order can take its stone. Its Sales person hears once, to send a revision
     * with the stone as a preorder before the client pays.
     */
    private function warnWaiting(Product $stone, ?InquiryItem $for): void
    {
        $waiting = Inquiry::query()
            ->whereIn('status', [InquiryStatus::Quoted, InquiryStatus::AwaitingPayment])
            ->whereHas('projects.items', fn ($items) => $items->where('product_id', $stone->id))
            ->when($for !== null, fn ($query) => $query->whereDoesntHave('projects', fn ($projects) => $projects->whereKey($for?->inquiry_project_id)))
            ->with(['quotations.response', 'quotations.items', 'client', 'staff.user'])
            ->get();

        foreach ($waiting as $inquiry) {
            $quotation = $inquiry->acceptedQuotation();

            if ($quotation !== null && in_array($stone->name, self::shortStones($quotation), true)) {
                $this->notifier->stoneTaken($inquiry, $quotation, $stone);
            }
        }
    }

    private function checkLow(StockItem $item, float $before): void
    {
        $variant = ProductVariant::query()->with(['size', 'thickness'])->find($item->product_variant_id);
        $level = $variant?->low_stock_level;

        if ($variant === null || $level === null) {
            return;
        }

        $after = StockLevels::ofVariant($variant->id);

        if ($before > $level && $after <= $level) {
            $this->notifier->lowStock($item, $variant, $after);
        }
    }

    /** A stone preorder the order has, from the approved quotation. */
    private function recordPreorder(InquiryItem $item, QuotationItem $line): void
    {
        if ($item->preorders->isNotEmpty()) {
            return;
        }

        $finished = $item->product->type === ProductType::Furniture;
        $item->preorders()->create([
            'quantity' => match (true) {
                StockItem::isSlabProduct($item->product) => max(1, (int) $item->quantity),
                $finished => $item->quantity ?? $line->quantity,
                default => $line->quantity,
            },
            // A stone is sourced as soon as the order is paid. Finished furniture is ordered from its brand.
            'ordered_at' => $finished ? null : now(),
            'expected_at' => $line->expected_on,
        ]);
        $item->unsetRelation('preorders');
    }

    /** A revision that took the item out, or made it in stock, drops its preorder that has not arrived. */
    private function dropPreorder(InquiryItem $item, ?QuotationItem $line): void
    {
        if ($line !== null && $line->is_preorder) {
            return;
        }

        $item->preorders()->whereNull('arrived_at')->get()->each(fn (Preorder $preorder) => $preorder->delete());
        $item->unsetRelation('preorders');
    }

    private function reference(InquiryItem $item): string
    {
        return $item->project->inquiry->reference;
    }

    private static function reason(?string $reason, ?InquiryItem $for): string
    {
        $reason = trim((string) $reason);

        return $reason !== '' ? $reason : ($for !== null ? 'The preorder arrived.' : 'Received.');
    }

    private static function shortBy(InquiryItem $item, ?QuotationItem $line, float $quantity): string
    {
        return StockItem::isSlabProduct($item->product)
            ? StockItem::number($quantity).' '.str('slab')->plural((int) ceil($quantity))
            : StockItem::number($quantity).' '.($line?->unit->value ?? 'sqm');
    }

    /** "TJM-0231": the stone's first letters and the next number. */
    private function nextCode(Product $product): string
    {
        $letters = Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($product->name)) ?? '', 0, 3));
        $prefix = str_pad($letters, 3, 'X');
        $last = StockItem::query()->where('code', 'like', "{$prefix}-%")->lockForUpdate()->pluck('code')
            ->map(fn (string $code): int => (int) Str::after($code, '-'))->max() ?? 0;

        return sprintf('%s-%04d', $prefix, $last + 1);
    }
}
