<?php

namespace App\Queries;

use App\Enums\Permission;
use App\Models\Quotation;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What waits for the owner, or for their backup. */
class ApprovalWork
{
    /**
     * The quotations this person can decide on, the longest waiting first. A
     * backup is left out of what they sent themselves.
     *
     * @return Builder<Quotation>
     */
    public function waiting(User $user): Builder
    {
        return Quotation::query()
            ->waiting()
            ->unless($user->can(Permission::QuotationsDecide->value), fn (Builder $query) => $query
                ->where(fn (Builder $other) => $other->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
                ->whereDoesntHave('inquiry', fn (Builder $inquiry) => $inquiry->assignedTo($user)))
            ->orderBy('submitted_at')
            ->orderBy('id');
    }

    /**
     * The refunds this person can decide on, in the same way.
     *
     * @return Builder<Refund>
     */
    public function refunds(User $user): Builder
    {
        return Refund::query()
            ->waiting()
            ->unless($user->can(Permission::RefundsDecide->value), fn (Builder $query) => $query
                ->where(fn (Builder $other) => $other->whereNull('requested_by')->orWhere('requested_by', '!=', $user->id))
                ->whereDoesntHave('quotation.inquiry', fn (Builder $inquiry) => $inquiry->assignedTo($user)))
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function count(User $user): int
    {
        return $this->waiting($user)->count() + $this->refunds($user)->count();
    }
}
