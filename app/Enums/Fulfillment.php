<?php

namespace App\Enums;

/** How a service's work reaches the client (`services.fulfillment`), and so what the form asks about it. */
enum Fulfillment: string
{
    /** Asks Delivery or Pickup, and an address only for a delivery. */
    case DeliveryOrPickup = 'delivery_or_pickup';

    /** Done on site, so it asks no method and always needs the address. */
    case Installed = 'installed';
}
