<?php

namespace App\Enums;

/** What a fee is for (`quotation_fees.type`). */
enum QuotationFeeType: string
{
    case Delivery = 'delivery';
    case Installation = 'installation';
    case Other = 'other';
}
