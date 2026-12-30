<?php

namespace App\Models;

use App\Enums\ProductType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that can be saved, quoted or stocked: a stone, a piece of
 * furniture or a supply.
 *
 * @property int $id
 * @property int|null $brand_id
 * @property ProductType $type
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property-read Collection<int, ProductImage> $images
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Brand|null $brand
 * @property-read Stone|null $stone
 * @property-read Furniture|null $furniture
 */
#[Fillable(['brand_id', 'type', 'name', 'slug', 'description', 'is_active', 'sort_order', 'archived_at'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['type' => ProductType::class, 'is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /**
     * The stones and furniture shown on the website, in their order there. A
     * hidden or archived brand takes its products off with it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNull('archived_at')
            ->whereIn('type', [ProductType::Stone, ProductType::Furniture])
            ->where(fn (Builder $brand) => $brand->whereNull('brand_id')
                ->orWhereHas('brand', fn (Builder $shown) => $shown->where('is_active', true)->whereNull('archived_at')))
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * An address for a new product that no other has: "aurora-gold", or "aurora-gold-2".
     * Two people adding the same name wait for each other until the transaction ends.
     */
    public static function freeSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 140, '') ?: 'product';
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["product-slug:{$base}"]);
        $slug = $base;

        for ($i = 2; self::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasOne<Stone, $this> */
    public function stone(): HasOne
    {
        return $this->hasOne(Stone::class);
    }

    /** @return HasOne<Furniture, $this> */
    public function furniture(): HasOne
    {
        return $this->hasOne(Furniture::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    /** @return HasMany<ProductSpec, $this> */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class)->orderBy('position');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    /** @return BelongsToMany<FinishedProject, $this> */
    public function finishedProjects(): BelongsToMany
    {
        return $this->belongsToMany(FinishedProject::class);
    }
}
