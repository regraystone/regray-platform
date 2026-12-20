<?php

namespace App\Models;

use App\Enums\SiteVisitDecision;
use App\Enums\SiteVisitState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A visit to the client's site. A new date is a new row, and the old one is
 * cancelled.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int|null $booked_by
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property Carbon|null $visited_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property-read Inquiry $inquiry
 * @property-read User|null $bookedBy
 * @property-read SiteVisitResponse|null $response
 */
#[Fillable(['inquiry_id', 'booked_by', 'starts_at', 'ends_at', 'visited_at', 'cancelled_at'])]
class SiteVisit extends Model
{
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'visited_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    /** @return HasOne<SiteVisitResponse, $this> */
    public function response(): HasOne
    {
        return $this->hasOne(SiteVisitResponse::class)->latestOfMany();
    }

    public function state(): SiteVisitState
    {
        return match (true) {
            $this->cancelled_at !== null => SiteVisitState::Cancelled,
            $this->visited_at !== null => SiteVisitState::Visited,
            $this->response?->decision === SiteVisitDecision::AnotherDate => SiteVisitState::AnotherDate,
            $this->response?->decision === SiteVisitDecision::Confirmed => SiteVisitState::Confirmed,
            $this->starts_at->isPast() => SiteVisitState::Passed,
            default => SiteVisitState::Waiting,
        };
    }

    /** Confirmed and started, so Sales can say the team was there. */
    public function canBeMarkedVisited(): bool
    {
        return $this->state() === SiteVisitState::Confirmed && $this->starts_at->isPast();
    }

    /**
     * Not cancelled and not done yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereNull('visited_at');
    }
}
