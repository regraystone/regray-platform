<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Regray's business hours: every day from 10:00 AM until 6:00 PM, Philippine
 * time, as Regray has them and as the showroom is open. 6:00 PM itself is
 * closed, and so is a whole day on the Administrator's holiday list.
 */
final class BusinessHours
{
    public const int OPEN_HOUR = 10;

    public const int CLOSE_HOUR = 18;

    /** How far back a closed stretch is looked for, in days, so a long holiday list cannot loop for ever. */
    private const int MOST_DAYS = 60;

    public static function isOpen(CarbonInterface $at): bool
    {
        $local = LocalTime::from($at);

        return $local->hour >= self::OPEN_HOUR && $local->hour < self::CLOSE_HOUR && ! self::isHoliday($local);
    }

    /** When the closed stretch that `$at` falls in began: the last closing time of an open day. Only meaningful while closed. */
    public static function closedSince(CarbonInterface $at): CarbonImmutable
    {
        $local = LocalTime::from($at);
        $day = $local->hour >= self::CLOSE_HOUR ? $local : $local->subDay();

        for ($tries = 0; $tries < self::MOST_DAYS && self::isHoliday($day); $tries++) {
            $day = $day->subDay();
        }

        return $day->setTime(self::CLOSE_HOUR, 0);
    }

    private static function isHoliday(CarbonImmutable $day): bool
    {
        return Holiday::query()->whereDate('holiday_date', $day->format('Y-m-d'))->exists();
    }
}
