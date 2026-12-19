<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Inquiry;
use App\Models\User;

/** An inquiry follows its client's lead. */
class InquiryPolicy
{
    public function view(User $user, Inquiry $inquiry): bool
    {
        return $inquiry->lead !== null && $user->can('view', $inquiry->lead);
    }

    public function update(User $user, Inquiry $inquiry): bool
    {
        return $inquiry->lead !== null && $user->can('update', $inquiry->lead);
    }

    public function qualify(User $user, Inquiry $inquiry): bool
    {
        return $this->update($user, $inquiry) && $user->can(Permission::InquiriesAssignStaff->value);
    }
}
