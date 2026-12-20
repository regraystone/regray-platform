<?php

namespace App\Models;

use App\Enums\QuotationResponseDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The client's answer to a quotation, given in the app or recorded for them.
 *
 * @property int $id
 * @property int $quotation_id
 * @property QuotationResponseDecision $decision
 * @property string|null $reason
 * @property int|null $recorded_by
 * @property Carbon $responded_at
 * @property int|null $proof_file_id
 */
#[Fillable(['quotation_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id'])]
class QuotationResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => QuotationResponseDecision::class, 'responded_at' => 'datetime'];
    }
}
