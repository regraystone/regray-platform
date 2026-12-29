<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PublicCatalog;
use App\Models\Brand;
use App\Models\BrandFact;
use App\Models\BrandSocial;
use App\Models\FinishedProject;
use App\Models\FurnitureType;
use App\Models\Product;
use App\Models\StoneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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

    /** Products a page of the brand's collection shows, as Regray pages it. */
    public const int PER_PAGE = 24;

    public function show(Request $request, Brand $brand): Response
    {
        abort_unless($brand->is_active && $brand->archived_at === null, 404);

        $filters = self::collectionFilters($request);
        $shown = Product::query()->shown()->whereBelongsTo($brand);
        $counts = (clone $shown)->reorder()->toBase()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return Inertia::render('public/brands/show', [
            'brand' => function () use ($brand, $counts): array {
                $brand->load('logo', 'cover', 'facts', 'socials');

                return [
                    ...PublicCatalog::brand($brand),
                    'website_url' => $brand->website_url,
                    'has_company_profile' => $brand->slug === 'regray-stone',
                    'socials' => self::socials($brand),
                    'facts' => [
                        ...$brand->facts->map(fn (BrandFact $fact): array => ['label' => $fact->label, 'value' => $fact->value]),
                        ['label' => 'In our catalog', 'value' => self::catalogCount((int) ($counts[ProductType::Stone->value] ?? 0), (int) ($counts[ProductType::Furniture->value] ?? 0))],
                    ],
                ];
            },
            'hasProducts' => $counts->sum() > 0,
            'filters' => $filters,
            // The stones first, then the furniture, each by name, as Regray lists them.
            'products' => Inertia::scroll(fn () => self::filtered($shown, $filters)
                ->with(PublicCatalog::PRODUCT_CARD)
                ->reorder()
                ->orderByRaw('type = ?', [ProductType::Furniture->value])
                ->orderByRaw('lower(name) collate "C"')
                ->orderBy('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString()
                ->through(PublicCatalog::product(...))),
            // The second filter's lists: every type, as Regray offers them.
            'stoneTypes' => fn () => StoneType::query()->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->pluck('name'),
            'furnitureTypes' => fn () => FurnitureType::query()->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->pluck('name'),
            // Its finished projects are the ones made with its products.
            'projects' => fn () => FinishedProject::query()
                ->published()
                ->whereHas('products', fn ($query) => $query->whereBelongsTo($brand))
                ->with(PublicCatalog::PROJECT_CARD)
                ->get()
                ->map(PublicCatalog::project(...)),
            'otherBrands' => fn () => Brand::query()->shown()->whereKeyNot($brand->id)->with('logo', 'cover')->get()
                ->map(PublicCatalog::brand(...)),
        ]);
    }

    /**
     * The collection's filters from the address. A value that is not one of
     * them is left out rather than refused, since anyone can type the address.
     * A stone page's "Marble" link sends only `category`, so its category is
     * found from the type.
     *
     * @return array{collection: 'all'|'stones'|'furniture', category: string|null, search: string|null}
     */
    private static function collectionFilters(Request $request): array
    {
        $collection = in_array($request->query('collection'), ['stones', 'furniture'], true) ? $request->query('collection') : 'all';
        $category = is_string($request->query('category')) ? Str::limit(trim($request->query('category')), 100, '') : '';
        $search = is_string($request->query('search')) ? Str::limit(trim($request->query('search')), 100, '') : '';

        if ($category !== '' && $collection === 'all') {
            $collection = match (true) {
                StoneType::query()->where('name', $category)->exists() => 'stones',
                FurnitureType::query()->where('name', $category)->exists() => 'furniture',
                default => 'all',
            };
        }

        return [
            'collection' => $collection,
            // A type goes only with its own category.
            'category' => $collection === 'all' || $category === '' ? null : $category,
            'search' => $search === '' ? null : $search,
        ];
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array{collection: string, category: string|null, search: string|null}  $filters
     * @return Builder<Product>
     */
    private static function filtered(Builder $query, array $filters): Builder
    {
        $type = fn (string $relation, string $name) => fn (Builder $product) => $product->whereHas($relation, fn (Builder $type) => $type->where('name', $name));

        return $query
            ->when($filters['collection'] === 'stones', fn (Builder $query) => $query->where('type', ProductType::Stone))
            ->when($filters['collection'] === 'furniture', fn (Builder $query) => $query->where('type', ProductType::Furniture))
            ->when($filters['category'], fn (Builder $query, string $category) => $query->where(
                $type($filters['collection'] === 'stones' ? 'stone.stoneType' : 'furniture.furnitureType', $category),
            ))
            ->when($filters['search'], function (Builder $query, string $search): void {
                // Searched as typed: a % or _ in it is a letter, not a wildcard.
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match
                    ->whereLike('name', $like)
                    ->orWhereHas('stone.stoneType', fn (Builder $type) => $type->whereLike('name', $like))
                    ->orWhereHas('furniture.furnitureType', fn (Builder $type) => $type->whereLike('name', $like)));
            });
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
