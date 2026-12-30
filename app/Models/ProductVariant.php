<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A size and thickness a product is sold in, and when to send a low-stock alert.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $size_id
 * @property int|null $thickness_id
 * @property int|null $low_stock_level
 * @property int $position
 * @property-read Product $product
 * @property-read Size|null $size
 * @property-read Thickness|null $thickness
 */
#[Fillable(['product_id', 'size_id', 'thickness_id', 'low_stock_level', 'position'])]
class ProductVariant extends Model
{
    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    /** @return BelongsTo<Thickness, $this> */
    public function thickness(): BelongsTo
    {
        return $this->belongsTo(Thickness::class);
    }

    /**
     * Every price it has had. App\Services\PriceList picks the one in force.
     *
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }
}
