<?php

namespace App\Models;

use App\Enums\QuotationUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A priced stone, piece of furniture, or extra work in one of the projects.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int|null $inquiry_project_id
 * @property int|null $inquiry_item_id
 * @property int $position
 * @property string $project_name
 * @property string $name
 * @property string|null $details
 * @property QuotationUnit $unit
 * @property string $quantity
 * @property string|null $unit_price
 * @property bool $is_preorder
 * @property Carbon|null $expected_on
 * @property-read InquiryItem|null $inquiryItem
 */
#[Fillable(['quotation_id', 'inquiry_project_id', 'inquiry_item_id', 'position', 'project_name', 'name', 'details', 'unit', 'quantity', 'unit_price', 'is_preorder', 'expected_on'])]
class QuotationItem extends Model
{
    protected function casts(): array
    {
        return [
            'unit' => QuotationUnit::class,
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'is_preorder' => 'boolean',
            'expected_on' => 'date',
        ];
    }

    /** @return BelongsTo<InquiryItem, $this> */
    public function inquiryItem(): BelongsTo
    {
        return $this->belongsTo(InquiryItem::class);
    }
}
