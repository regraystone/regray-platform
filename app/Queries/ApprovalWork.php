<?php

namespace App\Queries;

use App\Enums\Permission;
use App\Models\Quotation;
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
}
