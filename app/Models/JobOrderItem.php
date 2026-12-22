<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing to prepare. Its release, once Supply Operations does it, is a
 * stock movement.
 *
 * @property int $id
 * @property int $job_order_id
 * @property int|null $quotation_item_id
 * @property int|null $inquiry_item_id
 * @property string $quantity
 * @property string|null $cutting_notes
 * @property-read JobOrder $jobOrder
 * @property-read QuotationItem|null $quotationItem
 */
#[Fillable(['job_order_id', 'quotation_item_id', 'inquiry_item_id', 'quantity', 'cutting_notes'])]
class JobOrderItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2'];
    }

    /** @return BelongsTo<JobOrder, $this> */
    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    /** @return BelongsTo<QuotationItem, $this> */
    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class);
    }
}
