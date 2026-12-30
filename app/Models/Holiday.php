<?php

namespace App\Models;

use App\Services\ShowroomBookingService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A day the showroom is closed. An archived one is left out of every query,
 * so the day is open again, unless it is asked for without the scope.
 *
 * @property int $id
 * @property Carbon $holiday_date
 * @property string $name
 * @property Carbon|null $archived_at
 */
#[Fillable(['holiday_date', 'name', 'archived_at'])]
class Holiday extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('current', fn (Builder $query) => $query->whereNull('archived_at'));

        // Visits already booked on that day have to move.
        static::created(fn (self $holiday) => app(ShowroomBookingService::class)->holidayAdded($holiday));
        static::updated(function (self $holiday): void {
            if ($holiday->wasChanged('archived_at') && $holiday->archived_at === null) {
                app(ShowroomBookingService::class)->holidayAdded($holiday);
            }
        });
    }

    protected function casts(): array
    {
        return ['holiday_date' => 'date:Y-m-d', 'archived_at' => 'datetime'];
    }
}
