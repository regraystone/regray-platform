<?php

namespace App\Enums;

/**
 * The three legal pages on the website.
 */
enum LegalDocumentType: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    case Refund = 'refund';

    public function title(): string
    {
        return match ($this) {
            self::Terms => 'Terms & Conditions',
            self::Privacy => 'Privacy Policy',
            self::Refund => 'Return & Refund Policy',
        };
    }
}
