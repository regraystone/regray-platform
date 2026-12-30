<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Lead;
use App\Models\User;

/** Marketing opens unclaimed leads and the leads they own. Only the owner works on one, and the Administrator on any claimed lead. */
class LeadPolicy
{
    public function view(User $user, Lead $lead): bool
    {
        return $user->can(Permission::LeadsClaim->value) && ($lead->owner_id === null || $lead->isHandledBy($user));
    }

    public function claim(User $user, Lead $lead): bool
    {
        // A lead someone else has is refused by LeadService, which says who was first.
        return $user->can(Permission::LeadsClaim->value);
    }

    public function update(User $user, Lead $lead): bool
    {
        return $user->can(Permission::LeadsUpdate->value) && $lead->isHandledBy($user);
    }

    public function createInquiry(User $user, Lead $lead): bool
    {
        return $user->can(Permission::InquiriesCreate->value) && $lead->isHandledBy($user);
    }

    public function book(User $user, Lead $lead): bool
    {
        return $user->can(Permission::BookingsCreate->value) && $lead->isHandledBy($user);
    }
}
