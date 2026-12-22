<?php

namespace App\Enums;

/** The payment status of an inquiry, beside its own status. Worked out by App\Support\PaymentLedger, never stored. */
enum PaymentStatus: string
{
    case Awaiting = 'awaiting';
    case PartiallyPaid = 'partially_paid';
    case FullyPaid = 'fully_paid';
    case Refunded = 'refunded';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function tone(): string
    {
        return match ($this) {
            self::Awaiting => 'amber',
            self::PartiallyPaid => 'yellow',
            self::FullyPaid => 'green',
            self::Refunded => 'slate',
        };
    }
}
