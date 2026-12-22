<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\User;

/**
 * Marketing opens the inquiries of unclaimed leads and of their own. Sales and
 * the draftsman open only those they are assigned to, and the owner all of them.
 * Accounting opens one once the client approves its quotation.
 */
class InquiryPolicy
{
    public function view(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesViewAll->value)
            || $this->isAssigned($user, $inquiry)
            || ($user->can(Permission::PaymentsManage->value) && $inquiry->acceptedQuotation() !== null)
            || ($inquiry->lead !== null && $user->can('view', $inquiry->lead));
    }

    /** What the lead owner does: follow up, qualify it or mark it as lost. */
    public function update(User $user, Inquiry $inquiry): bool
    {
        return $inquiry->lead !== null && $user->can('update', $inquiry->lead);
    }

    public function qualify(User $user, Inquiry $inquiry): bool
    {
        return $this->update($user, $inquiry) && $user->can(Permission::InquiriesAssignStaff->value);
    }

    /** Changing its details, which only lasts until the client approves the quotation. */
    public function edit(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesEdit->value)
            && ($this->update($user, $inquiry) || $this->isSales($user, $inquiry))
            && ! $inquiry->isLocked();
    }

    public function setStatus(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesStatusSales->value) && $this->isSales($user, $inquiry);
    }

    public function cancel(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesCancel->value) && $this->isSales($user, $inquiry);
    }

    /** Cancelling an inquiry the client has paid for, which the owner decides on. */
    public function requestRefund(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::RefundsRequest->value) && $this->isSales($user, $inquiry);
    }

    /** Sales writes down the negotiation only where there is no group chat to keep it. */
    public function addNote(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesAddNotes->value) && $this->isSales($user, $inquiry) && $inquiry->conversation === null;
    }

    public function quote(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::QuotationsSubmit->value) && $this->isSales($user, $inquiry);
    }

    public function visitSite(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::SiteVisitsManage->value) && $this->isSales($user, $inquiry);
    }

    private function isAssigned(User $user, Inquiry $inquiry): bool
    {
        return $inquiry->staff->contains('user_id', $user->id);
    }

    private function isSales(User $user, Inquiry $inquiry): bool
    {
        return $inquiry->assigned(Role::Sales)?->is($user) ?? false;
    }
}
