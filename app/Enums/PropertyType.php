<?php

namespace App\Enums;

/** Whether the site is a home or a business (`inquiries.property_type`). */
enum PropertyType: string
{
    case Residential = 'residential';
    case Commercial = 'commercial';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
