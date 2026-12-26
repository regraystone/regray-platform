<?php

namespace App\Http\Presenters;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\StockState;
use App\Models\Inquiry;
use App\Models\InquiryItem;
use App\Models\InquiryProject;
use App\Models\Preorder;
use App\Models\ProjectSupply;
use App\Models\QuotationItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Services\MaterialReleaseService;
use App\Services\PrivateFiles;
use App\Services\StockService;
use App\Support\LocalTime;
use App\Support\StockLevels;
use Illuminate\Support\Collection;

/**
 * Supply Operations' pages: an order's materials and how far they are
 * released, the inventory, the preorders, and the returns of a cancelled order.
 */
class SupplyPresenter
{
    public const array LOAD = [...MaterialReleaseService::LOAD, 'jobOrder.file', 'projects.supplies.addedBy'];

    /** @return array<string, mixed> */
    public static function row(Inquiry $inquiry, bool $returns = false): array
    {
        $lines = MaterialReleaseService::lines($inquiry);
        $released = MaterialReleaseService::suppliesReleased($inquiry);
        $supplies = $inquiry->projects->flatMap(fn (InquiryProject $project): Collection => $project->neededSupplies());
        $done = $lines->filter(fn (array $row): bool => self::isDone($row))->count()
            + $supplies->filter(fn (ProjectSupply $supply): bool => (float) $supply->quantity - ($released[$supply->id] ?? 0) <= 0.001)->count();
        $total = $lines->count() + $supplies->count();
        $atRelease = in_array($inquiry->status, [InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing], true);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'job_order' => $inquiry->jobOrder?->number,
            'state' => match (true) {
                $returns => ['label' => 'Returns to check', 'tone' => 'amber'],
                ! $atRelease && $done < $total => ['label' => 'More supplies', 'tone' => 'amber'],
                $done === $total && $total > 0 => ['label' => 'All released', 'tone' => 'green'],
                $inquiry->status === InquiryStatus::Sourcing => ['label' => "{$done} of {$total} ready, waiting on preorders", 'tone' => 'violet'],
                $done === 0 => ['label' => 'Not started', 'tone' => 'slate'],
                default => ['label' => "{$done} of {$total} released", 'tone' => 'blue'],
            },
            'url' => $returns ? route('supply.returns.show', $inquiry, absolute: false) : route('supply.releases.show', $inquiry, absolute: false),
            'action' => $returns ? 'Check returns' : ($done === 0 && $atRelease ? 'Start' : 'Open'),
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Inquiry $inquiry): array
    {
        $lines = MaterialReleaseService::lines($inquiry);
        $releasedSupplies = MaterialReleaseService::suppliesReleased($inquiry);
        $supplies = $inquiry->projects->flatMap(fn (InquiryProject $project): Collection => $project->neededSupplies());
        $itemIds = $lines->map(fn (array $row): int => $row['item']->id)->all();
        $held = collect(StockLevels::forInquiryItems($itemIds));
        $stock = StockItem::query()->with(['product', 'finish', 'location'])->whereKey($held->pluck('stock_item_id'))->get()->keyBy('id');
        $releases = StockMovement::query()->with('user')->where('type', StockMovementType::Released)->whereIn('inquiry_item_id', $itemIds)
            ->orderBy('moved_at')->get()->groupBy(fn (StockMovement $movement): string => $movement->inquiry_item_id.':'.$movement->stock_item_id);
        $inStock = self::suppliesInStock($supplies->pluck('product_id')->unique()->values()->all());
        $outstanding = MaterialReleaseService::outstanding($inquiry);
        $done = $lines->filter(fn (array $row): bool => self::isDone($row))->count()
            + $supplies->filter(fn (ProjectSupply $supply): bool => (float) $supply->quantity - ($releasedSupplies[$supply->id] ?? 0) <= 0.001)->count();

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'target_date' => $inquiry->target_date?->format('M j, Y'),
            'job_order' => $inquiry->jobOrder === null ? null : [
                'number' => $inquiry->jobOrder->number,
                'file' => $inquiry->jobOrder->file === null ? null : JobOrderPresenter::file($inquiry->jobOrder->file),
            ],
            'blocker' => MaterialReleaseService::blocker($inquiry),
            'outstanding' => $outstanding,
            'can_confirm' => $inquiry->status === InquiryStatus::PreparingMaterials && $outstanding === [],
            'progress' => ['done' => $done, 'total' => $lines->count() + $supplies->count()],
            'projects' => $inquiry->projects->map(fn (InquiryProject $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'service' => $project->service->name,
                'lines' => $lines->where('project.id', $project->id)
                    ->map(fn (array $row): array => self::line($row, $held->where('inquiry_item_id', $row['item']->id), $stock, $releases))->values()->all(),
                // One removed from the list stays here until all of it is back.
                'supplies' => $project->supplies->filter(fn (ProjectSupply $supply): bool => $supply->isNeeded() || ($releasedSupplies[$supply->id] ?? 0) > 0)->map(fn (ProjectSupply $supply): array => [
                    'id' => $supply->id,
                    'name' => $supply->product->name,
                    'need' => StockItem::number((float) $supply->quantity),
                    'released' => StockItem::number($releasedSupplies[$supply->id] ?? 0),
                    'left' => round(max(0, (float) $supply->quantity - ($releasedSupplies[$supply->id] ?? 0)), 2),
                    'extra' => round(max(0, ($releasedSupplies[$supply->id] ?? 0) - (float) $supply->quantity), 2),
                    'out' => round($releasedSupplies[$supply->id] ?? 0, 2),
                    'in_stock' => round($inStock[$supply->product_id] ?? 0, 2),
                    'added_by' => $supply->addedBy->name,
                    'added' => LocalTime::shortDay($supply->created_at),
                ])->values()->all(),
            ])->filter(fn (array $project): bool => $project['lines'] !== [] || $project['supplies'] !== [])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>  $held
     * @param  Collection<int, StockItem>  $stock
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, StockMovement>>  $releases
     * @param  array{item: InquiryItem, line: QuotationItem, project: InquiryProject, kind: string, need: float, reserved: float, released: float, waiting: Collection<int, Preorder>}  $row
     * @return array<string, mixed>
     */
    private static function line(array $row, Collection $held, Collection $stock, Collection $releases): array
    {
        $item = $row['item'];
        $line = $row['line'];
        $left = round(max(0, $row['need'] - $row['released']), 2);
        $mine = $held->where('reserved', '>', 0)->pluck('stock_item_id')->all();
        $candidates = $row['kind'] === 'furniture' || $row['waiting']->isNotEmpty() && $left > 0 && $mine === []
            ? collect()
            : StockService::candidates($item, $line);
        $options = StockItem::query()->with(['finish', 'location', 'product'])
            ->whereKey([...$candidates->keys()->all(), ...$mine])->get()
            ->sortBy(fn (StockItem $one): string => (in_array($one->id, $mine, true) ? '0' : '1').($one->code ?? ''))->values();
        $quantity = QuotationPresenter::input($line->quantity).' '.$line->unit->value;

        return [
            'item_id' => $item->id,
            'name' => $item->product->name,
            'details' => $item->details(),
            'kind' => $row['kind'],
            'need' => match ($row['kind']) {
                'slab' => StockItem::number($row['need']).' '.str('slab')->plural((int) $row['need']).", {$quantity}",
                'furniture' => $quantity.($item->product->brand === null ? '' : ", from {$item->product->brand->name}"),
                default => $quantity,
            },
            'unit' => $line->unit->value,
            'left' => $left,
            'state' => match (true) {
                self::isDone($row) => ['label' => $row['kind'] === 'furniture' ? 'Arrived' : 'Released', 'tone' => 'green'],
                $row['waiting']->isNotEmpty() => ['label' => 'Preorder', 'tone' => 'violet'],
                $row['released'] > 0 => ['label' => StockItem::number($row['released']).' of '.StockItem::number($row['need']).' released', 'tone' => 'blue'],
                $options->isEmpty() => ['label' => 'Not in stock', 'tone' => 'rose'],
                default => ['label' => 'To pick', 'tone' => 'amber'],
            },
            'released' => $held->where('released', '>', 0)->map(function (array $one) use ($stock, $releases, $item): array {
                $slab = $stock[$one['stock_item_id']];
                $last = $releases->get($item->id.':'.$slab->id)?->last();

                return [
                    'stock_item_id' => $slab->id,
                    'label' => $slab->code ?? $slab->product->name,
                    'amount' => $slab->isSlab() ? null : StockItem::number($one['released']).($slab->unit === null ? '' : " {$slab->unit->value}"),
                    'location' => $slab->location?->name,
                    'by' => $last?->user?->name,
                    'when' => $last === null ? null : LocalTime::shortDay($last->moved_at).', '.LocalTime::clock($last->moved_at),
                    'max' => round($one['released'], 2),
                ];
            })->values()->all(),
            'options' => $options->map(fn (StockItem $one): array => [
                'id' => $one->id,
                'label' => $one->code ?? implode(', ', array_filter([$one->finish?->name, $one->location?->name])) ?: $one->product->name,
                'size' => $one->size(),
                'finish' => $one->finish?->name,
                'location' => $one->location?->name,
                'held' => in_array($one->id, $mine, true),
                'available' => round(($candidates[$one->id] ?? 0) + (float) $held->where('stock_item_id', $one->id)->sum('reserved'), 2),
            ])->all(),
            'preorders' => $row['waiting']->map(fn (Preorder $preorder): array => self::preorderBrief($preorder))->values()->all(),
        ];
    }

    /** @param  array{kind: string, need: float, released: float, waiting: Collection<int, Preorder>}  $row */
    private static function isDone(array $row): bool
    {
        return $row['kind'] === 'furniture' ? $row['waiting']->isEmpty() : $row['need'] - $row['released'] <= 0.001;
    }

    /** @return array<string, mixed> */
    public static function preorderBrief(Preorder $preorder): array
    {
        return [
            'id' => $preorder->id,
            'expected' => $preorder->expected_at?->format('M j, Y'),
            'expected_value' => $preorder->expected_at?->format('Y-m-d'),
            'late' => $preorder->isLate(),
            'ordered' => $preorder->ordered_at !== null,
        ];
    }

    /**
     * A preorder in the Preorders list, with what its arrival form needs.
     *
     * @return array<string, mixed>
     */
    public static function preorder(Preorder $preorder, MaterialReleaseService $release): array
    {
        $item = $preorder->inquiryItem;
        $inquiry = $item->project->inquiry;
        $kind = match (true) {
            $item->product->type === ProductType::Furniture => 'furniture',
            StockItem::isSlabProduct($item->product) => 'slab',
            default => 'quantity',
        };
        $size = $item->sizeInMetres();

        return [
            ...self::preorderBrief($preorder),
            'name' => $release->preorderName($preorder),
            'product' => $item->product->name,
            'details' => $item->details(),
            'kind' => $kind,
            'reference' => $inquiry->reference,
            'project' => $item->project->name,
            'client' => $inquiry->client->full_name,
            'arrived' => $preorder->arrived_at === null ? null : LocalTime::shortDay($preorder->arrived_at),
            'ordered_on' => $preorder->ordered_at === null ? null : LocalTime::shortDay($preorder->ordered_at),
            'width' => $size === null ? '' : StockItem::number($size['width']),
            'length' => $size === null ? '' : StockItem::number($size['length']),
            'thickness' => $item->thicknessMm() === null ? '' : StockItem::number($item->thicknessMm()),
            'url' => MaterialReleaseService::reached($inquiry)
                ? route('supply.releases.show', $inquiry, absolute: false)
                : route('supply.inquiries.show', $inquiry, absolute: false),
        ];
    }

    /**
     * A slab, or a row of other stone or a supply, with its levels and latest movements.
     *
     * @param  Collection<int, StockMovement>  $movements
     * @return array<string, mixed>
     */
    public static function stock(StockItem $item, Collection $movements): array
    {
        $levels = [
            'available' => (float) $item->getAttribute('available'),
            'reserved' => (float) $item->getAttribute('reserved'),
            'released' => (float) $item->getAttribute('released'),
            'damaged' => (float) $item->getAttribute('damaged'),
        ];
        $state = match (true) {
            $levels['available'] > 0 => StockState::Available,
            $levels['reserved'] > 0 => StockState::Reserved,
            $levels['released'] > 0 => StockState::Released,
            $levels['damaged'] > 0 => StockState::Damaged,
            default => null,
        };
        $level = $item->variant?->low_stock_level;
        $unit = $item->unit?->value;

        return [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->product->name,
            'product_id' => $item->product_id,
            'type' => $item->product->stone?->stoneType->name,
            'size' => $item->size(),
            'finish' => $item->finish?->name,
            'location' => $item->location?->name,
            'unit' => $unit,
            'photo' => $item->photo === null ? null : PrivateFiles::present($item->photo)['url'],
            'is_slab' => $item->isSlab(),
            'state' => $item->isSlab()
                ? ($state === null ? ['label' => 'Counted out', 'tone' => 'slate'] : ['label' => $state->label(), 'tone' => $state->tone()])
                : ($level !== null && $levels['available'] <= $level ? ['label' => 'Low stock', 'tone' => 'amber'] : ['label' => $levels['available'] > 0 ? 'Available' : 'None left', 'tone' => $levels['available'] > 0 ? 'green' : 'rose']),
            'available' => round($levels['available'], 2),
            'reserved' => round($levels['reserved'], 2),
            'released' => round($levels['released'], 2),
            'damaged' => round($levels['damaged'], 2),
            'low_level' => $level,
            'held_for' => $movements->first(fn (StockMovement $movement): bool => $movement->inquiryItem !== null)?->inquiryItem?->project->inquiry->reference,
            'movements' => $movements->take(12)->map(fn (StockMovement $movement): array => self::movement($movement))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function movement(StockMovement $movement): array
    {
        $item = $movement->stockItem;
        $quantity = (float) $movement->quantity;
        $label = match ($movement->type) {
            StockMovementType::Reserved => $quantity < 0 ? 'Let go' : 'Reserved',
            default => $movement->type->label(),
        };
        $reference = $movement->inquiryItem?->project->inquiry->reference ?? $movement->projectSupply?->project->inquiry->reference;

        return [
            'id' => $movement->id,
            'type' => $label,
            'stock' => $item->code !== null ? "{$item->code}, {$item->product->name}" : $item->product->name,
            'quantity' => ($movement->type === StockMovementType::Adjusted && $quantity > 0 ? '+' : '').StockItem::number($quantity).($item->unit === null ? '' : " {$item->unit->value}"),
            'reason' => $movement->reason,
            'reference' => $reference,
            'by' => $movement->user?->name,
            'when' => LocalTime::shortDay($movement->moved_at).', '.LocalTime::clock($movement->moved_at),
        ];
    }

    /**
     * What came out to a cancelled order and can be checked back in.
     *
     * @return array<string, mixed>
     */
    public static function returns(Inquiry $inquiry): array
    {
        $items = $inquiry->projects->flatMap->items->keyBy('id');
        $out = collect(StockLevels::forInquiryItems($items->keys()->all()))->where('released', '>', 0);
        $stock = StockItem::query()->with(['product', 'location'])->whereKey($out->pluck('stock_item_id'))->get()->keyBy('id');
        $last = StockMovement::query()->where('type', StockMovementType::Released)->whereIn('inquiry_item_id', $items->keys())
            ->get()->keyBy(fn (StockMovement $movement): string => $movement->inquiry_item_id.':'.$movement->stock_item_id);
        $supplies = MaterialReleaseService::suppliesReleased($inquiry);
        $refund = MaterialReleaseService::refundOf($inquiry);

        return [
            'reference' => $inquiry->reference,
            'title' => $inquiry->title(),
            'client' => $inquiry->client->full_name,
            'status' => InquiryPresenter::status($inquiry),
            'waiting' => MaterialReleaseService::returnsWaiting($inquiry),
            'refund_paid' => $refund?->isPaid() ?? false,
            'reason' => $refund?->reason,
            'stone' => $out->map(function (array $row) use ($inquiry, $items, $stock, $last): array {
                $item = $items[$row['inquiry_item_id']];
                $slab = $stock[$row['stock_item_id']];
                $released = $last->get($row['inquiry_item_id'].':'.$row['stock_item_id']);

                return [
                    'key' => $row['inquiry_item_id'].':'.$row['stock_item_id'],
                    'inquiry_item_id' => $row['inquiry_item_id'],
                    'stock_item_id' => $row['stock_item_id'],
                    'name' => $slab->product->name.($slab->code === null ? '' : ", {$slab->code}"),
                    'project' => $inquiry->projects->firstWhere('id', $item->inquiry_project_id)?->name,
                    'released' => $released === null ? null : LocalTime::shortDay($released->moved_at),
                    'is_slab' => $slab->isSlab(),
                    'max' => round($row['released'], 2),
                    'unit' => $slab->unit?->value,
                    'location' => $slab->location?->name,
                ];
            })->values()->all(),
            'supplies' => $inquiry->projects->flatMap->supplies->filter(fn (ProjectSupply $supply): bool => ($supplies[$supply->id] ?? 0) > 0)
                ->map(fn (ProjectSupply $supply): array => [
                    'id' => $supply->id,
                    'name' => $supply->product->name,
                    'project' => $inquiry->projects->firstWhere('id', $supply->inquiry_project_id)?->name,
                    'max' => round($supplies[$supply->id] ?? 0, 2),
                ])->values()->all(),
        ];
    }

    /**
     * What is available of each supply, across its rows.
     *
     * @param  array<int, int>  $products
     * @return array<int, float>
     */
    public static function suppliesInStock(array $products): array
    {
        if ($products === []) {
            return [];
        }

        return StockLevels::items()->whereIn('stock_items.product_id', $products)->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rows): float => (float) $rows->sum(fn (StockItem $row): float => (float) $row->getAttribute('available')))
            ->all();
    }
}
