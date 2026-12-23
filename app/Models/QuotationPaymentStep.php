<?php

namespace App\Models;

use App\Enums\PaymentStepType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of the order a client pays a quotation in, such as the initial
 * payment or upon delivery. The last step has no value: it is what is left.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int $position
 * @property string $name
 * @property PaymentStepType $value_type
 * @property string|null $value
 */
#[Fillable(['quotation_id', 'position', 'name', 'value_type', 'value'])]
class QuotationPaymentStep extends Model
{
    protected function casts(): array
    {
        return ['value_type' => PaymentStepType::class, 'value' => 'decimal:2'];
    }
}
