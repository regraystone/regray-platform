<?php

namespace App\Notifications;

use App\Models\File;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Something for a person to know or do, shown under the bell. Staff also get
 * it by email unless they turned their email switch off. Clients get by email
 * what is always sent, such as payment requests.
 */
class WorkNotice extends Notification implements ShouldQueue, ShouldRescue
{
    use Queueable;

    /**
     * @param  string  $kind  What happened, such as "lead.unclaimed".
     * @param  string|null  $url  The page to open, from the site's root. None when the person has no page for it yet.
     * @param  string|null  $subject  What it is about, such as "lead:5", so a reminder is sent only once.
     * @param  bool  $alwaysMail  Emailed even when the email switch is off.
     * @param  int|null  $fileId  A private file to attach to the email.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly ?string $subject = null,
        public readonly bool $alwaysMail = false,
        public readonly ?int $fileId = null,
    ) {
        $this->afterCommit();
    }

    /**
     * A client with no account is only emailed, at the address on their client record.
     *
     * @return list<string>
     */
    public function via(User|AnonymousNotifiable $user): array
    {
        if ($user instanceof AnonymousNotifiable) {
            return ['mail'];
        }

        $channels = ['database', 'broadcast'];

        if ($user->hasVerifiedEmail() && ($this->alwaysMail || ($user->isStaff() && $user->wantsEmail()))) {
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

    public function toMail(User|AnonymousNotifiable $user): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title)
            ->greeting($this->title)
            ->line($this->body)
            ->action('Open Regray', url($this->url ?? '/'));

        $file = $this->fileId === null ? null : File::query()->find($this->fileId);
        $bytes = $file === null ? null : Storage::disk($file->disk)->get($file->path);

        return $file === null || $bytes === null ? $mail : $mail->attachData($bytes, $file->original_name, ['mime' => $file->mime_type]);
    }
}
