<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $archived_at
 */
#[Fillable(['slug', 'name', 'is_active', 'sort_order', 'archived_at'])]
class FurnitureType extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return HasMany<Furniture, $this> */
    public function furniture(): HasMany
    {
        return $this->hasMany(Furniture::class);
    }
}
