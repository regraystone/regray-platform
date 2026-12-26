<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Dates as staff read them in a schedule. */
final class DateRange
{
    /** "Jan 7 to 13", "Jan 28 to Feb 3", or "Jan 7" for one day. */
    public static function of(CarbonInterface $from, CarbonInterface $to): string
    {
        return match (true) {
            $from->isSameDay($to) => $from->format('M j'),
            $from->isSameMonth($to) => $from->format('M j').' to '.$to->format('j'),
            default => $from->format('M j').' to '.$to->format('M j'),
        };
    }

    /** "Jan 18", "Jan 18 and 19" or "Jan 18 to 21", for the days that clash. */
    public static function days(CarbonInterface $from, CarbonInterface $to): string
    {
        $next = $from->copy()->addDay();

        return $next->isSameDay($to)
            ? $from->format('M j').' and '.($from->isSameMonth($to) ? $to->format('j') : $to->format('M j'))
            : self::of($from, $to);
    }
}
