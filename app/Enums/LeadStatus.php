<?php

namespace App\Enums;

/** Where a lead stands. Worked out by App\Models\Lead, never stored, and never shown to the client. */
enum LeadStatus: string
{
    case Unclaimed = 'unclaimed';
    case Claimed = 'claimed';
    case Qualified = 'qualified';
    case Lost = 'lost';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
