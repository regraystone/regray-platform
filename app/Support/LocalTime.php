<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/** Dates and times as staff read them: in Philippine time. The database keeps UTC. */
final class LocalTime
{
    public const string ZONE = 'Asia/Manila';

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::instance(Date::now())->setTimezone(self::ZONE);
    }

    public static function from(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(self::ZONE);
    }

    /** A date and time typed by staff, such as "2026-12-19" and "14:00". */
    public static function parse(string $date, string $time = '00:00'): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} {$time}", self::ZONE);
    }

    /** "Sat, Dec 19", with the year when it is not this one. */
    public static function day(CarbonInterface $time): string
    {
        $local = self::from($time);

        return $local->format($local->year === self::now()->year ? 'D, M j' : 'D, M j, Y');
    }

    /** "Dec 19", with the year when it is not this one. */
    public static function shortDay(CarbonInterface $time): string
    {
        $local = self::from($time);

        return $local->format($local->year === self::now()->year ? 'M j' : 'M j, Y');
    }

    public static function clock(CarbonInterface $time): string
    {
        return self::from($time)->format('g:i A');
    }

    /** "today", "yesterday" or "Dec 15". */
    public static function since(CarbonInterface $time): string
    {
        $local = self::from($time);

        return match (true) {
            $local->isSameDay(self::now()) => 'today',
            $local->isSameDay(self::now()->subDay()) => 'yesterday',
            default => self::shortDay($time),
        };
    }

    /** "Good morning", for the top of a Home page. */
    public static function greeting(): string
    {
        $hour = self::now()->hour;

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    public static function ago(CarbonInterface $time): string
    {
        return abs($time->diffInSeconds(Date::now())) < 60 ? 'just now' : $time->diffForHumans();
    }
}
