<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A membership tier. A client is in the highest one their lifetime purchases
 * reach. The one that starts at 0 always stays, as every client starts in it.
 *
 * @property int $id
 * @property string $name
 * @property string $lifetime_from
 * @property string $rate What it earns back, in percent.
 * @property Carbon|null $archived_at
 */
#[Fillable(['name', 'lifetime_from', 'rate', 'archived_at'])]
class LoyaltyTier extends Model
{
    protected function casts(): array
    {
        return ['lifetime_from' => 'decimal:2', 'rate' => 'decimal:2', 'archived_at' => 'datetime'];
    }

    /** @return HasMany<LoyaltyBenefit, $this> */
    public function benefits(): HasMany
    {
        return $this->hasMany(LoyaltyBenefit::class);
    }

    /**
     * Those in use, lowest first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('archived_at')->orderBy('lifetime_from');
    }

    public function isFirst(): bool
    {
        return (float) $this->lifetime_from === 0.0;
    }

    /** The whole points an amount of pesos earns. A part of a point is dropped. */
    public function pointsFor(int $pesos, float $pointValue): int
    {
        // In hundredths of a centavo, so 0.1 + 0.2 never costs a point.
        return intdiv($pesos * (int) round((float) $this->rate * 100), (int) round($pointValue * 100) * 100);
    }
}
