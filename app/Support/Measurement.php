<?php

namespace App\Support;

final class Measurement
{
    /** A stored decimal as people write it: "120.00" is "120", "2.50" is "2.5". */
    public static function number(string|int|float $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}
