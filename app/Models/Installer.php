<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Someone who installs on site. A record the Installation Coordinator keeps:
 * installers have no login in this version.
 *
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, InstallerAssignment> $assignments
 */
#[Fillable(['name', 'phone', 'is_active'])]
class Installer extends Model
{
    /** A new one works with Regray, as the column's default says. */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<InstallerAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(InstallerAssignment::class);
    }
}
