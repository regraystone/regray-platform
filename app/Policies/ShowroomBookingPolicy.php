<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ShowroomBooking;
use App\Models\User;

/** The lead owner, or the Administrator, books, moves and assigns a visit. Only its sales person answers it. */
class ShowroomBookingPolicy
{
    public function update(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsUpdate->value) && $booking->lead->isHandledBy($user);
    }

    public function assign(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsAssign->value) && $booking->lead->isHandledBy($user);
    }

    public function confirm(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsConfirm->value) && $booking->sales_id === $user->id;
    }

    public function attend(User $user, ShowroomBooking $booking): bool
    {
        return $user->can(Permission::BookingsAttend->value) && $booking->sales_id === $user->id;
    }
}
