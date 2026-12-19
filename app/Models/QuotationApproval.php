<?php

namespace App\Models;

use App\Enums\QuotationDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The owner's decision on a quotation.
 *
 * @property int $id
 * @property int $quotation_id
 * @property QuotationDecision $decision
 * @property string|null $reason
 * @property int|null $decided_by
 * @property Carbon $decided_at
 * @property-read User|null $decidedBy
 */
#[Fillable(['quotation_id', 'decision', 'reason', 'decided_by', 'decided_at'])]
class QuotationApproval extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => QuotationDecision::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
