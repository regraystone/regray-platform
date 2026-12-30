<?php

namespace App\Enums;

/** Why a client’s points changed. */
enum LoyaltyEntryType: string
{
    case Earned = 'earned';
    case Used = 'used';
    case Returned = 'returned';
    case Removed = 'removed';
    case Opening = 'opening';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Earned => 'green',
            self::Used => 'blue',
            self::Returned => 'amber',
            self::Removed => 'rose',
            self::Opening => 'slate',
        };
    }
}
