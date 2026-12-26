<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change to the stock, with its reason. It is never edited: a mistake is
 * put right by another movement.
 *
 * @property int $id
 * @property int $stock_item_id
 * @property int|null $inquiry_item_id
 * @property int|null $project_supply_id
 * @property StockMovementType $type
 * @property string $quantity
 * @property string|null $reason
 * @property int|null $user_id
 * @property Carbon $moved_at
 * @property-read StockItem $stockItem
 * @property-read InquiryItem|null $inquiryItem
 * @property-read ProjectSupply|null $projectSupply
 * @property-read User|null $user
 */
#[Fillable(['stock_item_id', 'inquiry_item_id', 'project_supply_id', 'type', 'quantity', 'reason', 'user_id', 'moved_at'])]
class StockMovement extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'quantity' => 'decimal:2', 'moved_at' => 'datetime'];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** @return BelongsTo<InquiryItem, $this> */
    public function inquiryItem(): BelongsTo
    {
        return $this->belongsTo(InquiryItem::class);
    }

    /** @return BelongsTo<ProjectSupply, $this> */
    public function projectSupply(): BelongsTo
    {
        return $this->belongsTo(ProjectSupply::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
