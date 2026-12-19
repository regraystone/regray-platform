<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something for a person to know or do, shown under the bell. Staff also get
 * it by email unless they turned their email switch off. Emails to clients
 * come with the client side.
 */
class WorkNotice extends Notification implements ShouldQueue, ShouldRescue
{
    use Queueable;

    /**
     * @param  string  $kind  What happened, such as "lead.unclaimed".
     * @param  string|null  $url  The page to open, from the site's root. None when the person has no page for it yet.
     * @param  string|null  $subject  What it is about, such as "lead:5", so a reminder is sent only once.
     * @param  bool  $alwaysMail  Emailed even when the email switch is off.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly ?string $subject = null,
        public readonly bool $alwaysMail = false,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $user): array
    {
        $channels = ['database', 'broadcast'];

        if ($user->isStaff() && $user->hasVerifiedEmail() && ($this->alwaysMail || $user->wantsEmail())) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function databaseType(User $user): string
    {
        return $this->kind;
    }

    /** @return array{title: string, body: string, url: string|null, subject: string|null} */
    public function toArray(User $user): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'subject' => $this->subject];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting($this->title)
            ->line($this->body)
            ->action('Open Regray', url($this->url ?? '/'));
    }
}
