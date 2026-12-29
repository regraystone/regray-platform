<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A finished project shown on the website, as one of its Blogs.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $headline
 * @property int $completed_year
 * @property string $location
 * @property string $overview
 * @property int $cover_file_id
 * @property Carbon|null $published_at
 * @property Carbon|null $archived_at
 * @property-read File $cover
 */
#[Fillable(['slug', 'name', 'headline', 'completed_year', 'location', 'overview', 'cover_file_id', 'published_at', 'archived_at'])]
class FinishedProject extends Model
{
    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    /**
     * The published projects, newest first.
     *
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')
            ->whereNull('archived_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('completed_year')
            ->orderByDesc('published_at')
            ->orderBy('id');
    }

    /** The blog post's title. */
    public function title(): string
    {
        return $this->headline ?? $this->name;
    }

    /** @return BelongsTo<File, $this> */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(File::class, 'cover_file_id');
    }

    /** @return HasMany<FinishedProjectImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(FinishedProjectImage::class)->orderBy('position');
    }

    /**
     * Its cover, then its other photos, each once. The images may hold the cover too.
     *
     * @return Collection<int, File>
     */
    public function photos(): Collection
    {
        $this->loadMissing(['cover', 'images.file']);

        return collect([$this->cover, ...$this->images->map(fn (FinishedProjectImage $image): File => $image->file)])->unique('id')->values();
    }

    /** @return BelongsToMany<ProjectCategory, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProjectCategory::class, 'finished_project_category')->orderBy('sort_order');
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->orderBy('name');
    }
}
