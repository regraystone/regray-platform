<?php

namespace App\Models;

use App\Enums\QuotationFeeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A delivery, installation or other fee, for one project or the whole inquiry.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int|null $inquiry_project_id
 * @property QuotationFeeType $type
 * @property string|null $description
 * @property string $amount
 */
#[Fillable(['quotation_id', 'inquiry_project_id', 'type', 'description', 'amount'])]
class QuotationFee extends Model
{
    protected function casts(): array
    {
        return ['type' => QuotationFeeType::class, 'amount' => 'decimal:2'];
    }
}
