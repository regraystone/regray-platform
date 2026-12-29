<?php

namespace App\Models;

use App\Support\Measurement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A size a product is sold in, such as 120 × 240 cm.
 *
 * @property int $id
 * @property string $width
 * @property string $length
 * @property string $unit
 */
#[Fillable(['width', 'length', 'unit'])]
class Size extends Model
{
    /** As the website shows it: "120 x 240 cm". */
    public function label(): string
    {
        return Measurement::number($this->width).' x '.Measurement::number($this->length).' '.$this->unit;
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}
