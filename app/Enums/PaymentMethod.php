<?php

namespace App\Enums;

/** How money comes in, or goes back. The online ones are PayMongo's own names. */
enum PaymentMethod: string
{
    case Card = 'card';
    case GCash = 'gcash';
    case Maya = 'paymaya';
    case QrPh = 'qrph';
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';

    /** The most QR Ph takes in one payment, in centavos. */
    public const int QR_PH_MOST = 5_000_000;

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Card',
            self::GCash => 'GCash',
            self::Maya => 'Maya',
            self::QrPh => 'QR Ph',
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
            self::Check => 'Check',
        };
    }

    public function isOnline(): bool
    {
        return in_array($this, self::online(), true);
    }

    /** @return list<self> */
    public static function online(): array
    {
        return [self::Card, self::GCash, self::Maya, self::QrPh];
    }

    /**
     * What Accounting records itself.
     *
     * @return list<self>
     */
    public static function inPerson(): array
    {
        return [self::Cash, self::BankTransfer, self::Check];
    }

    /**
     * How a payment that was not made online is paid back.
     *
     * @return list<self>
     */
    public static function forRefunds(): array
    {
        return [self::BankTransfer, self::Check, self::Cash];
    }
}
