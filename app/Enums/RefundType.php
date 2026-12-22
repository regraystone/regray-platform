<?php

namespace App\Enums;

/** Why money goes back to the client. */
enum RefundType: string
{
    /** The whole inquiry is cancelled after paying. */
    case Cancellation = 'cancellation';
    /** A revision lowered the total below what they paid. The work goes on. */
    case Revision = 'revision';
}
