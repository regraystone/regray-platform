<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Enums\ProductType;
use App\Enums\SocialPlatform;
use App\Http\Requests\Admin\Catalog\BrandRequest;
use App\Http\Requests\Admin\Catalog\CatalogActionRequest;
use App\Models\Brand;
use App\Models\BrandFact;
use App\Models\BrandSocial;
use App\Queries\ArchivedBy;
use App\Services\Catalog\BrandCatalog;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The brands shown across the website, a card each. */
class BrandController extends CatalogController
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $status = in_array($request->query('status'), ['active', 'inactive', 'archived'], true) ? (string) $request->query('status') : null;

        $brands = Brand::query()->whereNull('archived_at', not: $status === 'archived')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($status !== null && $status !== 'archived', fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->with(['logo', 'cover', 'facts', 'makes', 'socials'])
            ->select('brands.*')->selectSub(DB::table('inquiry_project_brands')->selectRaw('count(*)')->whereColumn('brand_id', 'brands.id'), 'inquiries_count')
            ->withCount([
                'products as stones_count' => fn (Builder $products) => $products->where('type', ProductType::Stone)->whereNull('archived_at'),
                'products as furniture_count' => fn (Builder $products) => $products->where('type', ProductType::Furniture)->whereNull('archived_at'),
            ])
            ->orderBy('sort_order')->orderBy('name')
            ->get();
        $archivedBy = ArchivedBy::names(Brand::class, $brands->toBase());

        return Inertia::render('admin/catalog/brands', [
            'filters' => ['q' => $search, 'status' => $status],
            'platforms' => array_map(fn (SocialPlatform $platform): array => ['value' => $platform->value, 'label' => $platform->label()], SocialPlatform::cases()),
            'brands' => $brands->map(fn (Brand $brand): array => [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => $brand->slug,
                'tagline' => $brand->tagline,
                'logo' => $brand->logo->url(),
                'cover' => $brand->cover?->url(),
                'active' => $brand->is_active && $brand->archived_at === null,
                'archived' => $brand->archived_at === null ? null : LocalTime::from($brand->archived_at)->format('M j, Y'),
                'archived_by' => $archivedBy->get($brand->id),
                'busy' => BrandCatalog::usage((int) $brand->getAttribute('stones_count') + (int) $brand->getAttribute('furniture_count'), (int) $brand->getAttribute('inquiries_count')),
                'products_count' => (int) $brand->getAttribute('stones_count') + (int) $brand->getAttribute('furniture_count'),
                'products' => self::products((int) $brand->getAttribute('stones_count'), (int) $brand->getAttribute('furniture_count')),
                'values' => [
                    'name' => $brand->name,
                    'tagline' => (string) $brand->tagline,
                    'website_url' => (string) $brand->website_url,
                    'description' => (string) $brand->description,
                    'facts' => $brand->facts->map(fn (BrandFact $fact): array => ['label' => $fact->label, 'value' => $fact->value])->all(),
                    'makes' => $brand->makes->pluck('name')->all(),
                    'socials' => $brand->socials->map(fn (BrandSocial $social): array => ['platform' => $social->platform->value, 'url' => $social->url])->all(),
                    'sort_order' => (string) $brand->sort_order,
                ],
            ])->values(),
        ]);
    }

    public function store(BrandRequest $request, BrandCatalog $brands): RedirectResponse
    {
        $logo = $request->upload('logo');
        abort_if($logo === null, 422);
        $brand = $brands->create($request->by(), $request->validated(), $logo, $request->upload('cover'));

        return self::done("{$brand->name} added.");
    }

    public function update(BrandRequest $request, Brand $brand, BrandCatalog $brands): RedirectResponse
    {
        abort_if($brand->archived_at !== null, 404);
        $brands->update($brand, $request->by(), $request->validated(), $request->upload('logo'), $request->upload('cover'));

        return self::done("{$request->validated('name')} saved.");
    }

    public function switch(CatalogActionRequest $request, Brand $brand, BrandCatalog $brands): RedirectResponse
    {
        abort_if($brand->archived_at !== null, 404);
        $on = $request->boolean('on');
        $brands->switch($brand, $request->by(), $on);

        return self::done($on ? "{$brand->name} is on the website." : "{$brand->name} is hidden from the website.");
    }

    public function archive(CatalogActionRequest $request, Brand $brand, BrandCatalog $brands): RedirectResponse
    {
        abort_if($brand->archived_at !== null, 404);
        $brands->archive($brand, $request->by());

        return self::done("{$brand->name} archived.");
    }

    /** "62 stones, 3 pieces of furniture". */
    private static function products(int $stones, int $furniture): string
    {
        return collect([
            $stones > 0 ? $stones.' '.Str::plural('stone', $stones) : null,
            $furniture > 0 ? $furniture.' '.($furniture === 1 ? 'piece' : 'pieces').' of furniture' : null,
        ])->filter()->implode(', ') ?: 'No products yet';
    }
}
