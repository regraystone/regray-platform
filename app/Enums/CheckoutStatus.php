<?php

namespace App\Enums;

/** Where an online payment is at PayMongo. */
enum CheckoutStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
}
