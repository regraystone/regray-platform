<?php

namespace App\Enums;

/** What `quotation_payment_steps.value` is: a percentage of the total, or pesos. */
enum PaymentStepType: string
{
    case Percent = 'percent';
    case Amount = 'amount';
}
