<?php

namespace App\Enums;

/** What a billing statement asks for. */
enum PaymentRequestType: string
{
    /** One step of the quotation's payment schedule. */
    case Step = 'step';
    /** A revision after the payment asks for a higher initial payment. */
    case AddedInitial = 'added_initial';

    public function label(): string
    {
        return match ($this) {
            self::Step => 'Payment step',
            self::AddedInitial => 'Added initial payment',
        };
    }
}
