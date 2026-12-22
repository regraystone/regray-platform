<?php

namespace App\Enums;

/** What a payment request asks for. */
enum PaymentRequestType: string
{
    case Initial = 'initial';
    /** A revision after the payment asks for a higher initial payment. */
    case AddedInitial = 'added_initial';
    case Balance = 'balance';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Initial payment',
            self::AddedInitial => 'Added initial payment',
            self::Balance => 'Balance',
        };
    }
}
