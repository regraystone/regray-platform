<?php

namespace App\Queries;

use App\Jobs\BackUpDatabase;
use App\Jobs\CloseCheckouts;
use App\Jobs\EmailUnreadChat;
use App\Jobs\HandlePaymongoEvent;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\PaymentCheckout;
use App\Models\PaymentRequest;
use App\Models\PaymongoWebhookEvent;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Database\Query\Builder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The queued work that failed after its automatic tries, in plain words. What
 * a task holds is read without making its objects again, so no code of it
 * runs, and only what is named here is shown: never the payload, the error's
 * text or its trace.
 */
class FailedTasks
{
    public const int KEEP_DAYS = 7;

    /** shortcut: only the newest are read, as they are searched after they are put in words. Page in the database if a day ever has more. */
    private const int MOST = 1_000;

    public const array TYPES = ['email' => 'Email', 'payment' => 'Payment message', 'notice' => 'Notification', 'other' => 'Other'];

    private const array TONES = ['email' => 'blue', 'payment' => 'rose', 'notice' => 'violet', 'other' => 'slate'];

    /** The only commands that are read or run again. */
    private const array KNOWN = [SendQueuedNotifications::class, EmailUnreadChat::class, HandlePaymongoEvent::class, CloseCheckouts::class, BackUpDatabase::class, BroadcastEvent::class];

    public static function open(): Builder
    {
        return DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(self::KEEP_DAYS));
    }

    public static function count(): int
    {
        return self::open()->count();
    }

    /** Whether this app made the task, so it is safe to give back to the worker. */
    public static function isOurs(string $payload): bool
    {
        return self::command($payload) !== [];
    }

    /** The message from PayMongo that a failed task is about, if it is about one. */
    public static function eventId(string $payload): ?int
    {
        $command = self::command($payload);

        return ($command['class'] ?? null) === HandlePaymongoEvent::class ? (int) ($command['eventId'] ?? 0) : null;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function all(): Collection
    {
        $rows = self::open()->orderByDesc('failed_at')->orderByDesc('id')->limit(self::MOST)
            // The first line of an error is enough to tell what went wrong.
            ->get(['uuid', 'payload', 'failed_at', DB::raw('left(exception, 600) as error')])
            ->map(fn (stdClass $row): array => ['row' => $row, 'payload' => (array) json_decode($row->payload, true), 'command' => self::command($row->payload)]);

        $id = fn (array $one, string $key): int => (int) (self::fields($one['command'][$key] ?? null)['id'] ?? 0);
        $of = fn (string $class): Collection => $rows->filter(fn (array $one): bool => ($one['command']['class'] ?? null) === $class);
        $people = User::query()->findMany($rows->flatMap(fn (array $one): array => [self::person($one['command']), $id($one, 'user')])->filter()->unique())->keyBy('id');
        $messages = Message::query()->with('conversation.inquiry')->findMany($of(EmailUnreadChat::class)->map(fn (array $one): int => $id($one, 'message')))->keyBy('id');
        $events = PaymongoWebhookEvent::query()->findMany($of(HandlePaymongoEvent::class)->pluck('command.eventId'))->keyBy('id');
        $checkouts = PaymentCheckout::query()->with('payment.request.quotation.inquiry')
            ->whereIn('checkout_session_id', $events->map(fn (PaymongoWebhookEvent $event): mixed => data_get($event->payload, 'data.attributes.data.id'))->filter()->unique()->values())->get()->keyBy('checkout_session_id');
        $requests = PaymentRequest::query()->with('quotation.inquiry')->findMany($of(CloseCheckouts::class)->pluck('command.requestId'))->keyBy('id');
        $inquiries = Inquiry::query()->findMany($of(SendQueuedNotifications::class)->map(fn (array $one): int => self::inquiryOf($one['command']))->filter())->keyBy('id');

        return $rows->map(function (array $one) use ($people, $messages, $events, $checkouts, $requests, $inquiries, $id): array {
            $command = $one['command'];

            return $this->row($one, match ($command['class'] ?? null) {
                SendQueuedNotifications::class => $this->notice($command, $people->get(self::person($command)), $inquiries->get(self::inquiryOf($command))),
                EmailUnreadChat::class => [
                    'type' => 'email', 'name' => 'Unread chat message', 'to' => $people->get($id($one, 'user'))->name ?? null,
                    'about' => $messages->get($id($one, 'message'))?->conversation->inquiry?->reference,
                ],
                HandlePaymongoEvent::class => $this->payment($events->get($command['eventId'] ?? 0), $checkouts),
                CloseCheckouts::class => ['type' => 'payment', 'name' => 'Close an old payment page', 'to' => null, 'about' => $requests->get($command['requestId'] ?? 0)?->quotation->inquiry->reference],
                BackUpDatabase::class => ['type' => 'other', 'name' => 'Database backup', 'to' => null, 'about' => null],
                BroadcastEvent::class => ['type' => 'notice', 'name' => 'Live update', 'to' => null, 'about' => null],
                default => ['type' => 'other', 'name' => 'Another task', 'to' => null, 'about' => null],
            });
        });
    }

    /**
     * @param  array<string, mixed>  $command
     * @return array<string, mixed>
     */
    private function notice(array $command, ?User $person, ?Inquiry $inquiry): array
    {
        $notice = self::fields($command['notification'] ?? null);
        $title = is_string($notice['title'] ?? null) ? $notice['title'] : 'Notification';
        preg_match('/\bINQ-\d+\b/', implode(' ', array_filter([$title, $notice['body'] ?? '', $notice['url'] ?? ''], is_string(...))), $found);
        $isMail = in_array('mail', (array) ($command['channels'] ?? []), true);

        return [
            'type' => $isMail ? 'email' : 'notice',
            'name' => $title,
            'to' => $person->name ?? self::address($command),
            'about' => $found[0] ?? $inquiry?->reference,
            // The bell is a task of its own, and only for someone with an account.
            'bell' => $isMail && $person !== null,
        ];
    }

    /**
     * @param  Collection<int|string, PaymentCheckout>  $checkouts
     * @return array<string, mixed>
     */
    private function payment(?PaymongoWebhookEvent $event, Collection $checkouts): array
    {
        $isPaid = $event?->type === HandlePaymongoEvent::PAID;
        $payment = $isPaid ? $checkouts->get((string) data_get($event->payload, 'data.attributes.data.id'))?->payment : null;

        return [
            'type' => 'payment',
            'name' => $isPaid ? 'Payment received' : 'Refund update',
            'to' => null,
            'about' => $payment?->request->quotation->inquiry->reference,
            'note' => $payment === null ? null : Money::pesos($payment->amount)." by {$payment->method->label()}",
        ];
    }

    /**
     * @param  array{row: stdClass, payload: array<string, mixed>, command: array<string, mixed>}  $one
     * @param  array<string, mixed>  $told
     * @return array<string, mixed>
     */
    private function row(array $one, array $told): array
    {
        ['row' => $row, 'payload' => $payload, 'command' => $command] = $one;
        ['type' => $type, 'to' => $to, 'about' => $about] = $told;
        $failed = LocalTime::from(Carbon::parse($row->failed_at));
        $tries = $payload['maxTries'] ?? null;

        return [
            'id' => $row->uuid,
            'name' => $told['name'].($type === 'payment' && $about !== null ? ", {$about}" : ''),
            'to' => $to,
            'about' => $about,
            'note' => $told['note'] ?? ($type === 'payment' ? '' : implode(', ', array_filter([$to === null ? null : "To {$to}", $about]))),
            'type' => $type,
            'badge' => ['label' => self::TYPES[$type], 'tone' => self::TONES[$type]],
            'why' => self::why((string) $row->error),
            'failed' => $failed->format($failed->year === LocalTime::now()->year ? 'M j, g:i A' : 'M j, Y, g:i A'),
            'exact' => $failed->format('M j, Y, g:i A'),
            'tried' => is_int($tries) && $tries > 0 ? ($tries === 1 ? 'Once' : "{$tries} times") : null,
            'again' => $command === [] ? null : match (true) {
                $type === 'email' => 'The email is sent to '.($to ?? 'its reader').' once more.',
                $command['class'] === HandlePaymongoEvent::class => 'The payment message is read again. A payment is never counted twice.',
                $command['class'] === CloseCheckouts::class => 'The payment page is closed, so nobody can pay on it any more.',
                $type === 'notice' => 'The notification is sent once more.',
                default => 'The task runs once more.',
            },
            'drop' => match (true) {
                $type === 'email' => 'The email is never sent.'.(($told['bell'] ?? false) ? " {$to} can still open Regray and see it under the bell." : ''),
                ($command['class'] ?? null) === HandlePaymongoEvent::class => 'The payment message is not read again. First check that the payment or refund shows in the inquiry.',
                $type === 'notice' => 'The notification is never sent.',
                default => 'The task is never done.',
            },
        ];
    }

    /** From the name of the error and its first line. */
    private static function why(string $error): string
    {
        $class = strtok($error, ':') ?: '';
        $is = fn (string ...$names): bool => array_any($names, fn (string $name): bool => str_ends_with($class, $name));
        $says = fn (string $pattern): bool => preg_match($pattern, $error) === 1;

        return match (true) {
            $is('MaxAttemptsExceededException', 'TimeoutExceededException') => 'It took too long',
            $is('ModelNotFoundException') => 'What it was about is no longer there',
            $is('TransportException', 'UnexpectedResponseException') => match (true) {
                $says('/could not be established|timed out|timeout|closed unexpectedly/i') => 'The mail server did not answer',
                $says('/authenticat|\b535\b/i') => 'The mail server refused the sign-in',
                default => 'The mail server refused the email',
            },
            $is('PaymongoException') => match (true) {
                $says('/could not be reached/') => 'PayMongo did not answer',
                $says('/not set up/') => 'PayMongo is not set up',
                $says('/not finished/') => 'PayMongo has not finished this payment',
                default => 'PayMongo refused the request',
            },
            $is('BroadcastException') => 'Live updates did not answer',
            $is('QueryException', 'PDOException', 'LostConnectionException') => 'The database refused it or did not answer',
            default => 'Something went wrong. The server log has the details',
        };
    }

    /**
     * The fields of the queued command with its "class", or nothing when this
     * app did not make it.
     *
     * @return array<string, mixed>
     */
    private static function command(string $payload): array
    {
        $payload = json_decode($payload, true);
        $class = data_get($payload, 'data.commandName');
        $text = data_get($payload, 'data.command');

        if (data_get($payload, 'job') !== CallQueuedHandler::class.'@call' || ! in_array($class, self::KNOWN, true) || ! is_string($text)) {
            return [];
        }

        $fields = self::fields(@unserialize($text, ['allowed_classes' => false]));

        // The text decides what is made again, so it must say the same class.
        return ($fields['__PHP_Incomplete_Class_Name'] ?? null) === $class ? [...$fields, 'class' => $class] : [];
    }

    /** @return array<string, mixed> The fields of an object that was not made again. */
    private static function fields(mixed $object): array
    {
        $fields = [];

        foreach (is_object($object) ? (array) $object : [] as $name => $value) {
            // "\0*\0items" is the protected field items.
            $fields[(string) preg_replace('/^\0.*\0/', '', (string) $name)] = $value;
        }

        return $fields;
    }

    /** @param  array<string, mixed>  $command */
    private static function person(array $command): int
    {
        $to = self::fields($command['notifiables'] ?? null);

        return ($to['class'] ?? null) === User::class ? (int) (((array) ($to['id'] ?? []))[0] ?? 0) : 0;
    }

    /**
     * The address of a client without an account.
     *
     * @param  array<string, mixed>  $command
     */
    private static function address(array $command): ?string
    {
        $first = ((array) (self::fields($command['notifiables'] ?? null)['items'] ?? []))[0] ?? null;
        $address = self::fields($first)['routes']['mail'] ?? null;

        return is_string($address) ? $address : null;
    }

    /** @param  array<string, mixed>  $command */
    private static function inquiryOf(array $command): int
    {
        $subject = self::fields($command['notification'] ?? null)['subject'] ?? null;

        return is_string($subject) && preg_match('/^inquiry:(\d+)/', $subject, $found) === 1 ? (int) $found[1] : 0;
    }
}
