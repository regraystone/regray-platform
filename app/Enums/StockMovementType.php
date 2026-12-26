<?php

namespace App\Enums;

/**
 * Every change to the stock. Its quantity always moves between the states:
 * received and adjusted change what is available, reserved holds it for an
 * inquiry item (a negative one lets it go), released hands it to a project,
 * returned brings released stock back, and damaged takes it out for good.
 */
enum StockMovementType: string
{
    case Received = 'received';
    case Reserved = 'reserved';
    case Released = 'released';
    case Returned = 'returned';
    case Adjusted = 'adjusted';
    case Damaged = 'damaged';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
