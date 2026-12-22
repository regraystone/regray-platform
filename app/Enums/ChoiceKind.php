<?php

namespace App\Enums;

/** What a choice does besides naming itself (`choices.kind`). An ordinary choice has none. */
enum ChoiceKind: string
{
    /** Asks the client to describe their own, such as Custom Shape. */
    case Custom = 'custom';

    /** "Not sure yet, advise me": Regray recommends one. */
    case Advisory = 'advisory';

    /** "Same as stone". */
    case Stone = 'stone';
}
