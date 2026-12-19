<?php

namespace App\Models;

use App\Enums\InquiryDecisionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Marketing's decision: qualified, or lost with a reason.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property InquiryDecisionType $decision
 * @property string|null $reason
 * @property int|null $decided_by
 * @property Carbon $decided_at
 * @property-read Inquiry $inquiry
 * @property-read User|null $decidedBy
 */
#[Fillable(['inquiry_id', 'decision', 'reason', 'decided_by', 'decided_at'])]
class InquiryDecision extends Model
{
    protected function casts(): array
    {
        return ['decision' => InquiryDecisionType::class, 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
