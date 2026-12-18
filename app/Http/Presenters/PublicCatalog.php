<?php

namespace App\Http\Presenters;

use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\FinishedProject;
use App\Models\Product;

/**
 * How the public website shows brands, products and finished projects in
 * lists and cards. Eager load what each one names, or it queries for it.
 */
final class PublicCatalog
{
    /** @return array<string, mixed> */
    public static function brand(Brand $brand): array
    {
        return [
            'slug' => $brand->slug,
            'name' => $brand->name,
            'tagline' => $brand->tagline,
            'description' => $brand->description,
            'url' => route('brands.show', $brand, false),
            'logo' => $brand->logo->url(),
            'cover' => $brand->cover?->url(),
        ];
    }

    /**
     * A stone or a piece of furniture, as a card: its cover photo, its name
     * and its stone or furniture type.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        $isStone = $product->type === ProductType::Stone;

        return [
            'slug' => $product->slug,
            'name' => $product->name,
            'kind' => $product->type->value,
            'category' => $isStone
                ? $product->stone?->stoneType->name
                : $product->furniture?->furnitureType->name,
            'url' => route($isStone ? 'stones.show' : 'furniture.show', $product, false),
            'image' => $product->images->first()?->file->url(),
        ];
    }

    /**
     * A finished project, as a card. `url` opens its project page and
     * `post_url` its blog post.
     *
     * @return array<string, mixed>
     */
    public static function project(FinishedProject $project): array
    {
        return [
            'slug' => $project->slug,
            'name' => $project->name,
            'title' => $project->title(),
            'excerpt' => $project->overview,
            'location' => $project->location,
            'year' => $project->completed_year,
            'category' => $project->categories->first()?->name,
            'cover' => $project->cover->url(),
            'url' => route('projects.show', $project, false),
            'post_url' => route('blogs.show', $project, false),
        ];
    }

    /** The eager loads a product card needs. */
    public const array PRODUCT_CARD = ['images.file', 'stone.stoneType', 'furniture.furnitureType'];

    /** The eager loads a project card needs. */
    public const array PROJECT_CARD = ['cover', 'categories'];
}
