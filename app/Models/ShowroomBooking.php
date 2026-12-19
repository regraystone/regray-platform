<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A showroom visit.
 *
 * @property int $id
 * @property int $lead_id
 * @property int|null $booked_by
 * @property int|null $sales_id
 * @property Carbon|null $assigned_at
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property BookingStatus $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property-read Lead $lead
 * @property-read User|null $sales
 * @property-read Collection<int, ShowroomBookingResponse> $responses
 */
#[Fillable(['lead_id', 'booked_by', 'sales_id', 'assigned_at', 'starts_at', 'ends_at', 'status', 'notes'])]
class ShowroomBooking extends Model
{
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'assigned_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    /** @return HasMany<ShowroomBookingResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(ShowroomBookingResponse::class)->orderByDesc('id');
    }

    /**
     * The visits a Marketing user may see: those of unclaimed leads and of their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('lead', fn (Builder $lead) => $lead
            ->whereNull('owner_id')
            ->orWhere('owner_id', $user->id));
    }
}
