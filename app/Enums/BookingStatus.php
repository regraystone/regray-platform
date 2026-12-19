<?php

namespace App\Enums;

/** Where a showroom visit stands (`showroom_bookings.status`). */
enum BookingStatus: string
{
    case Pending = 'pending';
    case AwaitingSales = 'awaiting_sales';
    case Confirmed = 'confirmed';
    case Attended = 'attended';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /**
     * The visits still to come, which can be changed or cancelled.
     *
     * @return list<self>
     */
    public static function upcoming(): array
    {
        return [self::Pending, self::AwaitingSales, self::Confirmed];
    }
}
