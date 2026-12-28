<?php

namespace App\Enums;

/**
 * What a product is. Furniture is only stocked once it was returned from an
 * order, and a supply can only be stocked and has no brand.
 */
enum ProductType: string
{
    case Stone = 'stone';
    case Furniture = 'furniture';
    case Supply = 'supply';
}
