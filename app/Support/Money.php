<?php

namespace App\Support;

/** Peso amounts as staff read them. Amounts are worked out in centavos, so nothing is lost to rounding. */
final class Money
{
    /** "₱656,762.40" */
    public static function pesos(string|int|float $amount): string
    {
        return '₱'.number_format((float) $amount, 2);
    }

    public static function centavos(string|int|float|null $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** Centavos as the database keeps them: "656762.40". */
    public static function decimal(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
