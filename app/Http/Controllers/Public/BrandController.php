<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Brand;
use App\Models\BrandFact;
use App\Models\BrandSocial;
use App\Models\FinishedProject;
use App\Models\Product;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class BrandController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('public/brands/index', [
            'brands' => Brand::query()->shown()->with('logo', 'cover')->get()
                ->map(PublicCatalog::brand(...)),
        ]);
    }

    public function show(Brand $brand): Response
    {
        abort_unless($brand->is_active, 404);

        $brand->load('logo', 'cover', 'facts', 'socials');

        $products = Product::query()
            ->shown()
            ->whereBelongsTo($brand)
            ->with(PublicCatalog::PRODUCT_CARD)
            ->get();

        $stones = $products->where('type', ProductType::Stone)->count();
        $furniture = $products->where('type', ProductType::Furniture)->count();

        // Its finished projects are the ones made with its products.
        $projects = FinishedProject::query()
            ->published()
            ->whereHas('products', fn ($query) => $query->whereBelongsTo($brand))
            ->with(PublicCatalog::PROJECT_CARD)
            ->get();

        return Inertia::render('public/brands/show', [
            'brand' => [
                ...PublicCatalog::brand($brand),
                'website_url' => $brand->website_url,
                'has_company_profile' => $brand->slug === 'regray-stone',
                'socials' => self::socials($brand),
                'facts' => [
                    ...$brand->facts->map(fn (BrandFact $fact): array => ['label' => $fact->label, 'value' => $fact->value]),
                    ['label' => 'In our catalog', 'value' => self::catalogCount($stones, $furniture)],
                ],
            ],
            'products' => $products->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(PublicCatalog::product(...)),
            'categories' => $products->map(fn (Product $product): ?string => PublicCatalog::product($product)['category'])
                ->filter()->unique()->sort()->values(),
            'projects' => $projects->map(PublicCatalog::project(...)),
            'otherBrands' => Brand::query()->shown()->whereKeyNot($brand->id)->with('logo', 'cover')->get()
                ->map(PublicCatalog::brand(...)),
        ]);
    }

    public function companyProfile(): Response
    {
        $brand = Brand::query()->where('slug', 'regray-stone')->with('logo', 'cover', 'facts', 'socials')->firstOrFail();

        $products = Product::query()->shown()->whereBelongsTo($brand);
        $projects = FinishedProject::query()->published();

        return Inertia::render('public/brands/company-profile', [
            'brand' => [
                ...PublicCatalog::brand($brand),
                'facts' => $brand->facts->map(fn (BrandFact $fact): array => ['label' => $fact->label, 'value' => $fact->value]),
                'socials' => self::socials($brand),
            ],
            'figures' => [
                'stones' => (clone $products)->where('type', ProductType::Stone)->count(),
                'furniture' => (clone $products)->where('type', ProductType::Furniture)->count(),
                'projects' => (clone $projects)->count(),
            ],
            'projects' => $projects->with(PublicCatalog::PROJECT_CARD)->take(6)->get()
                ->map(PublicCatalog::project(...)),
        ]);
    }

    /** @return Collection<int, array{platform: string, label: string, url: string}> */
    private static function socials(Brand $brand): Collection
    {
        return $brand->socials->sortBy('sort_order')->values()->map(fn (BrandSocial $social): array => [
            'platform' => $social->platform->value,
            'label' => $social->platform->label(),
            'url' => $social->url,
        ]);
    }

    /** "75 stones · 6 pieces of furniture", or "Coming online soon" with none. */
    private static function catalogCount(int $stones, int $furniture): string
    {
        $parts = array_filter([
            $stones > 0 ? $stones.' '.str('stone')->plural($stones) : null,
            $furniture > 0 ? $furniture.' '.($furniture === 1 ? 'piece' : 'pieces').' of furniture' : null,
        ]);

        return $parts === [] ? 'Coming online soon' : implode(' · ', $parts);
    }
}
