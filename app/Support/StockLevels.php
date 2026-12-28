<?php

namespace App\Support;

use App\Enums\StockMovementType;
use App\Models\Inquiry;
use App\Models\ProductVariant;
use App\Models\StockItem;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * How much stock is in each state, worked out from the movements, so it can
 * never disagree with them. See StockMovementType for what each one does.
 */
class StockLevels
{
    /** Stock that can be reserved or released. */
    public const string AVAILABLE = "coalesce(sum(case
        when m.type in ('received', 'adjusted', 'returned') then m.quantity
        when m.type = 'reserved' then -m.quantity
        when m.type = 'released' and m.project_supply_id is not null then -m.quantity
        when m.type = 'damaged' and m.inquiry_item_id is null and m.project_supply_id is null then -m.quantity
        else 0 end), 0)";

    /** Held for an inquiry item. */
    public const string RESERVED = "coalesce(sum(case
        when m.type = 'reserved' then m.quantity
        when m.type = 'released' and m.inquiry_item_id is not null then -m.quantity
        else 0 end), 0)";

    /** Handed to a project and still with it. */
    public const string RELEASED = "coalesce(sum(case
        when m.type = 'released' then m.quantity
        when m.type = 'returned' then -m.quantity
        when m.type = 'damaged' and (m.inquiry_item_id is not null or m.project_supply_id is not null) then -m.quantity
        else 0 end), 0)";

    public const string DAMAGED = "coalesce(sum(case when m.type = 'damaged' then m.quantity else 0 end), 0)";

    /** The levels of every stock item, to join on stock_items. */
    public static function perItem(): QueryBuilder
    {
        return DB::table('stock_movements as m')
            ->select('m.stock_item_id')
            ->selectRaw(self::AVAILABLE.' as available')
            ->selectRaw(self::RESERVED.' as reserved')
            ->selectRaw(self::RELEASED.' as released')
            ->selectRaw(self::DAMAGED.' as damaged')
            ->groupBy('m.stock_item_id');
    }

    /**
     * Stock items with their levels as available, reserved, released and damaged.
     *
     * @return Builder<StockItem>
     */
    public static function items(): Builder
    {
        return StockItem::query()
            ->leftJoinSub(self::perItem(), 'levels', 'levels.stock_item_id', '=', 'stock_items.id')
            ->select('stock_items.*')
            ->selectRaw('coalesce(levels.available, 0) as available, coalesce(levels.reserved, 0) as reserved, coalesce(levels.released, 0) as released, coalesce(levels.damaged, 0) as damaged');
    }

    /**
     * What is reserved and released for each inquiry item, per stock item.
     *
     * @param  array<int, int|string>  $inquiryItems
     * @return array<int, array{inquiry_item_id: int, stock_item_id: int, reserved: float, released: float}>
     */
    public static function forInquiryItems(array $inquiryItems): array
    {
        if ($inquiryItems === []) {
            return [];
        }

        return DB::table('stock_movements as m')
            ->whereIn('m.inquiry_item_id', $inquiryItems)
            ->select('m.inquiry_item_id', 'm.stock_item_id')
            ->selectRaw(self::RESERVED.' as reserved')
            ->selectRaw(self::RELEASED.' as released')
            ->groupBy('m.inquiry_item_id', 'm.stock_item_id')
            ->get()
            ->map(fn (object $row): array => [
                'inquiry_item_id' => (int) $row->inquiry_item_id,
                'stock_item_id' => (int) $row->stock_item_id,
                'reserved' => (float) $row->reserved,
                'released' => (float) $row->released,
            ])
            ->filter(fn (array $row): bool => $row['reserved'] > 0 || $row['released'] > 0)
            ->values()
            ->all();
    }

    /**
     * The inquiry items that ever held or got these stock items.
     *
     * @param  array<int, int>  $items
     * @return list<int>
     */
    public static function holdersOf(array $items): array
    {
        return array_values(DB::table('stock_movements')->whereIn('stock_item_id', $items)->whereNotNull('inquiry_item_id')
            ->distinct()->pluck('inquiry_item_id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * What is released to each project supply, per stock item.
     *
     * @param  array<int, int|string>  $supplies
     * @return array<int, array{project_supply_id: int, stock_item_id: int, released: float}>
     */
    public static function forSupplies(array $supplies): array
    {
        if ($supplies === []) {
            return [];
        }

        return DB::table('stock_movements as m')
            ->whereIn('m.project_supply_id', $supplies)
            ->select('m.project_supply_id', 'm.stock_item_id')
            ->selectRaw(self::RELEASED.' as released')
            ->groupBy('m.project_supply_id', 'm.stock_item_id')
            ->get()
            ->map(fn (object $row): array => [
                'project_supply_id' => (int) $row->project_supply_id,
                'stock_item_id' => (int) $row->stock_item_id,
                'released' => (float) $row->released,
            ])
            ->filter(fn (array $row): bool => $row['released'] > 0)
            ->values()
            ->all();
    }

    /**
     * What is available of each of these stock items.
     *
     * @param  array<int, int>  $items
     * @return array<int, float>
     */
    public static function available(array $items): array
    {
        if ($items === []) {
            return [];
        }

        return self::perItem()->whereIn('m.stock_item_id', $items)->orderBy('m.stock_item_id')->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->stock_item_id => (float) $row->available])
            ->all();
    }

    /** What is available of a catalog size, for its low-stock level. */
    public static function ofVariant(int $variant): float
    {
        return (float) DB::table('stock_movements as m')
            ->join('stock_items as s', 's.id', '=', 'm.stock_item_id')
            ->where('s.product_variant_id', $variant)
            ->selectRaw(self::AVAILABLE.' as available')
            ->value('available');
    }

    /**
     * The sizes and supplies at or below their low-stock level, each with
     * what is left as `left`.
     *
     * @return EloquentCollection<int, ProductVariant>
     */
    public static function low(): EloquentCollection
    {
        $left = DB::table('stock_movements as m')->join('stock_items as s', 's.id', '=', 'm.stock_item_id')
            ->whereNotNull('s.product_variant_id')->groupBy('s.product_variant_id')
            ->select('s.product_variant_id')->selectRaw(self::AVAILABLE.' as available')->pluck('available', 'product_variant_id');

        return ProductVariant::query()->with(['product', 'size', 'thickness'])->whereNotNull('low_stock_level')
            ->whereIn('id', StockItem::query()->whereNotNull('product_variant_id')->select('product_variant_id'))
            ->get()
            ->each(fn (ProductVariant $variant) => $variant->setAttribute('left', (float) ($left[$variant->id] ?? 0)))
            ->filter(fn (ProductVariant $variant): bool => (float) $variant->getAttribute('left') <= (int) $variant->low_stock_level)
            ->values();
    }

    /** Whether any stock was ever released to the inquiry's projects. */
    public static function everReleased(Inquiry $inquiry): bool
    {
        return StockMovement::query()->where('type', StockMovementType::Released)
            ->where(fn (Builder $query) => $query
                ->whereHas('inquiryItem.project', fn (Builder $project) => $project->where('inquiry_id', $inquiry->id))
                ->orWhereHas('projectSupply.project', fn (Builder $project) => $project->where('inquiry_id', $inquiry->id)))
            ->exists();
    }

    /** Whether any stock is still with the inquiry's projects. */
    public static function hasReleased(Inquiry $inquiry): bool
    {
        return (float) DB::table('stock_movements as m')
            ->leftJoin('inquiry_items as i', 'i.id', '=', 'm.inquiry_item_id')
            ->leftJoin('project_supplies as ps', 'ps.id', '=', 'm.project_supply_id')
            ->join('inquiry_projects as p', 'p.id', '=', DB::raw('coalesce(i.inquiry_project_id, ps.inquiry_project_id)'))
            ->where('p.inquiry_id', $inquiry->id)
            ->selectRaw(self::RELEASED.' as released')
            ->value('released') > 0;
    }

    /** Whether a piece of the product was ever added to the inventory. */
    public static function isCounted(int $product): bool
    {
        return StockItem::query()->where('product_id', $product)->whereNotNull('code')->exists();
    }

    /**
     * The inquiry items that ever held stone from when it was counted by its
     * unit. They go on in that unit; every other one gets pieces.
     *
     * @param  array<int, int|string>  $inquiryItems
     * @return list<int>
     */
    public static function countedByUnit(array $inquiryItems): array
    {
        return array_values(DB::table('stock_movements as m')->join('stock_items as s', 's.id', '=', 'm.stock_item_id')
            ->whereIn('m.inquiry_item_id', $inquiryItems)->whereNotNull('s.unit')
            ->distinct()->pluck('m.inquiry_item_id')->map(fn ($id): int => (int) $id)->all());
    }
}
