<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Catalog\Offered;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ProductRequest;
use App\Models\Brand;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\ServicePrice;
use App\Models\Size;
use App\Models\StockItem;
use App\Models\StoneType;
use App\Models\Thickness;
use App\Queries\ArchivedBy;
use App\Queries\InventoryList;
use App\Services\Catalog\ProductCatalog;
use App\Services\PriceList;
use App\Support\LocalTime;
use App\Support\Paging;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Administrator's inventory: every stone, piece of furniture and material,
 * with its stock. Stock and materials are changed through Supply's own routes.
 */
class ProductController extends CatalogController
{
    /** What a row and its drawer need. */
    private const array WITH = ['brand', 'images.file', 'stone.stoneType', 'furniture.furnitureType', 'variants.size', 'variants.thickness', 'variants.prices'];

    public function index(Request $request, InventoryList $inventory): Response
    {
        $search = trim($request->string('q')->toString());
        $kind = ProductType::tryFrom($request->string('kind')->toString());
        $brand = $request->integer('brand') ?: null;
        $status = in_array($request->query('status'), ['active', 'inactive', 'low', 'archived'], true) ? (string) $request->query('status') : null;

        $rows = Paging::of(Product::query()->whereNull('archived_at', not: $status === 'archived')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($kind !== null, fn (Builder $query) => $query->where('type', $kind))
            ->when($brand !== null, fn (Builder $query) => $query->where('brand_id', $brand))
            ->when($status === 'low', fn (Builder $query) => $query->whereIn('id', StockLevels::low()->pluck('product_id')))
            ->when(in_array($status, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->with(self::WITH)
            ->orderBy('name')->orderBy('id'));
        $ids = $rows->getCollection()->modelKeys();
        $stock = $inventory->products($ids);
        $used = ProductCatalog::usage($ids);
        $archivedBy = ArchivedBy::names(Product::class, $rows->getCollection());
        $canStock = $request->user()?->can(Permission::InventoryManage->value) ?? false;

        return Inertia::render('admin/catalog/products', [
            'filters' => ['q' => $search, 'kind' => $kind?->value, 'brand' => $brand === null ? null : (string) $brand, 'status' => $status],
            'paging' => Paging::present($rows),
            'products' => $rows->getCollection()->map(fn (Product $product): array => [
                ...self::row($product, $stock->get($product->id), $canStock),
                'busy' => $used->get($product->id),
                'archived_by' => $archivedBy->get($product->id),
            ])->values(),
            'choices' => self::choices(),
            'can_stock' => $canStock,
            // It names clients and their orders, so only someone who manages the stock gets it.
            'stock_choices' => fn (): ?array => $canStock ? $inventory->choices() : null,
        ]);
    }

    public function update(ProductRequest $request, Product $product, ProductCatalog $products): RedirectResponse
    {
        self::abortUnlessListed($product);
        $products->update($product, $request->by(), $request->validated());

        return self::done("{$request->validated('name')} saved.");
    }

    public function switch(CatalogActionRequest $request, Product $product, ProductCatalog $products): RedirectResponse
    {
        self::abortUnlessListed($product);
        $on = $request->boolean('on');
        $products->switch($product, $request->by(), $on);

        return self::done($on ? "{$product->name} is on the website." : "{$product->name} is hidden from the website.");
    }

    public function archive(CatalogActionRequest $request, Product $product, ProductCatalog $products): RedirectResponse
    {
        self::abortUnlessListed($product);
        $products->archive($product, $request->by());

        return self::done("{$product->name} archived.");
    }

    /**
     * The stones and furniture that are not archived.
     *
     * @return Builder<Product>
     */
    public static function catalog(): Builder
    {
        return Product::query()->whereNull('archived_at')->whereIn('type', [ProductType::Stone, ProductType::Furniture]);
    }

    /**
     * A product's row, and what its windows show. A material has only its stock.
     *
     * @param  array<string, mixed>|null  $stock  Its row on Supply's Inventory page.
     * @return array<string, mixed>
     */
    private static function row(Product $product, ?array $stock, bool $canStock): array
    {
        $stone = $product->stone;
        $furniture = $product->furniture;
        $prices = $product->variants->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => PriceList::current($variant->prices)]);
        // Furniture's only row holds its price, not a size.
        $sizes = $stone === null ? collect() : $product->variants;
        $price = $stone === null ? $prices->first() : null;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'kind' => $product->type->value,
            'kind_label' => $product->type === ProductType::Supply ? 'Material' : ucfirst($product->type->value),
            'detail' => $stone?->stoneType->name ?? $furniture?->furnitureType->name,
            'origin' => $stone?->origin,
            'stock_label' => self::stockText($product->type, $stock['pieces'] ?? []),
            'stock' => $canStock ? $stock : null,
            'brand' => $product->brand?->name,
            'price' => self::priceText($prices->filter()),
            'prices' => self::priceFacts($product, $prices->filter()),
            'price_history' => self::priceHistory($product),
            'active' => $product->is_active,
            'archived' => $product->archived_at === null ? null : LocalTime::from($product->archived_at)->format('M j, Y'),
            'thumbnail' => $product->images->first()?->file->url(),
            'photos' => $product->images->unique('file_id')->map(fn (ProductImage $image): array => ['id' => $image->file_id, 'url' => $image->file->url()])->values()->all(),
            'values' => $product->type === ProductType::Supply ? null : [
                'name' => $product->name,
                'brand_id' => (string) $product->brand_id,
                'description' => (string) $product->description,
                'stone_type_id' => (string) $stone?->stone_type_id,
                'origin' => (string) $stone?->origin,
                'size_note' => (string) $stone?->size_note,
                'variants' => $sizes->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'size_id' => (string) $variant->size_id,
                    'thickness_id' => (string) $variant->thickness_id,
                    'price' => (string) $prices[$variant->id]?->price,
                    'unit' => ($prices[$variant->id]->unit ?? QuotationUnit::SquareMetre)->value,
                ])->all(),
                'price' => (string) $price?->price,
                'unit' => ($price->unit ?? QuotationUnit::Piece)->value,
                'furniture_type_id' => (string) $furniture?->furniture_type_id,
                'table_shape_option_id' => (string) $furniture?->table_shape_option_id,
                'table_base_design_option_id' => (string) $furniture?->table_base_design_option_id,
            ],
        ];
    }

    /** @return array<string, list<array{value: string, label: string, off?: bool}>> The lists the windows and the filters pick from. */
    private static function choices(): array
    {
        return [
            'brands' => Offered::options(Brand::query()->orderBy('sort_order')->orderBy('name'), fn (Brand $brand): string => $brand->name),
            'stone_types' => Offered::options(StoneType::query()->orderBy('sort_order')->orderBy('name'), fn (StoneType $type): string => $type->name),
            'furniture_types' => Offered::options(FurnitureType::query()->orderBy('sort_order')->orderBy('name'), fn (FurnitureType $type): string => $type->name),
            'sizes' => Offered::options(Size::query()->orderBy('unit')->orderBy('width')->orderBy('length'), fn (Size $size): string => $size->label()),
            'thicknesses' => Offered::options(Thickness::query()->orderBy('unit')->orderBy('value'), fn (Thickness $thickness): string => $thickness->label()),
            'units' => PriceList::units(),
            ...ProductCatalog::choices(),
        ];
    }

    /**
     * What is on the shelf: "3 slabs", "1 piece", "24" of a material, or "None".
     *
     * @param  list<array<string, mixed>>  $pieces
     */
    private static function stockText(ProductType $type, array $pieces): string
    {
        $here = collect($pieces)->where('on_hand', '>', 0);

        return $here->groupBy(fn (array $piece): string => (string) $piece['unit'])->map(function (Collection $some, string $unit) use ($type): string {
            $amount = StockItem::number((float) $some->sum('on_hand'));
            $word = match (true) {
                $unit !== '' => $unit,
                $type === ProductType::Supply => '',
                default => Str::plural($type === ProductType::Stone ? 'slab' : 'piece', (int) $amount),
            };

            return trim("{$amount} {$word}");
        })->implode(', ') ?: 'None';
    }

    /**
     * Its price, or "From" the lowest when its sizes differ.
     *
     * @param  Collection<int, ProductPrice|ServicePrice>  $prices
     */
    private static function priceText(Collection $prices): ?string
    {
        $texts = $prices->sortBy(fn (ProductPrice|ServicePrice $price): float => (float) $price->price)->map(PriceList::short(...))->unique();

        return $texts->count() > 1 ? "From {$texts->first()}" : $texts->first();
    }

    /**
     * Each size with its price, then since when the newest one counts.
     *
     * @param  Collection<int, ProductPrice|ServicePrice>  $prices  By the id of its size row.
     * @return list<array{string, string}>
     */
    private static function priceFacts(Product $product, Collection $prices): array
    {
        $facts = $product->variants->whereIn('id', $prices->keys())
            ->map(fn (ProductVariant $variant): array => [self::sizeText($variant), (string) PriceList::short($prices[$variant->id])])->values()->all();
        $since = $prices->map(fn (ProductPrice|ServicePrice $price): string => $price->effective_from->format('Y-m-d'))->max();

        return $since === null ? [] : [...$facts, ['Price since', Carbon::parse($since)->format('M j, Y')]];
    }

    /**
     * Its latest prices, as entries of its history.
     *
     * @return list<array{id: string, title: string, text: string, by: null, when: string, at: int}>
     */
    private static function priceHistory(Product $product): array
    {
        return array_values($product->variants->flatMap(fn (ProductVariant $variant) => $variant->prices->map(fn (ProductPrice $price): array => [
            'id' => "p{$price->id}",
            'title' => 'Price changed',
            'text' => ($variant->size_id === null ? '' : self::sizeText($variant).': ').PriceList::short($price).'.',
            'by' => null,
            'when' => $price->effective_from->format('M j, Y'),
            'at' => (int) $price->effective_from->getTimestamp(),
        ]))->sortByDesc('at')->take(50)->all());
    }

    private static function sizeText(ProductVariant $variant): string
    {
        return collect([$variant->size?->label(), $variant->thickness?->label()])->filter()->implode(', ') ?: 'Price';
    }

    private static function abortUnlessListed(Product $product): void
    {
        abort_if($product->archived_at !== null || $product->type === ProductType::Supply, 404);
    }
}
