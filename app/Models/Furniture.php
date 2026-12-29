<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The details only furniture has. Finished furniture is a piece returned from
 * an order, ready to sell again; the rest is made by Regray from stone.
 *
 * @property int $id
 * @property int $product_id
 * @property int $furniture_type_id
 * @property bool $is_finished
 * @property int|null $table_shape_option_id
 * @property int|null $table_base_design_option_id
 * @property-read Product $product
 * @property-read FurnitureType $furnitureType
 */
#[Fillable(['product_id', 'furniture_type_id', 'is_finished', 'table_shape_option_id', 'table_base_design_option_id'])]
class Furniture extends Model
{
    protected $table = 'furniture';

    protected function casts(): array
    {
        return ['is_finished' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<DetailFieldOption, $this> */
    public function tableShape(): BelongsTo
    {
        return $this->belongsTo(DetailFieldOption::class, 'table_shape_option_id');
    }

    /** @return BelongsTo<DetailFieldOption, $this> */
    public function tableBaseDesign(): BelongsTo
    {
        return $this->belongsTo(DetailFieldOption::class, 'table_base_design_option_id');
    }

    /** @return BelongsTo<FurnitureType, $this> */
    public function furnitureType(): BelongsTo
    {
        return $this->belongsTo(FurnitureType::class);
    }
}
