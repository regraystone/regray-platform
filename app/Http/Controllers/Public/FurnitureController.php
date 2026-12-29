<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSpec;
use App\Models\StoneType;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class FurnitureController extends Controller
{
    public function __invoke(Product $product): Response
    {
        abort_unless($product->is_active && ! $product->needs_check && $product->archived_at === null && $product->type === ProductType::Furniture, 404);

        $product->load('brand', 'images.file', 'specs', 'furniture.furnitureType');

        $type = $product->furniture->furnitureType;

        $stones = self::stoneLinks($product);

        $more = Product::query()
            ->shown()
            ->whereKeyNot($product->id)
            ->whereHas('furniture', fn ($query) => $query->whereBelongsTo($type))
            ->with(PublicCatalog::PRODUCT_CARD)
            ->take(4)
            ->get();

        return Inertia::render('public/furniture/show', [
            'furniture' => [
                'slug' => $product->slug,
                'name' => $product->name,
                'description' => $product->description,
                'type' => $type->name,
                'is_finished' => $product->furniture->is_finished,
                'brand' => $product->brand ? ['name' => $product->brand->name, 'url' => route('brands.show', $product->brand, false)] : null,
                'images' => $product->images->map(fn (ProductImage $image): string => $image->file->url()),
                'specs' => $product->specs->map(fn (ProductSpec $spec): array => [
                    'label' => $spec->label,
                    'value' => $spec->value,
                    'url' => $spec->label === 'Stone' ? $stones->get($spec->value) : null,
                ]),
            ],
            'more' => $more->map(PublicCatalog::product(...)),
        ]);
    }

    /**
     * A piece names the stone it is made of. Link a stone to its own page,
     * or a type of stone ("Patagonia Quartzite") to that part of the
     * maker's collection.
     *
     * @return Collection<string, string>
     */
    private static function stoneLinks(Product $product): Collection
    {
        $names = $product->specs->where('label', 'Stone')->pluck('value');

        $links = Product::query()
            ->shown()
            ->where('type', ProductType::Stone)
            ->whereIn('name', $names)
            ->get()
            ->mapWithKeys(fn (Product $stone): array => [$stone->name => route('stones.show', $stone, false)]);

        if ($product->brand) {
            $brandUrl = route('brands.show', $product->brand, false);

            StoneType::query()
                ->whereIn('name', $names->diff($links->keys()))
                ->pluck('name')
                ->each(function (string $type) use ($links, $brandUrl): void {
                    $links->put($type, $brandUrl.'?'.http_build_query(['category' => $type]).'#collection');
                });
        }

        return $links;
    }
}
