<?php

namespace App\Queries;

use App\Enums\ProductType;
use App\Http\Presenters\InventoryPresenter;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Finish;
use App\Models\FurnitureType;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Services\StockService;
use App\Support\SlabSizes;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** The one table of the inventory, and what its forms offer. */
class InventoryList
{
    public const array SHOWS = ['all' => 'All items', 'stones' => 'Stones', 'furniture' => 'Furniture', 'materials' => 'Materials'];

    /** What a row reads of each piece in it. */
    private const array LOAD = [
        'product.stone.stoneType.finishes', 'product.furniture.furnitureType', 'product.brand', 'product.images.file', 'variant', 'finish', 'photos.file', 'returnedFrom',
        'movements.user', 'movements.inquiryItem.project.inquiry', 'movements.projectSupply.project.inquiry',
    ];

    /** The changes that show in a row's history beside its stock movements. */
    private const array EDITS = ['stock.updated', 'stone.updated', 'furniture.updated', 'supply.updated'];

    public function __construct(private readonly SupplyWork $work) {}

    /**
     * One row for the stones of the same product, size, thickness and finish,
     * with the ids of its pieces as `pieces`. A filter keeps a row when one of
     * its pieces matches.
     *
     * @param  array{show: string, search: string, type: string, state: string}  $filters
     * @return Builder<StockItem>
     */
    public function rows(array $filters): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($filters['search']), '%_\\').'%';
        $isLow = "bool_or(products.type = 'supply' and coalesce(levels.available, 0) <= product_variants.low_stock_level)";

        return StockItem::query()
            ->join('products', 'products.id', '=', 'stock_items.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'stock_items.product_variant_id')
            ->leftJoinSub(StockLevels::perItem(), 'levels', 'levels.stock_item_id', '=', 'stock_items.id')
            ->whereNull('stock_items.archived_at')
            ->when($filters['show'] !== 'all', fn (Builder $query) => $query->where('products.type', match ($filters['show']) {
                'furniture' => ProductType::Furniture,
                'materials' => ProductType::Supply,
                default => ProductType::Stone,
            }))
            ->when($filters['type'] !== '', fn (Builder $query) => $filters['show'] === 'furniture'
                ? $query->whereHas('product.furniture', fn (Builder $furniture) => $furniture->where('furniture_type_id', (int) $filters['type']))
                : $query->whereHas('product.stone', fn (Builder $stone) => $stone->where('stone_type_id', (int) $filters['type'])))
            ->groupBy('stock_items.product_id', 'products.name', 'stock_items.width', 'stock_items.length', 'stock_items.thickness', 'stock_items.finish_id', 'stock_items.unit')
            ->when($filters['search'] !== '', fn (Builder $query) => $query->havingRaw(
                "bool_or(lower(products.name) like ? or lower(coalesce(stock_items.label, '')) like ? or lower(coalesce(stock_items.code, '')) like ?)",
                [$like, $like, $like],
            ))
            ->when($filters['state'] !== '', fn (Builder $query) => $query->havingRaw(match ($filters['state']) {
                'low' => $isLow,
                'reserved' => 'bool_or(coalesce(levels.reserved, 0) > 0)',
                'released' => 'bool_or(coalesce(levels.released, 0) > 0)',
                'damaged' => 'bool_or(coalesce(levels.damaged, 0) > 0)',
                default => 'bool_or(coalesce(levels.available, 0) > 0)',
            }))
            ->selectRaw("min(stock_items.id) as id, string_agg(stock_items.id::text, ',') as pieces")
            ->orderBy('products.name')->orderByRaw('min(stock_items.code)')->orderByRaw('min(stock_items.id)');
    }

    /**
     * One row for each of these products, with all its pieces, by product id.
     *
     * @param  array<int, int>  $products
     * @return Collection<int, array<string, mixed>>
     */
    public function products(array $products): Collection
    {
        $rows = StockItem::query()->whereNull('archived_at')->whereIn('product_id', $products)->groupBy('product_id')
            ->selectRaw("string_agg(id::text, ',') as pieces")->get();

        return Collection::make($this->pieces($rows))->map(fn (array $row): array => InventoryPresenter::row($row['pieces'], $row['edits']))->keyBy('product_id');
    }

    /**
     * The pieces of these rows with all they show, in the order of the rows.
     *
     * @param  Collection<int, StockItem>  $rows
     * @return list<array{pieces: Collection<int, StockItem>, edits: Collection<int, AuditLog>}>
     */
    public function pieces(Collection $rows): array
    {
        $groups = $rows->map(fn (StockItem $row): array => array_map('intval', explode(',', (string) $row->getAttribute('pieces'))));
        // A material collects movements for years, so a piece shows its latest.
        $items = StockLevels::items()->whereKey($groups->flatten()->all())
            ->with(['movements' => fn (HasMany $movements) => $movements->limit(30), ...self::LOAD])
            ->orderBy('stock_items.code')->orderBy('stock_items.id')->get();
        $edits = $this->edits($items);

        return array_values($groups->map(fn (array $ids): array => [
            'pieces' => Collection::make($pieces = $items->whereIn('id', $ids)->values()->all()),
            'edits' => $edits->filter(fn (AuditLog $log): bool => $log->subject_type === (new StockItem)->getMorphClass()
                ? in_array($log->subject_id, $ids, true)
                : $log->subject_id === $pieces[0]->product_id)->values(),
        ])->all());
    }

    /**
     * @param  EloquentCollection<int, StockItem>  $items
     * @return Collection<int, AuditLog>
     */
    private function edits(EloquentCollection $items): Collection
    {
        return Collection::make(AuditLog::query()->with(['user', 'values', 'subject'])->whereIn('event', self::EDITS)
            ->where(fn (Builder $any) => $any
                ->where(fn (Builder $piece) => $piece->where('subject_type', (new StockItem)->getMorphClass())->whereIn('subject_id', $items->modelKeys()))
                ->orWhere(fn (Builder $product) => $product->where('subject_type', (new Product)->getMorphClass())->where('event', '!=', 'stock.updated')
                    ->whereIn('subject_id', $items->pluck('product_id')->unique())))
            ->latest('created_at')->latest('id')->get()->all());
    }

    /**
     * What the Add windows offer.
     *
     * @return array<string, mixed>
     */
    public function choices(): array
    {
        $types = StoneType::query()->with('finishes')->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->get();
        $finishes = $types->mapWithKeys(fn (StoneType $type): array => [$type->id => self::finishes($type)])->all();
        $pieces = StockItem::query()->whereNotNull('label');
        $labels = (clone $pieces)->toBase()->selectRaw('product_id, lower(label) as label')->get()->groupBy('product_id');
        $codes = (clone $pieces)->toBase()->selectRaw("split_part(code, '-', 1) as prefix, max(split_part(code, '-', 2)::int) as last")->groupByRaw("split_part(code, '-', 1)")->pluck('last', 'prefix');

        return [
            'stones' => self::stones()->with('stone.stoneType')->orderBy('name')->get()->map(fn (Product $stone): array => [
                'value' => (string) $stone->id,
                'label' => $stone->is_active ? $stone->name : "{$stone->name} (Hidden)",
                'type' => $stone->stone->stoneType->name ?? '',
                'next_label' => StockItem::nextLabel($stone->name, array_values($labels->get($stone->id, collect())->pluck('label')->all())),
                'next_code' => StockService::code($stone->name, (int) $codes->get(StockService::codePrefix($stone->name)) + 1),
                'finishes' => $finishes[$stone->stone?->stone_type_id] ?? [],
            ])->all(),
            'stone_types' => $types->map(fn (StoneType $type): array => ['value' => (string) $type->id, 'label' => $type->name, 'finishes' => $finishes[$type->id]])->all(),
            ...SlabSizes::choices(),
            'brands' => self::options(Brand::query()->shown()->get()),
            'furniture_types' => self::options(FurnitureType::query()->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->get()),
            // shortcut: every order that reached the materials is listed, search on the server when there are hundreds.
            'returned_from' => $this->work->reached()->with('client')->latest('id')->get()
                ->map(fn (Inquiry $inquiry): array => ['value' => (string) $inquiry->id, 'label' => "{$inquiry->reference}, {$inquiry->client->full_name}"])->all(),
            'materials' => self::options(Product::query()->where('type', ProductType::Supply)->where('is_active', true)->orderBy('name')->get()),
        ];
    }

    /**
     * The finishes a stone of this type can have.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function finishes(StoneType $type): array
    {
        return self::options($type->finishes->filter(fn (Finish $finish): bool => $finish->is_active && ! $finish->is_advisory));
    }

    /**
     * The stones that can be added to, also when hidden from the website.
     *
     * @return Builder<Product>
     */
    public static function stones(): Builder
    {
        return Product::query()->where('type', ProductType::Stone)->whereNull('archived_at');
    }

    /**
     * @param  Collection<int, covariant Brand|Finish|FurnitureType|Product|StoneType>  $rows
     * @return list<array{value: string, label: string}>
     */
    public static function options(Collection $rows): array
    {
        return array_values($rows->map(fn (Brand|Finish|FurnitureType|Product|StoneType $row): array => ['value' => (string) $row->id, 'label' => $row->name])->all());
    }
}
