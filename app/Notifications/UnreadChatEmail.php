<?php

namespace App\Notifications;

use App\Models\Message;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent by App\Jobs\EmailUnreadChat, for a chat left unread. */
class UnreadChatEmail extends Notification
{
    public function __construct(private readonly Message $message) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $sender = $this->message->sender->name ?? 'Regray';

        return (new MailMessage)
            ->subject("New message from {$sender}")
            ->greeting("New message from {$sender}")
            ->line('You have a message you have not read yet.')
            ->action('Open the chat', route('marketing.inbox', ['chat' => $this->message->conversation_id]));
    }
}
