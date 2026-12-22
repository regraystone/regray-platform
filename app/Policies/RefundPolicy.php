<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Refund;
use App\Models\User;
use App\Services\ApprovalBackups;

/** The owner decides on refunds, or their backup while there is one, and Accounting pays them. */
class RefundPolicy
{
    public function __construct(private readonly ApprovalBackups $backups) {}

    public function decide(User $user, Refund $refund): bool
    {
        return $user->can(Permission::RefundsDecide->value)
            || (! ApprovalBackups::isTheirOwn($user, $refund) && $this->backups->standsIn($user));
    }
}
