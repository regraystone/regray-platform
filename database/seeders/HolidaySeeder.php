<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * The days the showroom is closed around the new year. The Administrator keeps
 * this list once their pages are built, so a day already there is left alone.
 */
class HolidaySeeder extends Seeder
{
    private const array HOLIDAYS = [
        '2026-12-24' => 'Christmas Eve',
        '2026-12-25' => 'Christmas Day',
        '2026-12-30' => 'Rizal Day',
        '2026-12-31' => 'Last day of the year',
        '2027-01-01' => 'New Year’s Day',
    ];

    public function run(): void
    {
        foreach (self::HOLIDAYS as $date => $name) {
            Holiday::query()->firstOrCreate(['holiday_date' => $date], ['name' => $name]);
        }
    }
}
