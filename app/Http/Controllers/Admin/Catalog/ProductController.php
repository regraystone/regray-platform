<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Enums\ProductType;
use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Http\Requests\Admin\Catalog\ProductRequest;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Size;
use App\Models\StockItem;
use App\Models\Thickness;
use App\Services\Catalog\ProductCatalog;
use App\Support\Paging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All products: the stones and furniture on the website. Supplies are kept by Supply Operations. */
class ProductController extends CatalogController
{
    /** What a row and its drawer need. */
    public const array WITH = ['brand', 'images.file', 'stone.stoneType', 'furniture.furnitureType', 'variants.size', 'variants.thickness'];

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $kind = ProductType::tryFrom($request->string('kind')->toString());
        $kind = $kind === ProductType::Supply ? null : $kind;
        $brand = $request->integer('brand') ?: null;
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? (string) $request->query('status') : null;

        $rows = Paging::of(self::catalog()->where('needs_check', false)
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($kind !== null, fn (Builder $query) => $query->where('type', $kind))
            ->when($brand !== null, fn (Builder $query) => $query->where('brand_id', $brand))
            ->when($status !== null, fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->with(self::WITH)
            ->orderBy('name'));

        return Inertia::render('admin/catalog/products', [
            'filters' => ['q' => $search, 'kind' => $kind?->value, 'brand' => $brand === null ? null : (string) $brand, 'status' => $status],
            'paging' => Paging::present($rows),
            'products' => $rows->getCollection()->map(self::row(...))->values(),
            'checks' => self::catalog()->where('needs_check', true)->count(),
            'choices' => self::choices(),
        ]);
    }

    public function store(ProductRequest $request, ProductCatalog $products): RedirectResponse
    {
        $thumbnail = $request->upload('thumbnail');
        abort_if($thumbnail === null, 422);
        $product = $products->create($request->by(), $request->kind(), $request->validated(), $thumbnail, $request->newGallery());

        return self::done("{$product->name} added.");
    }

    public function update(ProductRequest $request, Product $product, ProductCatalog $products): RedirectResponse
    {
        self::abortUnlessListed($product);
        $products->update($product, $request->by(), $request->validated(), $request->upload('thumbnail'), $request->newGallery());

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
     * The stones and furniture still on the page.
     *
     * @return Builder<Product>
     */
    public static function catalog(): Builder
    {
        return Product::query()->whereNull('archived_at')->whereIn('type', [ProductType::Stone, ProductType::Furniture]);
    }

    /** @return array<string, mixed> A product's row, and what its drawer starts with. */
    public static function row(Product $product): array
    {
        $stone = $product->stone;
        $furniture = $product->furniture;
        $used = ProductPrice::query()->whereIn('product_variant_id', $product->variants->modelKeys())->pluck('product_variant_id')
            ->merge(StockItem::query()->whereIn('product_variant_id', $product->variants->modelKeys())->pluck('product_variant_id'));
        $sizes = $product->variants->count();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'kind' => $product->type->value,
            'brand' => $product->brand?->name,
            'type' => $stone?->stoneType->name ?? $furniture?->furnitureType->name,
            'details' => $stone !== null
                ? collect([$stone->origin, $sizes > 0 ? $sizes.' '.($sizes === 1 ? 'size' : 'sizes') : $stone->size_note])->filter()->implode(' · ')
                : ($furniture?->is_finished ? 'Returned piece' : 'Made by Regray'),
            'active' => $product->is_active,
            'needs_check' => $product->needs_check,
            'thumbnail' => $product->images->first()?->file->url(),
            'gallery' => $product->images->skip(1)->map(fn (ProductImage $image): array => ['id' => $image->id, 'url' => $image->file->url()])->values()->all(),
            'values' => [
                'kind' => $product->type->value,
                'name' => $product->name,
                'brand_id' => (string) $product->brand_id,
                'description' => (string) $product->description,
                'stone_type_id' => (string) $stone?->stone_type_id,
                'origin' => (string) $stone?->origin,
                'size_note' => (string) $stone?->size_note,
                'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'size_id' => (string) $variant->size_id,
                    'thickness_id' => (string) $variant->thickness_id,
                    'used' => $used->contains($variant->id),
                ])->all(),
                'furniture_type_id' => (string) $furniture?->furniture_type_id,
                'table_shape_option_id' => (string) $furniture?->table_shape_option_id,
                'table_base_design_option_id' => (string) $furniture?->table_base_design_option_id,
                'is_active' => $product->is_active,
            ],
        ];
    }

    /** @return array<string, list<array{value: string, label: string}>> The lists the drawer and the filters pick from. */
    public static function choices(): array
    {
        return [
            'brands' => array_values(Brand::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Brand $brand): array => ['value' => (string) $brand->id, 'label' => $brand->name])->all()),
            'sizes' => array_values(Size::query()->orderBy('unit')->orderBy('width')->orderBy('length')->get()
                ->map(fn (Size $size): array => ['value' => (string) $size->id, 'label' => $size->label()])->all()),
            'thicknesses' => array_values(Thickness::query()->orderBy('unit')->orderBy('value')->get()
                ->map(fn (Thickness $thickness): array => ['value' => (string) $thickness->id, 'label' => $thickness->label()])->all()),
            ...ProductCatalog::choices(),
        ];
    }

    private static function abortUnlessListed(Product $product): void
    {
        abort_if($product->archived_at !== null || $product->type === ProductType::Supply, 404);
    }
}
