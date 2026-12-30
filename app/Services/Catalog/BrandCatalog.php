<?php

namespace App\Services\Catalog;

use App\Catalog\CatalogNames;
use App\Exceptions\ActionBlocked;
use App\Models\Brand;
use App\Models\BrandFact;
use App\Models\BrandSocial;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The saves of the brands on the website. */
class BrandCatalog
{
    public function __construct(
        private readonly CatalogAudit $audit,
        private readonly CatalogFiles $files,
    ) {}

    /** @param  array<string, mixed>  $data  The drawer's checked values. */
    public function create(User $by, array $data, UploadedFile $logo, ?UploadedFile $cover): Brand
    {
        return DB::transaction(function () use ($by, $data, $logo, $cover): Brand {
            $brand = new Brand(['slug' => CatalogNames::freeSlug(Brand::class, (string) $data['name'])]);
            $this->fill($brand, $by, $data, $logo, $cover);
            $this->audit->created($by, $brand, self::snapshot($brand));

            return $brand;
        });
    }

    /** @param  array<string, mixed>  $data  The drawer's checked values. */
    public function update(Brand $brand, User $by, array $data, ?UploadedFile $logo, ?UploadedFile $cover): void
    {
        DB::transaction(function () use ($brand, $by, $data, $logo, $cover): void {
            $brand = self::lock($brand);
            $before = self::snapshot($brand);
            $this->fill($brand, $by, $data, $logo, $cover);
            $this->audit->updated($by, $brand, $before, self::snapshot($brand));
        });
    }

    public function switch(Brand $brand, User $by, bool $on): void
    {
        DB::transaction(function () use ($brand, $by, $on): void {
            $brand = self::lock($brand);

            if ($brand->is_active !== $on) {
                $brand->update(['is_active' => $on]);
                $this->audit->switched($by, $brand, $on, $brand->name);
            }
        });
    }

    /** Archives a brand nothing uses. One with products or inquiries is switched off instead. */
    public function archive(Brand $brand, User $by): void
    {
        DB::transaction(function () use ($brand, $by): void {
            $brand = self::lock($brand);
            $products = $brand->products()->whereNull('archived_at')->count();
            $inquiries = DB::table('inquiry_project_brands')->where('brand_id', $brand->id)->count();

            $usage = self::usage($products, $inquiries);

            if ($usage !== null) {
                throw new ActionBlocked("{$usage}, so {$brand->name} cannot be archived.");
            }

            $this->audit->archived($by, $brand, $brand->name);
            $brand->update(['archived_at' => now()]);
        });
    }

    /** Why it cannot be archived, such as "82 products belong to it", or null when nothing uses it. */
    public static function usage(int $products, int $inquiries): ?string
    {
        return match (true) {
            $products > 0 => $products.' '.Str::plural('product', $products).($products === 1 ? ' belongs to it' : ' belong to it'),
            $inquiries > 0 => $inquiries.' '.Str::plural('inquiry', $inquiries).($inquiries === 1 ? ' asks for it' : ' ask for it'),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $data */
    private function fill(Brand $brand, User $by, array $data, ?UploadedFile $logo, ?UploadedFile $cover): void
    {
        $sortOrder = $data['sort_order'] ?? null;
        $brand->fill([
            'name' => $data['name'],
            'tagline' => $data['tagline'] ?? null,
            'website_url' => $data['website_url'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? ($brand->exists ? $brand->is_active : true)),
            'sort_order' => is_numeric($sortOrder) ? (int) $sortOrder : ($brand->exists ? $brand->sort_order : (int) Brand::query()->max('sort_order') + 1),
        ]);

        if ($logo !== null) {
            $brand->logo_file_id = $this->files->store($logo, 'brands', $by)->id;
        }

        if ($cover !== null) {
            $brand->cover_file_id = $this->files->store($cover, 'brands', $by)->id;
        } elseif ((bool) ($data['remove_cover'] ?? false)) {
            $brand->cover_file_id = null;
        }

        $brand->save();

        $brand->facts()->delete();
        $brand->makes()->delete();
        $brand->socials()->delete();

        foreach (array_values((array) ($data['facts'] ?? [])) as $order => $fact) {
            $brand->facts()->create(['label' => $fact['label'], 'value' => $fact['value'], 'sort_order' => $order]);
        }

        foreach (array_values((array) ($data['makes'] ?? [])) as $order => $make) {
            $brand->makes()->create(['name' => $make, 'sort_order' => $order]);
        }

        foreach (array_values((array) ($data['socials'] ?? [])) as $order => $social) {
            $brand->socials()->create(['platform' => $social['platform'], 'url' => $social['url'], 'sort_order' => $order]);
        }

        $brand->unsetRelations();
    }

    /** @return array<string, mixed> What the audit log compares. */
    private static function snapshot(Brand $brand): array
    {
        return [
            'name' => $brand->name,
            'tagline' => $brand->tagline,
            'website_url' => $brand->website_url,
            'description' => $brand->description,
            'logo_file_id' => $brand->logo_file_id,
            'cover_file_id' => $brand->cover_file_id,
            'facts' => $brand->facts()->get()->map(fn (BrandFact $fact): string => "{$fact->label}: {$fact->value}")->implode('; '),
            'makes' => $brand->makes()->pluck('name')->implode(', '),
            'socials' => $brand->socials()->get()->map(fn (BrandSocial $social): string => "{$social->platform->label()}: {$social->url}")->implode('; '),
            'switched_on' => $brand->is_active,
            'sort_order' => $brand->sort_order,
        ];
    }

    private static function lock(Brand $brand): Brand
    {
        $locked = Brand::query()->whereNull('archived_at')->lockForUpdate()->find($brand->id);

        if ($locked === null) {
            throw new ActionBlocked("{$brand->name} is archived.");
        }

        return $locked;
    }
}
