<?php

namespace App\Services;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\QuotationResponseDecision;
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
use App\Models\StockMovement;
use App\Models\User;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The inventory: stock coming in, counted, corrected, damaged, and held for paid
 * inquiries. Every change is a movement with a reason, and stock never goes
 * below zero. Every stone, and every returned piece of furniture, is one piece.
 * Holding and checking stock only applies to a stone once a piece of it was
 * added to the inventory, so stones not counted yet are not stopped.
 */
class StockService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WorkNotifier $notifier,
        private readonly StockPhotos $photos,
    ) {}

    /**
     * Adds one stone, or one returned piece of furniture, with its own number and label.
     *
     * @param  array{label?: string|null, finish_id?: int|null, width: string, length: string, thickness?: string|null, height?: string|null, condition?: string|null, condition_note?: string|null, returned_inquiry_id?: int|null, photos?: array<array-key, UploadedFile>, main?: string|null, reason?: string|null}  $data  One that arrived for a preorder has no photos yet.
     * @param  InquiryItem|null  $for  A preorder that arrived: the stone is held for it.
     */
    public function addPiece(Product $product, User $by, array $data, ?InquiryItem $for = null): StockItem
    {
        return DB::transaction(function () use ($product, $by, $data, $for): StockItem {
            if (! StockItem::isPieceProduct($product)) {
                throw new ActionBlocked("{$product->name} is not kept piece by piece.");
            }

            $reason = self::reason($data['reason'] ?? null, $for);
            $piece = StockItem::query()->create([
                ...Arr::only($data, ['finish_id', 'width', 'length', 'thickness', 'height', 'condition', 'condition_note', 'returned_inquiry_id']),
                'product_id' => $product->id,
                'label' => $this->labelFor($product, $data['label'] ?? null),
                'code' => $this->nextCode($product),
            ]);
            $piece->setRelation('product', $product);
            $this->record($piece, StockMovementType::Received, 1, $by, $reason);

            if (isset($data['photos'])) {
                $this->photos->save($piece, $data['photos'], [], $data['main'] ?? null, $by);
            }

            if ($for !== null) {
                $this->record($piece, StockMovementType::Reserved, 1, $by, "Held for {$this->reference($for)}.", $for);
            }

            $this->audit->record($by, 'stock.received', $product, [
                'quantity' => [null, $this->amount($piece, 1)],
                'codes' => [null, $piece->code],
            ], $reason);

            return $piece;
        });
    }

    /** The label asked for, or the next number. Each piece of a stone has its own. */
    private function labelFor(Product $product, ?string $label, ?StockItem $except = null): string
    {
        // Two people naming pieces of the same stone wait for each other.
        Product::query()->whereKey($product->id)->lockForUpdate()->value('id');
        $taken = array_values(StockItem::query()->where('product_id', $product->id)->whereNotNull('label')
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
            ->pluck('label')->map(fn (string $one): string => mb_strtolower($one))->all());
        $label = trim((string) $label);

        if ($label === '') {
            return StockItem::nextLabel($product->name, $taken);
        }

        if (in_array(mb_strtolower($label), $taken, true)) {
            throw ValidationException::withMessages(['label' => "Another {$product->name} is already called {$label}."]);
        }

        return $label;
    }

    /**
     * Adds supplies to their row. Stone goes here only for an order that still
     * holds stone from when it was counted by its unit.
     *
     * @param  array{finish_id?: int|null, unit?: QuotationUnit|null, quantity: string, reason?: string|null}  $data
     */
    public function addQuantity(Product $product, User $by, array $data, ?InquiryItem $for = null): StockItem
    {
        return DB::transaction(function () use ($product, $by, $data, $for): StockItem {
            if ($product->type === ProductType::Furniture || ($product->type === ProductType::Stone && $for === null)) {
                throw new ActionBlocked("{$product->name} is added one piece at a time.");
            }

            $isSupply = $product->type === ProductType::Supply;
            // One row per kind, so two people adding it at once share the row.
            Product::query()->whereKey($product->id)->lockForUpdate()->value('id');
            $item = StockItem::query()->lockForUpdate()->firstOrCreate([
                'product_id' => $product->id,
                'finish_id' => $isSupply ? null : ($data['finish_id'] ?? null),
                'unit' => $isSupply ? null : ($data['unit'] ?? QuotationUnit::SquareMetre),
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
            // Waits for anyone adding the same name, so the check below sees theirs.
            $slug = Product::freeSlug($name);

            if (Product::query()->where('type', ProductType::Supply)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                throw new ActionBlocked("{$name} is already a supply.");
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

    /** Puts right the stock after a count of all of it on the shelf, held or not. A piece counts as one or none. */
    public function count(StockItem $item, User $by, float $counted, string $reason): void
    {
        DB::transaction(function () use ($item, $by, $counted, $reason): void {
            $item = StockItem::query()->with('product')->lockForUpdate()->findOrFail($item->id);
            $available = StockLevels::available([$item->id])[$item->id] ?? 0;
            $holds = self::holdsOn($item);
            $there = $available + $holds->sum('reserved');

            if ($counted < 0 || ($item->isPiece() && ! in_array($counted, [0.0, 1.0], true))) {
                throw new ActionBlocked($item->isPiece() ? 'A piece is counted as one or none.' : 'A count cannot be below zero.');
            }

            if (! self::canCount($item)) {
                throw new ActionBlocked("{$item->title()} is not in the inventory, so it cannot be counted.");
            }

            $change = round($counted - $there, 2);

            if ($change === 0.0) {
                throw new ActionBlocked('The count matches the stock, so nothing changes.');
            }

            $freed = $this->free($item, $holds, -$change - $available, $by, 'was not there when counted');
            $this->record($item, StockMovementType::Adjusted, $change, $by, $reason);
            $this->audit->record($by, 'stock.adjusted', $item->product, [
                'stock' => [$item->title(), null],
                'counted' => [$this->amount($item, $there), $this->amount($item, $counted)],
            ], $reason);
            $this->replace($item, $freed, $by, 'was not there when counted');
        });
    }

    /** A piece that went to a project, broke or was archived is not on the shelf to count. */
    public static function canCount(StockItem $item): bool
    {
        if (! $item->isPiece()) {
            return true;
        }

        if ($item->archived_at !== null) {
            return false;
        }

        $levels = StockLevels::items()->findOrFail($item->id);

        return (float) $levels->getAttribute('released') <= 0 && (float) $levels->getAttribute('damaged') <= 0;
    }

    /**
     * Corrects a stone entered with the wrong label, size, finish or photos.
     *
     * @param  array{label: string|null, width: string, length: string, thickness: string, finish_id: int|null, photos: array<array-key, UploadedFile>, keep: list<int>, main: string|null}  $data
     */
    public function updateStone(StockItem $stone, User $by, array $data): StockItem
    {
        return DB::transaction(function () use ($stone, $by, $data): StockItem {
            $stone = StockItem::query()->with(['product', 'finish'])->lockForUpdate()->findOrFail($stone->id);

            if (! $stone->isPiece() || $stone->product->type !== ProductType::Stone) {
                throw new ActionBlocked('Only a stone kept on its own has its own details.');
            }

            $old = ['label' => $stone->label, 'size' => $stone->size(), 'finish' => $stone->finish->name ?? 'Not finished yet'];
            $stone->fill([
                ...Arr::only($data, ['width', 'length', 'thickness', 'finish_id']),
                // One left empty keeps its label.
                'label' => blank($data['label']) ? $stone->label : $this->labelFor($stone->product, $data['label'], $stone),
            ]);

            if ($stone->isDirty(['width', 'length', 'thickness'])) {
                // The catalog size it was added as no longer describes it.
                $stone->product_variant_id = null;
            }

            $isChanged = $stone->isDirty();
            $fits = fn (InquiryItem $item): bool => self::fitting(StockItem::query(), $item, false)->whereKey($stone->id)->exists();
            // Only what it fits now: one held before sizes were compared can still be corrected.
            $holders = $stone->isDirty(['width', 'length', 'thickness', 'finish_id'])
                ? InquiryItem::query()->with(['finish', 'project.inquiry'])->whereKey(self::holdsOn($stone)->pluck('inquiry_item_id'))->get()->filter($fits)
                : collect();
            $stone->save();
            $stone->load('finish');
            $misfit = $holders->first(fn (InquiryItem $item): bool => ! $fits($item));

            if ($misfit !== null) {
                throw new ActionBlocked("{$old['label']} is held for {$this->reference($misfit)} and would no longer fit it.");
            }

            $hasNewPhotos = $this->photos->save($stone, $data['photos'], $data['keep'], $data['main'], $by);

            if (! $isChanged && ! $hasNewPhotos) {
                throw new ActionBlocked('Nothing changed.');
            }

            // A stone with no picture yet gets its first from its pieces.
            if ($hasNewPhotos && $stone->product->images()->doesntExist()) {
                $this->photos->publish($stone->product, $stone, onlyMain: true);
            }

            $this->audit->record($by, 'stock.updated', $stone, ['stock' => [$stone->title(), null], ...array_filter([
                'label' => [$old['label'], $stone->label],
                'size' => [$old['size'], $stone->size()],
                'finish' => [$old['finish'], $stone->finish->name ?? 'Not finished yet'],
                'photos' => [null, $hasNewPhotos ? 'Changed' : null],
            ], fn (array $pair): bool => $pair[0] !== $pair[1])]);

            return $stone;
        });
    }

    /**
     * Stock that broke in the inventory. A piece held for an order is replaced
     * by another one that fits when there is one.
     */
    public function damage(StockItem $item, User $by, float $quantity, string $reason): void
    {
        DB::transaction(function () use ($item, $by, $quantity, $reason): void {
            $item = StockItem::query()->with('product')->lockForUpdate()->findOrFail($item->id);
            $holds = self::holdsOn($item);
            $available = StockLevels::available([$item->id])[$item->id] ?? 0;

            if ($item->isPiece()) {
                $quantity = 1;
            }

            $here = $available + $holds->sum('reserved');

            if ($quantity <= 0 || $quantity - $here > 0.001) {
                if ($here > 0) {
                    throw ValidationException::withMessages(['quantity' => "Only {$this->amount($item, $here)} in stock. Enter that much or less."]);
                }

                throw new ActionBlocked('Only stock that is in the inventory can be marked damaged here. Released stock is marked on its order.');
            }

            $freed = $this->free($item, $holds, $quantity - $available, $by, 'was damaged');
            $this->record($item, StockMovementType::Damaged, $quantity, $by, $reason);
            $this->audit->record($by, 'stock.damaged', $item->product, ['stock' => [$item->title(), null], 'quantity' => [null, $this->amount($item, $quantity)]], $reason);
            $this->replace($item, $freed, $by, 'was damaged');
        });
    }

    /** @return Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}> */
    private static function holdsOn(StockItem $item): Collection
    {
        return collect(StockLevels::forInquiryItems(StockLevels::holdersOf([$item->id])))
            ->where('stock_item_id', $item->id)->where('reserved', '>', 0);
    }

    /**
     * Lets go of what orders hold of stock that is gone.
     *
     * @param  Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>  $holds
     * @return list<array{InquiryItem, float}>
     */
    private function free(StockItem $item, Collection $holds, float $quantity, User $by, string $why): array
    {
        $freed = [];

        foreach ($holds as $hold) {
            $lift = round(min($hold['reserved'], $quantity), 2);

            if ($lift > 0) {
                $inquiryItem = InquiryItem::query()->findOrFail($hold['inquiry_item_id']);
                $this->record($item, StockMovementType::Reserved, -$lift, $by, "{$item->title()} {$why}.", $inquiryItem);
                $freed[] = [$inquiryItem, $lift];
                $quantity -= $lift;
            }
        }

        return $freed;
    }

    /**
     * Holds other stock for the orders that lost theirs. Sales and Supply
     * Operations hear when there is none.
     *
     * @param  list<array{InquiryItem, float}>  $freed
     */
    private function replace(StockItem $item, array $freed, User $by, string $why): void
    {
        foreach ($freed as [$inquiryItem, $lift]) {
            $missing = $this->hold($inquiryItem, $lift, $by, "Replaces {$item->title()}, which {$why}.", except: $item->id);

            if ($missing > 0) {
                $this->notifier->stockShort($inquiryItem->project->inquiry, ["{$item->title()} {$why}: ".$this->amount($item, $missing).' short'], [$item->product]);
            }
        }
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
            $quotation = $inquiry->load(['quotations.response', 'quotations.items', 'projects.items.product.furniture', 'projects.items.finish', 'projects.items.preorders'])->acceptedQuotation();

            if ($quotation === null) {
                return [];
            }

            $lines = $quotation->items->whereNotNull('inquiry_item_id')->keyBy('inquiry_item_id');
            $items = $inquiry->projects->flatMap->items->keyBy('id');
            $held = collect(StockLevels::forInquiryItems($items->keys()->all()))->groupBy('inquiry_item_id');
            $byUnit = StockLevels::countedByUnit($items->keys()->all());
            $short = [];
            $products = [];

            foreach ($items as $id => $item) {
                /** @var InquiryItem $item */
                $line = $lines->get($id);
                $mine = $held->get($id, collect());
                $have = (float) $mine->sum('reserved') + (float) $mine->sum('released');

                $isByUnit = in_array($id, $byUnit, true);

                if ($line !== null && self::isPreorder($item, $line)) {
                    $this->followPreorder($inquiry, $item, $line, $isByUnit, (float) $mine->sum('reserved'), (float) $mine->sum('released'), $by);

                    continue;
                }

                $need = $line === null || ! ($isByUnit || self::isChecked($item->product)) ? 0.0 : self::need($item, $line, $isByUnit);

                if ($have < $need) {
                    $missing = $this->hold($item, $need - $have, $by, "Held for {$inquiry->reference}.");
                    // A replacement already on its way still covers what stock cannot.
                    $missing -= $this->keepPreorder($item, $missing);

                    if ($missing > 0) {
                        $short[] = "{$item->product->name}: ".self::shortBy($item, $line, $isByUnit, $missing).' short';
                        $products[] = $item->product;
                    }
                } else {
                    $this->keepPreorder($item, 0);
                    $this->letGo($item, $have - $need, $by, $line === null ? 'No longer in the order.' : 'The order needs less.');
                }
            }

            if ($short !== []) {
                $this->notifier->stockShort($inquiry, $short, $products);
            }

            return $short;
        });
    }

    /** Lets go of everything held for an order that ended. What was released stays with it. */
    public function letGoAll(Inquiry $inquiry, ?User $by, string $reason): void
    {
        $items = InquiryItem::query()->whereHas('project', fn ($project) => $project->where('inquiry_id', $inquiry->id))->get();

        foreach ($items as $item) {
            $reserved = collect(StockLevels::forInquiryItems([$item->id]))->sum('reserved');

            if ($reserved > 0) {
                $this->letGo($item, $reserved, $by, $reason);
            }
        }
    }

    /**
     * The stone or returned furniture in this quotation that is no longer in
     * stock, so the client cannot approve it now. Only stones counted into the
     * inventory are checked.
     */
    public static function approvalBlocker(Quotation $quotation): ?Product
    {
        return self::shortProducts($quotation)[0] ?? null;
    }

    /**
     * Every stone and returned piece of furniture in this quotation that its
     * order cannot get from stock now, in the quotation's order.
     *
     * @return list<Product>
     */
    public static function shortProducts(Quotation $quotation): array
    {
        $quotation->loadMissing(['items', 'inquiry.projects.items.product.furniture', 'inquiry.projects.items.finish', 'inquiry.projects.items.preorders']);
        $items = $quotation->inquiry->projects->flatMap->items->keyBy('id');
        $held = collect(StockLevels::forInquiryItems($items->keys()->all()))->groupBy('inquiry_item_id');
        $byUnit = StockLevels::countedByUnit($items->keys()->all());
        $taken = [];
        $short = [];

        foreach ($quotation->items->sortBy('position') as $line) {
            $item = $line->inquiry_item_id === null ? null : $items->get($line->inquiry_item_id);
            $isByUnit = $item !== null && in_array($item->id, $byUnit, true);

            if ($item === null || self::isPreorder($item, $line) || ! ($isByUnit || self::isChecked($item->product))) {
                continue;
            }

            $mine = $held->get($item->id, collect());
            $missing = self::need($item, $line, $isByUnit) - (float) $mine->sum('reserved') - (float) $mine->sum('released');

            // A replacement already on its way covers its part, as it does in holdFor().
            if ($item->product->type === ProductType::Stone) {
                $missing -= (float) $item->preorders->whereNull('arrived_at')->sum('quantity');
            }

            foreach (self::candidates($item, $line, $isByUnit)->all() as $id => $available) {
                $use = min($available - ($taken[$id] ?? 0), $missing);

                if ($use > 0) {
                    $taken[$id] = ($taken[$id] ?? 0) + $use;
                    $missing -= $use;
                }
            }

            if ($missing > 0.001) {
                $short[$item->product_id] = $item->product;
            }
        }

        return array_values($short);
    }

    /** Only stone can be ordered ahead. */
    public static function isPreorder(InquiryItem $item, QuotationItem $line): bool
    {
        return $line->is_preorder && $item->product->type === ProductType::Stone;
    }

    /** Whether the stock of it decides if an order can go on: a stone once a piece of it was added, and always a returned piece of furniture. */
    private static function isChecked(Product $product): bool
    {
        return StockItem::isPieceProduct($product) && ($product->type === ProductType::Furniture || StockLevels::isCounted($product->id));
    }

    /**
     * How many pieces an order line needs, or the line's own quantity when its
     * stone was counted by its unit. A line priced by the piece says how many,
     * so a revision can change it. Any other goes by what the inquiry asks for.
     */
    public static function need(InquiryItem $item, ?QuotationItem $line, bool $isByUnit): float
    {
        return match (true) {
            $isByUnit => (float) ($line->quantity ?? 0),
            $line?->unit === QuotationUnit::Piece => max(1.0, ceil((float) $line->quantity)),
            default => (float) max(1, (int) $item->quantity),
        };
    }

    /**
     * The stock that could go to an inquiry item, with how much of each is
     * available, the best first: the finish asked for before one that is not
     * finished yet, then the smallest that is big enough either way round,
     * then the oldest. A returned piece of furniture is itself.
     *
     * @param  bool  $isByUnit  The order holds stone from when it was counted by its unit, and gets the rest from there.
     * @return Collection<int, float>
     */
    public static function candidates(InquiryItem $item, ?QuotationItem $line, bool $isByUnit): Collection
    {
        $query = StockLevels::items()->where('stock_items.product_id', $item->product_id)
            ->whereRaw('coalesce(levels.available, 0) > 0');

        if ($item->product->type === ProductType::Stone) {
            self::fitting($query, $item, $isByUnit)
                ->when($item->finish_id !== null && ! $item->finish?->is_advisory, fn (Builder $query) => $query->orderByRaw('stock_items.finish_id is null'));
            $isByUnit
                ? $query->where('stock_items.unit', $line->unit ?? QuotationUnit::SquareMetre)
                : $query->whereNull('stock_items.unit')->orderByRaw('stock_items.width * stock_items.length');
        }

        return $query->orderBy('stock_items.id')->get()->mapWithKeys(fn (StockItem $stock): array => [$stock->id => (float) $stock->getAttribute('available')]);
    }

    /**
     * Only the stone of the finish, thickness and size an inquiry item asks for.
     *
     * @param  Builder<StockItem>  $query
     * @return Builder<StockItem>
     */
    private static function fitting(Builder $query, InquiryItem $item, bool $isByUnit): Builder
    {
        // "Advise me" asks for no finish in particular.
        $finish = $item->finish?->is_advisory ? null : $item->finish_id;
        $thickness = $isByUnit ? null : $item->thicknessMm();
        $size = $isByUnit ? null : $item->sizeInMetres();

        return $query
            ->when($finish !== null, fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereNull('stock_items.finish_id')->orWhere('stock_items.finish_id', $finish)))
            ->when($thickness !== null, fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereNull('stock_items.thickness')->orWhere('stock_items.thickness', $thickness)))
            ->when($size !== null, fn (Builder $query) => $query->whereRaw('least(stock_items.width, stock_items.length) >= ? and greatest(stock_items.width, stock_items.length) >= ?', [min($size ?? [0]), max($size ?? [0])]));
    }

    /**
     * Holds up to this much stock for an inquiry item.
     *
     * @return float What could not be held.
     */
    public function hold(InquiryItem $item, float $quantity, ?User $by, string $reason, ?int $except = null): float
    {
        $item->loadMissing(['product', 'finish', 'project.inquiry']);
        $line = $item->project->inquiry->load(['quotations.response', 'quotations.items'])->acceptedQuotation()?->items->firstWhere('inquiry_item_id', $item->id);
        $isByUnit = in_array($item->id, StockLevels::countedByUnit([$item->id]), true);
        $find = fn (): Collection => self::candidates($item, $line, $isByUnit)->except($except === null ? [] : [$except]);
        $stock = StockItem::query()->with('product')->whereKey($find()->keys())->lockForUpdate()->get()->keyBy('id');

        // Read again now it is locked: another order may have taken some while this one waited.
        foreach ($find()->intersectByKeys($stock) as $id => $available) {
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
        $find = fn (): Collection => collect(StockLevels::forInquiryItems([$item->id]))->where('reserved', '>', 0)->sortByDesc('stock_item_id');

        // Read again now it is locked: one that broke meanwhile is let go already, and what replaced it needs its own lock.
        do {
            $stock = StockItem::query()->with('product')->whereKey($find()->pluck('stock_item_id'))->lockForUpdate()->get()->keyBy('id');
            $holds = $find();
        } while ($holds->pluck('stock_item_id')->diff($stock->keys())->isNotEmpty());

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
     * hears when a supply drops to its low-stock level.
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
            throw new ActionBlocked("Only {$this->amount($item, $before)} of {$item->title()} is available.");
        }

        $item->loadMissing('product');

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

        if ($before !== null && $item->isSupply()) {
            $this->checkLow($item, $before);
        }

        if ($takesAvailable > 0 && StockItem::isPieceProduct($item->product)) {
            $this->warnWaiting($item->product, $for);
        }

        return $movement;
    }

    /** "36", "12.5 sqm" or "1 slab". */
    public function amount(StockItem $item, float $quantity): string
    {
        $number = StockItem::number($quantity);

        return match (true) {
            $item->isPiece() => $number.' '.str(StockItem::noun($item->product))->plural((int) ceil($quantity)),
            $item->unit !== null => "{$number} {$item->unit->value}",
            default => $number,
        };
    }

    /** The size row of a supply, which holds its low-stock level. */
    public function supplyLevel(Product $supply): ProductVariant
    {
        return $supply->variants()->firstOrCreate([], ['position' => 0]);
    }

    /**
     * An order the client approved but has not paid holds no stock, so another
     * order can take its stone or returned furniture. Its Sales person hears
     * once, to send a revision before the client pays.
     */
    private function warnWaiting(Product $product, ?InquiryItem $for): void
    {
        $waiting = Inquiry::query()
            ->whereIn('status', [InquiryStatus::Quoted, InquiryStatus::AwaitingPayment])
            ->whereHas('projects.items', fn ($items) => $items->where('product_id', $product->id))
            ->when($for !== null, fn ($query) => $query->whereDoesntHave('projects', fn ($projects) => $projects->whereKey($for?->inquiry_project_id)))
            ->with(['quotations.response', 'quotations.items', 'client', 'staff.user'])
            ->get();

        foreach ($waiting as $inquiry) {
            $quotation = $inquiry->acceptedQuotation();

            if ($quotation !== null && in_array($product->id, array_column(self::shortProducts($quotation), 'id'), true)) {
                $this->notifier->stoneTaken($inquiry, $quotation, $product);
            }
        }
    }

    private function checkLow(StockItem $item, float $before): void
    {
        $level = $item->variant?->low_stock_level;
        $after = StockLevels::available([$item->id])[$item->id] ?? 0;

        if ($level !== null && $before > $level && $after <= $level) {
            $this->notifier->lowStock($item, $level, $after);
        }
    }

    /**
     * Keeps a line's preorder as the approved quotation has it: what has not
     * arrived waits, with a new date when the revision changed it. What did
     * arrive stays held for the order.
     */
    private function followPreorder(Inquiry $inquiry, InquiryItem $item, QuotationItem $line, bool $isByUnit, float $reserved, float $released, ?User $by): void
    {
        $total = self::need($item, $line, $isByUnit);

        if ($item->preorders->whereNotNull('arrived_at')->isEmpty() && $reserved > 0) {
            $this->letGo($item, $reserved, $by, 'Now a preorder.');
            $reserved = 0.0;
        }

        $have = $reserved + $released;

        if ($have > $total) {
            $this->letGo($item, $have - $total, $by, 'The order needs less.');
        }

        $left = round($total - $have, 2);
        $waiting = $item->preorders->whereNull('arrived_at')->first();

        if ($left <= 0) {
            $this->keepPreorder($item, 0);
        } elseif ($waiting === null) {
            $preorder = $item->preorders()->create([
                'quantity' => $left,
                // A stone is sourced as soon as the order is paid.
                'ordered_at' => now(),
                'expected_at' => $line->expected_on,
            ]);
            $this->notifier->preorderToOrder($preorder, $inquiry, $item->product->name.', '.self::shortBy($item, $line, $isByUnit, $left));
        } else {
            $this->keepPreorder($item, $left, $waiting->id);
            // A date Supply Operations changed stays, unless a revision opened after it set another one. An older revision has the old date.
            $before = $inquiry->quotations->filter(fn (Quotation $quotation): bool => $quotation->id !== $line->quotation_id && $quotation->response?->decision === QuotationResponseDecision::Approved)
                ->first()?->items->firstWhere('inquiry_item_id', $item->id);
            $isNewDate = $before?->is_preorder && $before->expected_on?->toDateString() !== $line->expected_on?->toDateString()
                && $inquiry->acceptedQuotation()?->created_at?->gte($waiting->updated_at);
            $waiting->update(['quantity' => $left, ...($isNewDate ? ['expected_at' => $line->expected_on] : [])]);
        }

        $item->unsetRelation('preorders');
    }

    /** Keeps up to this much on preorder and drops the rest that has not arrived. Returns how much is kept. */
    private function keepPreorder(InquiryItem $item, float $quantity, ?int $only = null): float
    {
        $kept = 0.0;

        foreach ($item->preorders()->whereNull('arrived_at')->orderBy('id')->get() as $preorder) {
            $keep = $only !== null && $preorder->id !== $only ? 0.0 : min((float) $preorder->quantity, round($quantity - $kept, 2));

            if ($keep > 0) {
                $preorder->update(['quantity' => $keep]);
                $kept += $keep;
            } elseif ($preorder->id !== $only) {
                $preorder->delete();
            }
        }

        $item->unsetRelation('preorders');

        return $kept;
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

    private static function shortBy(InquiryItem $item, ?QuotationItem $line, bool $isByUnit, float $quantity): string
    {
        return StockItem::number($quantity).' '.($isByUnit
            ? ($line?->unit->value ?? 'sqm')
            : str(StockItem::noun($item->product))->plural((int) ceil($quantity)));
    }

    /** The first letters of its name: "TAJ". */
    public static function codePrefix(string $name): string
    {
        return str_pad(Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($name)) ?? '', 0, 3)), 3, 'X');
    }

    /** "TAJ-0231": the stone's first letters and the next number. */
    private function nextCode(Product $product): string
    {
        $prefix = self::codePrefix($product->name);
        // Two people adding the same stone at once wait for each other, so each piece gets its own number.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["stock-code:{$prefix}"]);
        $last = StockItem::query()->where('code', 'like', "{$prefix}-%")->pluck('code')
            ->map(fn (string $code): int => (int) Str::after($code, '-'))->max() ?? 0;

        return self::code($product->name, $last + 1);
    }

    public static function code(string $name, int $number): string
    {
        return sprintf('%s-%04d', self::codePrefix($name), $number);
    }
}
