<?php

namespace App\Enums;

/** The client's answer to a schedule (`schedule_responses.decision`). */
enum ScheduleDecision: string
{
    case Approved = 'approved';
    case AnotherDate = 'another_date';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Approved',
            self::AnotherDate => 'Asked for another date',
        };
    }
}
