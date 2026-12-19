<?php

namespace App\Enums;

/** What `quotations.initial_payment_value` is: a percentage of the total, or pesos. */
enum InitialPaymentType: string
{
    case Percent = 'percent';
    case Amount = 'amount';
}
