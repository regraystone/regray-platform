<?php

namespace App\Support;

/** Philippine phone numbers, kept one way so the same number always matches. */
final class PhoneNumber
{
    /** "+63 917 555 0142" and "0917-555-0142" both become "09175550142". */
    public static function normalize(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        return (string) preg_replace('/^(?:0063|63)(?=\d{8,10}$)/', '0', $digits);
    }

    /** "09175550142" as "0917 555 0142". Other numbers stay as they are. */
    public static function display(string $phone): string
    {
        return (string) preg_replace('/^(09\d{2})(\d{3})(\d{4})$/', '$1 $2 $3', $phone);
    }
}
