<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The details only a stone has.
 *
 * @property int $id
 * @property int $product_id
 * @property int $stone_type_id
 * @property string $origin
 * @property string|null $size_note
 * @property-read Product $product
 * @property-read StoneType $stoneType
 */
#[Fillable(['product_id', 'stone_type_id', 'origin', 'size_note'])]
class Stone extends Model
{
    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<StoneType, $this> */
    public function stoneType(): BelongsTo
    {
        return $this->belongsTo(StoneType::class);
    }
}
