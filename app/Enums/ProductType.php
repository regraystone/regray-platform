<?php

namespace App\Enums;

/**
 * What a product is. Furniture is never stocked, and a supply can only be
 * stocked and has no brand.
 */
enum ProductType: string
{
    case Stone = 'stone';
    case Furniture = 'furniture';
    case Supply = 'supply';
}
