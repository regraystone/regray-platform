<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One natural stone slab, or one kind of other stone or supply, counted by
 * quantity. How much of it is in each state comes from its movements.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int|null $finish_id
 * @property string|null $width
 * @property string|null $length
 * @property string|null $thickness
 * @property QuotationUnit|null $unit
 * @property string|null $code
 * @property int|null $stock_location_id
 * @property int|null $photo_file_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Product $product
 * @property-read ProductVariant|null $variant
 * @property-read Finish|null $finish
 * @property-read StockLocation|null $location
 * @property-read File|null $photo
 */
#[Fillable(['product_id', 'product_variant_id', 'finish_id', 'width', 'length', 'thickness', 'unit', 'code', 'stock_location_id', 'photo_file_id'])]
class StockItem extends Model
{
    protected function casts(): array
    {
        return ['width' => 'decimal:2', 'length' => 'decimal:2', 'thickness' => 'decimal:1', 'unit' => QuotationUnit::class];
    }

    /** Natural stone sold in set sizes is kept per slab. Needs product.stone. */
    public static function isSlabProduct(Product $product): bool
    {
        return $product->type === ProductType::Stone && $product->stone?->size_note === null;
    }

    public function isSlab(): bool
    {
        return $this->code !== null && $this->product->type === ProductType::Stone && $this->unit === null;
    }

    public function isSupply(): bool
    {
        return $this->product->type === ProductType::Supply;
    }

    /** "3.02 × 1.91 m, 20 mm" for a slab. */
    public function size(): ?string
    {
        $parts = [];

        if ($this->width !== null && $this->length !== null) {
            $parts[] = number_format((float) $this->width, 2).' × '.number_format((float) $this->length, 2).' m';
        }

        if ($this->thickness !== null) {
            $parts[] = self::number($this->thickness).' mm';
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    public static function number(string|float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Finish, $this> */
    public function finish(): BelongsTo
    {
        return $this->belongsTo(Finish::class);
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    /** @return BelongsTo<File, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(File::class, 'photo_file_id');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('moved_at')->orderByDesc('id');
    }
}
