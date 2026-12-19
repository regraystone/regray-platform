<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stone or piece of furniture asked for in a project. Width and length are
 * in centimetres, thickness in millimetres.
 *
 * @property int $id
 * @property int $inquiry_project_id
 * @property int $product_id
 * @property int|null $finish_id
 * @property int|null $edge_profile_id
 * @property string|null $width
 * @property string|null $length
 * @property string|null $thickness
 * @property int $quantity
 * @property-read Product $product
 * @property-read Finish|null $finish
 * @property-read EdgeProfile|null $edgeProfile
 */
#[Fillable(['inquiry_project_id', 'product_id', 'finish_id', 'edge_profile_id', 'width', 'length', 'thickness', 'quantity'])]
class InquiryItem extends Model
{
    protected function casts(): array
    {
        return ['width' => 'decimal:2', 'length' => 'decimal:2', 'thickness' => 'decimal:2'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Finish, $this> */
    public function finish(): BelongsTo
    {
        return $this->belongsTo(Finish::class);
    }

    /** @return BelongsTo<EdgeProfile, $this> */
    public function edgeProfile(): BelongsTo
    {
        return $this->belongsTo(EdgeProfile::class);
    }

    /** "Polished, 120 × 60 cm, 20 mm thick, Half Bullnose" */
    public function details(): string
    {
        $number = fn (string $value): string => rtrim(rtrim($value, '0'), '.');

        return implode(', ', array_filter([
            $this->finish?->name,
            $this->width !== null && $this->length !== null ? "{$number($this->width)} × {$number($this->length)} cm" : null,
            $this->thickness !== null ? "{$number($this->thickness)} mm thick" : null,
            $this->edgeProfile?->name,
        ]));
    }
}
