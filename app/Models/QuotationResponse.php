<?php

namespace App\Models;

use App\Enums\QuotationResponseDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property-read Quotation $quotation
 * @property-read User|null $recordedBy Who recorded it for a client with no account
 * @property-read File|null $proof
 */
#[Fillable(['quotation_id', 'decision', 'reason', 'recorded_by', 'responded_at', 'proof_file_id'])]
class QuotationResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => QuotationResponseDecision::class, 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<File, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(File::class, 'proof_file_id');
    }
}
