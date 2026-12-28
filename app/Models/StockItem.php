<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One stone, one piece of furniture returned from an order, or one kind of
 * supply counted by quantity. A row of stone with a unit is from before every
 * stone was kept on its own. How much is in each state comes from its movements.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int|null $finish_id A stone with none is not finished yet.
 * @property string|null $label
 * @property string|null $width
 * @property string|null $length
 * @property string|null $height
 * @property string|null $thickness
 * @property QuotationUnit|null $unit
 * @property string|null $code
 * @property string|null $condition
 * @property string|null $condition_note
 * @property int|null $returned_inquiry_id
 * @property Carbon|null $archived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Product $product
 * @property-read ProductVariant|null $variant
 * @property-read Finish|null $finish
 * @property-read Inquiry|null $returnedFrom
 * @property-read Collection<int, StockItemPhoto> $photos
 * @property-read Collection<int, StockMovement> $movements
 */
#[Fillable(['product_id', 'product_variant_id', 'finish_id', 'label', 'width', 'length', 'height', 'thickness', 'unit', 'code', 'condition', 'condition_note', 'returned_inquiry_id', 'archived_at'])]
class StockItem extends Model
{
    public const array CONDITIONS = ['good' => 'Good as new', 'marks' => 'Has marks'];

    protected function casts(): array
    {
        return ['width' => 'decimal:2', 'length' => 'decimal:2', 'height' => 'decimal:2', 'thickness' => 'decimal:1', 'unit' => QuotationUnit::class, 'archived_at' => 'datetime'];
    }

    /** Every stone, and furniture returned from an order, is kept one piece at a time. Needs product.furniture. */
    public static function isPieceProduct(Product $product): bool
    {
        return $product->type === ProductType::Stone || ($product->type === ProductType::Furniture && $product->furniture?->is_finished === true);
    }

    /** What one piece of it is called on an order. */
    public static function noun(Product $product): string
    {
        return $product->type === ProductType::Furniture ? 'piece' : 'slab';
    }

    /** One piece with its own number, not a row counted by quantity. */
    public function isPiece(): bool
    {
        return $this->code !== null;
    }

    public function isSupply(): bool
    {
        return $this->product->type === ProductType::Supply;
    }

    /** "Taj Mahal II, TAJ-0002", or the product's name for a row counted by quantity. */
    public function title(): string
    {
        return $this->code === null ? $this->product->name : "{$this->label}, {$this->code}";
    }

    /** "3.02 × 1.91 m, 20 mm" for a stone, "60 × 60 × 45 cm" for furniture. */
    public function size(): ?string
    {
        if ($this->height !== null) {
            return implode(' × ', array_map(self::centimetres(...), [$this->width, $this->length, $this->height])).' cm';
        }

        $parts = [];

        if ($this->width !== null && $this->length !== null) {
            $parts[] = number_format((float) $this->width, 2).' × '.number_format((float) $this->length, 2).' m';
        }

        if ($this->thickness !== null) {
            $parts[] = self::number($this->thickness).' mm';
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    public static function centimetres(string|float|null $metres): string
    {
        return self::number((float) $metres * 100);
    }

    public static function number(string|float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /**
     * "Calacatta IV": the stone's name and its next number, past the labels already used.
     *
     * @param  list<string>  $taken  The labels of the stone's pieces, in lower case.
     */
    public static function nextLabel(string $name, array $taken): string
    {
        // The label holds 150 characters, with room for the number.
        $name = mb_substr($name, 0, 130);

        for ($number = count($taken) + 1; in_array(mb_strtolower($label = "{$name} ".self::roman($number)), $taken, true); $number++);

        return $label;
    }

    private static function roman(int $number): string
    {
        $text = '';

        foreach (['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $letters => $value) {
            $text .= str_repeat($letters, intdiv($number, $value));
            $number %= $value;
        }

        return $text;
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

    /** @return BelongsTo<Inquiry, $this> */
    public function returnedFrom(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class, 'returned_inquiry_id');
    }

    /** @return HasMany<StockItemPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(StockItemPhoto::class)->orderBy('position');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('moved_at')->orderByDesc('id');
    }
}
