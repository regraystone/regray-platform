<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ShowroomBooking;
use App\Models\User;

/** Only the lead owner changes, cancels or assigns a visit. */
class ShowroomBookingPolicy
{
    public function update(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsUpdate->value) && $booking->lead->isOwnedBy($user);
    }

    public function assign(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsAssign->value) && $booking->lead->isOwnedBy($user);
    }
}
