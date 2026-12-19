<?php

namespace App\Queries;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The messages a staff member has not read, in the chats they are in. */
class UnreadChats
{
    /**
     * Unread messages, by chat.
     *
     * @return array<int, int>
     */
    public function byChat(User $user): array
    {
        return $this->messages($user)
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as unread')
            ->pluck('unread', 'messages.conversation_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /** For the menu. A muted chat does not add to it. */
    public function total(User $user): int
    {
        return $this->messages($user)->whereNull('me.muted_at')->count();
    }

    /**
     * Who the unread messages are from, the latest first.
     *
     * @return list<string>
     */
    public function from(User $user): array
    {
        return array_values($this->messages($user)
            ->join('users as sender', 'sender.id', '=', 'messages.sender_id')
            ->groupBy('sender.id', 'sender.name')
            ->orderByRaw('max(messages.id) desc')
            ->limit(3)
            ->pluck('sender.name')
            ->all());
    }

    /** @return Builder<Message> */
    private function messages(User $user): Builder
    {
        return Message::query()
            ->join('conversation_members as me', 'me.conversation_id', '=', 'messages.conversation_id')
            ->where('me.user_id', $user->id)
            ->whereNull('me.left_at')
            ->whereNotNull('messages.sender_id')
            ->where('messages.sender_id', '!=', $user->id)
            ->whereRaw('messages.id > coalesce(me.last_read_message_id, 0)');
    }
}
