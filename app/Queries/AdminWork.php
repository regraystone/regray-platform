<?php

namespace App\Queries;

use App\Models\Product;
use App\Models\User;
use App\Services\ClientLinks;

/**
 * What waits for the Administrator. They can give every approval, so their
 * list joins the owner's decisions, the order checks and the answers a client
 * with no account gave outside the app.
 */
class AdminWork
{
    public function __construct(
        private readonly ApprovalWork $approvals,
        private readonly RecordsWork $records,
        private readonly UnreadChats $unread,
        private readonly ClientLinks $links,
    ) {}

    public function approvals(User $user): int
    {
        return $this->approvals->count($user)
            + $this->records->toCheck()->count()
            + $this->records->quotations()->count()
            + $this->records->visits()->count()
            + $this->records->schedules()->count();
    }

    /** @return array{approvals: int, links: int, checks: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'approvals' => $this->approvals($user),
            'links' => $this->links->waiting()->count(),
            // New stones and returned furniture that stay off the website until checked.
            'checks' => Product::query()->where('needs_check', true)->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
