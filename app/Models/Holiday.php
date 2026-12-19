<?php

namespace App\Models;

use App\Services\ShowroomBookingService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A day the showroom is closed.
 *
 * @property int $id
 * @property Carbon $holiday_date
 * @property string $name
 */
#[Fillable(['holiday_date', 'name'])]
class Holiday extends Model
{
    protected static function booted(): void
    {
        // Visits already booked on that day have to move.
        static::created(fn (self $holiday) => app(ShowroomBookingService::class)->holidayAdded($holiday));
    }

    protected function casts(): array
    {
        return ['holiday_date' => 'date:Y-m-d'];
    }
}
