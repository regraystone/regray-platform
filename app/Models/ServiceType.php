<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A group of services. Hiding it hides its services.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property int|null $image_file_id
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $archived_at
 * @property-read File|null $image
 */
#[Fillable(['slug', 'name', 'image_file_id', 'sort_order', 'is_active', 'archived_at'])]
class ServiceType extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<File, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
