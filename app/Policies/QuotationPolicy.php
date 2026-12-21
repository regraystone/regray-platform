<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Quotation;
use App\Models\User;
use App\Services\ApprovalBackups;

/** The owner decides on quotations, or their backup while there is one. What else is done with one is in InquiryPolicy. */
class QuotationPolicy
{
    public function __construct(private readonly ApprovalBackups $backups) {}

    /** The page of what waits for a decision. */
    public function viewWaiting(User $user): bool
    {
        return $user->can(Permission::QuotationsDecide->value) || $this->backups->standsIn($user);
    }

    public function decide(User $user, Quotation $quotation): bool
    {
        return $user->can(Permission::QuotationsDecide->value)
            || (! ApprovalBackups::isTheirOwn($user, $quotation) && $this->backups->standsIn($user));
    }
}
