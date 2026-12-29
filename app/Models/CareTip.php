<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A care and maintenance tip for a stone type.
 *
 * @property int $id
 * @property string $tip
 * @property bool $is_active
 * @property Carbon|null $archived_at
 */
#[Fillable(['tip', 'is_active', 'archived_at'])]
class CareTip extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsToMany<StoneType, $this> */
    public function stoneTypes(): BelongsToMany
    {
        return $this->belongsToMany(StoneType::class);
    }
}
