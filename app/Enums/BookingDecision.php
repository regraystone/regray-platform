<?php

namespace App\Enums;

/** A sales person's answer to a showroom visit (`showroom_booking_responses.decision`). */
enum BookingDecision: string
{
    case Approved = 'approved';
    case Declined = 'declined';
}
