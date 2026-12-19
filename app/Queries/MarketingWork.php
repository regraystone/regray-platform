<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Models\Lead;
use App\Models\Message;
use App\Models\ShowroomBooking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** What is waiting for a Marketing user. The menu, Home and the pages all count from here. */
class MarketingWork
{
    /** @return Collection<int, Lead> */
    public function unclaimedLeads(): Collection
    {
        return Lead::query()
            ->unclaimed()
            ->with([
                'client.teamChat',
                'latestInquiry.projects',
                'latestInquiry.address.barangay.city',
                'bookings' => fn ($booking) => $booking->whereIn('status', BookingStatus::upcoming())->orderBy('starts_at'),
            ])
            ->latest()
            ->latest('id')
            ->get();
    }

    /**
     * Visits with no sales person: of unclaimed leads, which need claiming
     * first, and of the user's own leads.
     *
     * @return Builder<ShowroomBooking>
     */
    public function visitsToAct(User $user): Builder
    {
        return ShowroomBooking::query()
            ->visibleTo($user)
            ->where('status', BookingStatus::Pending)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at');
    }

    /**
     * Unread messages in the user's own chats, by chat.
     *
     * @return array<int, int>
     */
    public function unread(User $user): array
    {
        return $this->unreadMessages($user)
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as unread')
            ->pluck('unread', 'messages.conversation_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * Who the unread messages are from, the latest first.
     *
     * @return list<string>
     */
    public function unreadFrom(User $user): array
    {
        return array_values($this->unreadMessages($user)
            ->join('users as sender', 'sender.id', '=', 'messages.sender_id')
            ->groupBy('sender.id', 'sender.name')
            ->orderByRaw('max(messages.id) desc')
            ->limit(3)
            ->pluck('sender.name')
            ->all());
    }

    /** @return Builder<Message> */
    private function unreadMessages(User $user): Builder
    {
        return Message::query()
            ->join('conversation_members as me', 'me.conversation_id', '=', 'messages.conversation_id')
            ->where('me.user_id', $user->id)
            ->whereNull('me.left_at')
            ->whereNotNull('messages.sender_id')
            ->where('messages.sender_id', '!=', $user->id)
            ->whereRaw('messages.id > coalesce(me.last_read_message_id, 0)');
    }

    /** @return array{leads: int, visits: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'leads' => Lead::query()->unclaimed()->count(),
            'visits' => $this->visitsToAct($user)->count(),
            'inbox' => array_sum($this->unread($user)),
        ];
    }
}
