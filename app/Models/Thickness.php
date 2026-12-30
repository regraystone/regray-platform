<?php

namespace App\Models;

use App\Support\Measurement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A thickness a product is sold in, such as 18 mm.
 *
 * @property int $id
 * @property string $value
 * @property string $unit
 * @property bool $is_active
 * @property Carbon|null $archived_at
 */
#[Fillable(['value', 'unit', 'is_active', 'archived_at'])]
class Thickness extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** As the website shows it: "18 mm". */
    public function label(): string
    {
        return Measurement::number($this->value).' '.$this->unit;
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}
