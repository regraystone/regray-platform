<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Stone or finished furniture a client is waiting for. A stone becomes stock
 * when it arrives; finished furniture goes straight to its project.
 *
 * @property int $id
 * @property int $inquiry_item_id
 * @property string $quantity
 * @property Carbon|null $ordered_at
 * @property Carbon|null $expected_at
 * @property Carbon|null $arrived_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read InquiryItem $inquiryItem
 */
#[Fillable(['inquiry_item_id', 'quantity', 'ordered_at', 'expected_at', 'arrived_at'])]
class Preorder extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'ordered_at' => 'datetime', 'expected_at' => 'date', 'arrived_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('arrived_at');
    }

    public function isLate(): bool
    {
        return $this->arrived_at === null && $this->expected_at !== null && $this->expected_at->lt(today());
    }

    /** @return BelongsTo<InquiryItem, $this> */
    public function inquiryItem(): BelongsTo
    {
        return $this->belongsTo(InquiryItem::class);
    }
}
