<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

/** People change only what they wrote themselves, in chats they still write in. */
class MessagePolicy
{
    public function update(User $user, Message $message): bool
    {
        return $message->sender_id === $user->id
            && $message->type === Message::TEXT
            && $user->can('send', $message->conversation);
    }

    public function delete(User $user, Message $message): bool
    {
        return $this->update($user, $message);
    }
}
