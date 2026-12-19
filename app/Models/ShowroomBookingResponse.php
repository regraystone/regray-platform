<?php

namespace App\Models;

use App\Enums\BookingDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sales person's answer to a showroom visit, for the time they were asked.
 *
 * @property int $id
 * @property int $showroom_booking_id
 * @property int $sales_id
 * @property BookingDecision $decision
 * @property string|null $reason
 * @property Carbon $starts_at
 * @property Carbon $responded_at
 * @property-read User $sales
 */
#[Fillable(['showroom_booking_id', 'sales_id', 'decision', 'reason', 'starts_at', 'responded_at'])]
class ShowroomBookingResponse extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['decision' => BookingDecision::class, 'starts_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id');
    }
}
