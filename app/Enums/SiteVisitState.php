<?php

namespace App\Enums;

/** Where a site visit stands, worked out by App\Models\SiteVisit. */
enum SiteVisitState: string
{
    case Waiting = 'waiting';
    case Confirmed = 'confirmed';
    case AnotherDate = 'another_date';
    case Visited = 'visited';
    case Cancelled = 'cancelled';
    case Passed = 'passed';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting for the client',
            self::Confirmed => 'Confirmed',
            self::AnotherDate => 'Another date asked',
            self::Visited => 'Visited',
            self::Cancelled => 'Cancelled',
            self::Passed => 'Not confirmed in time',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting => 'sky',
            self::Confirmed, self::Visited => 'green',
            self::AnotherDate => 'amber',
            self::Cancelled => 'rose',
            self::Passed => 'slate',
        };
    }
}
