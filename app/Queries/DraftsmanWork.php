<?php

namespace App\Queries;

use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a draftsman works on: the inquiries they are assigned to, the site
 * visits they go to with Sales, and the questions in those group chats.
 */
class DraftsmanWork
{
    public function __construct(private readonly SalesWork $sales, private readonly UnreadChats $unread) {}

    /** @return Builder<Inquiry> */
    public function openInquiries(User $user): Builder
    {
        return $this->sales->openInquiries($user);
    }

    /** @return Builder<SiteVisit> */
    public function siteVisits(User $user): Builder
    {
        return $this->sales->siteVisits($user);
    }

    /**
     * Visits still to go to: not cancelled, not marked done and not over.
     *
     * @return Builder<SiteVisit>
     */
    public function comingVisits(User $user): Builder
    {
        return $this->siteVisits($user)->open()->where('ends_at', '>', now());
    }

    /**
     * Unread messages in the group chat of each open inquiry, by inquiry id.
     *
     * @return array<int, int>
     */
    public function questions(User $user): array
    {
        $unread = $this->unread->byChat($user);

        if ($unread === []) {
            return [];
        }

        $chats = Conversation::query()->whereKey(array_keys($unread))
            ->whereIn('inquiry_id', $this->openInquiries($user)->reorder()->select('inquiries.id'))
            ->pluck('inquiry_id', 'id');
        $questions = [];

        foreach ($chats as $chat => $inquiry) {
            $questions[(int) $inquiry] = ($questions[(int) $inquiry] ?? 0) + $unread[$chat];
        }

        return $questions;
    }

    /** @return array{inquiries: int, visits: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'inquiries' => $this->openInquiries($user)->count(),
            'visits' => $this->comingVisits($user)->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
