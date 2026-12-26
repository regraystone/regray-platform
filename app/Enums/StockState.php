<?php

namespace App\Enums;

enum StockState: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Released = 'released';
    case Damaged = 'damaged';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Reserved => 'blue',
            self::Released => 'slate',
            self::Damaged => 'rose',
        };
    }
}
