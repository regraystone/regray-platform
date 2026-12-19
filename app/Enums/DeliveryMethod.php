<?php

namespace App\Enums;

/** How the client gets the order (`inquiries.delivery_method`). Pickup needs no site address. */
enum DeliveryMethod: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Delivery => 'Delivered to the site',
            self::Pickup => 'Picked up by the client',
        };
    }
}
