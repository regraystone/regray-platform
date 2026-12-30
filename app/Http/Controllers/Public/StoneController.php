<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Inertia\Inertia;
use Inertia\Response;

class StoneController extends Controller
{
    public function __invoke(Product $product): Response
    {
        abort_unless(Product::query()->shown()->where('type', ProductType::Stone)->whereKey($product->id)->exists(), 404);

        $product->load([
            'brand',
            'images.file',
            'variants.size',
            'variants.thickness',
            'stone.stoneType.finishes' => fn ($query) => $query->where('is_advisory', false)->where('is_active', true)->whereNull('archived_at'),
            'stone.stoneType.edgeProfiles' => fn ($query) => $query->where('is_advisory', false)->where('is_active', true)->whereNull('archived_at'),
            'stone.stoneType.applications' => fn ($query) => $query->where('is_active', true)->whereNull('archived_at'),
            'stone.stoneType.careTips' => fn ($query) => $query->where('is_active', true)->whereNull('archived_at'),
            'finishedProjects' => fn ($query) => $query->published()->with(PublicCatalog::PROJECT_CARD),
        ]);

        $stone = $product->stone;
        $type = $stone->stoneType;

        $more = Product::query()
            ->shown()
            ->whereKeyNot($product->id)
            ->whereHas('stone', fn ($query) => $query->whereBelongsTo($type))
            ->with(PublicCatalog::PRODUCT_CARD)
            ->take(4)
            ->get();

        return Inertia::render('public/stones/show', [
            'stone' => [
                'slug' => $product->slug,
                'name' => $product->name,
                'description' => $product->description ?? $type->description,
                'brand' => $product->brand ? ['name' => $product->brand->name, 'url' => route('brands.show', $product->brand, false)] : null,
                'type' => $type->name,
                'origin' => $stone->origin,
                'size_note' => $stone->size_note,
                'images' => $product->images->map(fn (ProductImage $image): string => $image->file->url()),
                'slabs' => $product->variants->map(fn (ProductVariant $variant): array => [
                    'size' => $variant->size?->label(),
                    'thickness' => $variant->thickness?->label(),
                ]),
                'finishes' => $type->finishes->pluck('name'),
                'edge_profiles' => $type->edgeProfiles->pluck('name'),
                'applications' => $type->applications->pluck('name'),
                'care_tips' => $type->careTips->pluck('tip'),
            ],
            'projects' => $product->finishedProjects->map(PublicCatalog::project(...)),
            'more' => $more->map(PublicCatalog::product(...)),
        ]);
    }
}
