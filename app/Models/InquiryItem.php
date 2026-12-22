<?php

namespace App\Models;

use App\Support\Measurement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stone or piece of furniture asked for in a project: one stone row of the
 * form. It holds the answers to the service's stone-row questions; one the
 * service does not ask is null.
 *
 * @property int $id
 * @property int $inquiry_project_id
 * @property int $position
 * @property int $product_id
 * @property int|null $finish_id
 * @property int|null $edge_profile_id
 * @property string|null $width
 * @property string|null $length
 * @property string|null $size_unit
 * @property string|null $thickness
 * @property string|null $thickness_unit
 * @property bool|null $is_backlit
 * @property int|null $quantity
 * @property-read Product $product
 * @property-read Finish|null $finish
 * @property-read EdgeProfile|null $edgeProfile
 */
#[Fillable(['inquiry_project_id', 'position', 'product_id', 'finish_id', 'edge_profile_id', 'width', 'length', 'size_unit', 'thickness', 'thickness_unit', 'is_backlit', 'quantity'])]
class InquiryItem extends Model
{
    /** How many metres each size unit is. */
    private const array METRES = ['cm' => 0.01, 'm' => 1, 'in' => 0.0254, 'ft' => 0.3048];

    protected function casts(): array
    {
        return ['width' => 'decimal:2', 'length' => 'decimal:2', 'thickness' => 'decimal:2', 'is_backlit' => 'boolean'];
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

    /** "3.15 x 1.98 m", as a size is written. */
    public function sizeLabel(): ?string
    {
        return $this->width === null || $this->length === null
            ? null
            : Measurement::number($this->width).' x '.Measurement::number($this->length).' '.($this->size_unit ?? 'cm');
    }

    /** "20 mm". */
    public function thicknessLabel(): ?string
    {
        return $this->thickness === null ? null : Measurement::number($this->thickness).' '.($this->thickness_unit ?? 'mm');
    }

    /** The area of all its pieces in square metres, or 0 without a size. */
    public function squareMetres(): float
    {
        $metres = self::METRES[$this->size_unit ?? 'cm'] ?? 0;

        return $this->width === null || $this->length === null
            ? 0
            : round((float) $this->width * $metres * (float) $this->length * $metres * ($this->quantity ?? 1), 2);
    }

    /** "Polished, 120 x 60 cm, 20 mm thick, Half Bullnose, backlit" */
    public function details(): string
    {
        return implode(', ', array_filter([
            $this->finish?->name,
            $this->sizeLabel(),
            $this->thicknessLabel() === null ? null : "{$this->thicknessLabel()} thick",
            $this->edgeProfile?->name,
            $this->is_backlit ? 'backlit' : null,
        ]));
    }

    /**
     * Its answers as Regray's inquiry page lists them, in the order the form
     * asks them: "Slab size: 3.15 x 1.98 m", then whether it is one of the
     * stone's own slabs.
     *
     * @return list<string>
     */
    public function answerLines(): array
    {
        $lines = array_filter([
            'Slab size' => $this->sizeLabel(),
            'Thickness' => $this->thicknessLabel(),
            'Edge profile' => $this->edgeProfile?->name,
            'Finish' => $this->finish?->name,
            'Backlit' => $this->is_backlit === null ? null : ($this->is_backlit ? 'Yes' : 'No'),
        ]);
        $standard = $this->isStandardSlab();

        return [
            ...array_map(fn (string $label, string $value): string => "{$label}: {$value}", array_keys($lines), $lines),
            ...($standard === null ? [] : [$standard ? 'Standard slab' : 'Custom size or thickness']),
        ];
    }

    /**
     * Whether its size and thickness are one the stone is sold in, or null
     * when it has no thickness to compare. Reads the product's variants.
     */
    public function isStandardSlab(): ?bool
    {
        if ($this->thicknessLabel() === null) {
            return null;
        }

        return $this->product->variants->contains(fn (ProductVariant $variant): bool => $variant->thickness?->label() === $this->thicknessLabel()
            && $variant->size?->label() === $this->sizeLabel());
    }
}
