<?php

namespace App\Models;

use App\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The price of a product size row, from a day on. A new price adds a row, so
 * quotations keep the price they were made with.
 *
 * @property int $id
 * @property int $product_variant_id
 * @property QuotationUnit $unit
 * @property string $price
 * @property Carbon $effective_from
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read ProductVariant $variant
 * @property-read User|null $createdBy
 */
#[Fillable(['product_variant_id', 'unit', 'price', 'effective_from', 'created_by'])]
class ProductPrice extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['unit' => QuotationUnit::class, 'price' => 'decimal:2', 'effective_from' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
