<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $tagline
 * @property string|null $description
 * @property string|null $website_url
 * @property int $logo_file_id
 * @property int|null $cover_file_id
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read File $logo
 * @property-read Collection<int, BrandFact> $facts
 * @property-read Collection<int, BrandMake> $makes
 * @property-read Collection<int, BrandSocial> $socials
 * @property-read File|null $cover
 */
#[Fillable(['slug', 'name', 'tagline', 'description', 'website_url', 'logo_file_id', 'cover_file_id', 'is_active', 'sort_order', 'archived_at'])]
class Brand extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /**
     * The brands shown on the website, in their order there.
     *
     * @param  Builder<self>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->orderBy('name');
    }

    /** @return BelongsTo<File, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(File::class, 'logo_file_id');
    }

    /** @return BelongsTo<File, $this> */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(File::class, 'cover_file_id');
    }

    /** @return HasMany<BrandFact, $this> */
    public function facts(): HasMany
    {
        return $this->hasMany(BrandFact::class)->orderBy('sort_order');
    }

    /** @return HasMany<BrandMake, $this> */
    public function makes(): HasMany
    {
        return $this->hasMany(BrandMake::class)->orderBy('sort_order');
    }

    /** @return HasMany<BrandSocial, $this> */
    public function socials(): HasMany
    {
        return $this->hasMany(BrandSocial::class)->orderBy('sort_order');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
