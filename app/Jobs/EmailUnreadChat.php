<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\User;
use App\Notifications\UnreadChatEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Emails a staff member about a chat message, unless they have read it by then. */
class EmailUnreadChat implements ShouldQueue
{
    use Queueable;

    public const int WAIT_MINUTES = 3;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Message $message, public readonly User $user) {}

    public function handle(): void
    {
        $unread = $this->message->conversation->members()
            ->where('user_id', $this->user->id)
            ->whereNull('muted_at')
            ->where(fn ($member) => $member
                ->whereNull('last_read_message_id')
                ->orWhere('last_read_message_id', '<', $this->message->id))
            ->exists();

        if ($unread && $this->user->hasVerifiedEmail() && $this->user->wantsEmail()) {
            $this->user->notify(new UnreadChatEmail($this->message));
        }
    }
}
