<?php

namespace App\Policies;

use App\Enums\InquiryStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\InstallerService;

/**
 * Marketing opens the inquiries of unclaimed leads and of their own. Sales and
 * the draftsman open only those they are assigned to, and the owner all of them.
 * Accounting opens one once the client approves its quotation, and the
 * Records Coordinator once its initial payment is in. Operations opens one
 * once its order is approved, and the Installation Coordinator once its job
 * order sends it to them.
 */
class InquiryPolicy
{
    public function view(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::InquiriesViewAll->value)
            || $this->isAssigned($user, $inquiry)
            || ($user->can(Permission::PaymentsManage->value) && $inquiry->acceptedQuotation() !== null)
            || ($user->can(Permission::OrdersVerify->value) && self::reachedOrderCheck($inquiry))
            || ($user->can(Permission::JobOrdersCreate->value) && self::reachedJobOrder($inquiry))
            || ($user->can(Permission::InstallersAssign->value) && InstallerService::reached($inquiry))
            // Its stock is held from the initial payment on.
            || ($user->can(Permission::MaterialsRelease->value) && self::reachedOrderCheck($inquiry))
            || ($user->can(Permission::SchedulesManage->value) && self::reachedSchedule($inquiry))
            || ($inquiry->lead !== null && $user->can('view', $inquiry->lead));
    }

    /** Its initial payment came in at some point. Reads statusHistory. */
    public static function reachedOrderCheck(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => in_array($row->status, InquiryStatus::paidAndWaiting(), true));
    }

    /** Every material was released at some point, so its schedule comes next. Reads statusHistory. */
    public static function reachedSchedule(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => $row->status === InquiryStatus::NotStarted);
    }

    /** The Records Coordinator approved its order at some point. Reads statusHistory. */
    public static function reachedJobOrder(Inquiry $inquiry): bool
    {
        return $inquiry->statusHistory->contains(fn ($row): bool => $row->status === InquiryStatus::ForJobOrder);
    }

    /** Recording an answer the client gave outside the app, which only a client with no account needs. */
    public function recordAnswer(User $user, Inquiry $inquiry): bool
    {
        return $user->can(Permission::ApprovalsRecord->value) && $inquiry->client->user_id === null;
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
