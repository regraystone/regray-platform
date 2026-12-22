<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The Records Coordinator's check of a paid order. Its note is for operations,
 * not for Sales, Accounting or the client.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $verified_by
 * @property Carbon $verified_at
 * @property string|null $note
 * @property-read Inquiry $inquiry
 * @property-read User $verifiedBy
 */
#[Fillable(['inquiry_id', 'verified_by', 'verified_at', 'note'])]
class OrderVerification extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
