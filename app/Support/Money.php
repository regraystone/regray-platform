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

    /** Centavos, with a minus sign for what is taken off: "−₱27,705.00" */
    public static function signed(int $centavos): string
    {
        return ($centavos < 0 ? '−' : '').self::pesos(abs($centavos) / 100);
    }

    /** Centavos for the top of a report: "₱18.4M", or whole pesos below a million. */
    public static function short(int $centavos): string
    {
        return $centavos >= 100_000_000
            ? '₱'.number_format($centavos / 100_000_000, $centavos >= 10_000_000_000 ? 0 : 1).'M'
            : '₱'.number_format($centavos / 100);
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
