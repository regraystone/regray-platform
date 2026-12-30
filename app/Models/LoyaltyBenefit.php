<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What members get from a tier up. A hidden one is not on the Rewards page.
 *
 * @property int $id
 * @property string $name
 * @property int $loyalty_tier_id
 * @property bool $is_active
 * @property Carbon|null $archived_at
 * @property-read LoyaltyTier $tier
 */
#[Fillable(['name', 'loyalty_tier_id', 'is_active', 'archived_at'])]
class LoyaltyBenefit extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<LoyaltyTier, $this> */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(LoyaltyTier::class, 'loyalty_tier_id');
    }
}
