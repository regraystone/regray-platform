<?php

namespace App\Enums;

/** What a priced item is counted in (`quotation_items.unit`). */
enum QuotationUnit: string
{
    case Piece = 'pc';
    case SquareMetre = 'sqm';
    case LinearMetre = 'lm';
    case Lot = 'lot';

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'Piece',
            self::SquareMetre => 'Square metre',
            self::LinearMetre => 'Linear metre',
            self::Lot => 'Lot',
        };
    }
}
