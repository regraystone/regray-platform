<?php

namespace App\Models;

use App\Support\Measurement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A thickness a product is sold in, such as 18 mm.
 *
 * @property int $id
 * @property string $value
 * @property string $unit
 */
#[Fillable(['value', 'unit'])]
class Thickness extends Model
{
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
