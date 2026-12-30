<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Closure;
use Cron\CronExpression;
use Illuminate\Contracts\Queue\Factory as Queues;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/**
 * Whether every part of the system works. The parts are checked every five
 * minutes by the scheduler, and when the Administrator asks. A page only reads
 * the last result, so it never waits on a slow check, and a result that is too
 * old is shown as not checked.
 */
class SystemHealth
{
    private const string PARTS = 'health.parts';

    private const string TOLD = 'health.told';

    private const string WORKER = 'health.worker';

    /** Older results say nothing about now. */
    private const int FRESH_MINUTES = 15;

    /** A part that takes longer than this many seconds is slow. */
    private const int SLOW = 3;

    /** The name of each part, and what it does. */
    private const array SERVICES = [
        'database' => ['Website and database', 'Everything people see and save'],
        'live' => ['Live updates', 'Messages that appear without reloading'],
        'work' => ['Background work', 'Emails, notifications and backups'],
        'payments' => ['Online payments', 'Messages from PayMongo'],
        'email' => ['Email', 'Sends mail to clients and staff'],
        'storage' => ['File storage', 'Photos, drawings and receipts'],
    ];

    /** The scheduler's jobs, with when each runs, as in routes/console.php. */
    public const array JOBS = [
        ['Remind staff of waiting work', ['work:remind'], '0 * * * *'],
        ['Remind of visits, and close missed ones', ['visits:remind', 'visits:expire'], '*/5 * * * *'],
        ['Close old payment pages', ['payments:close'], '*/5 * * * *'],
        ['Remind clients of payments', ['payments:remind'], '0 9 * * *'],
        ['Remind clients of schedules', ['schedules:remind'], '0 8 * * *'],
        ['Delete closed client accounts', ['accounts:delete'], '0 * * * *'],
        ['Back up the database', ['backup:database'], '0 2 * * *'],
    ];

    private const array STATES = [
        'working' => ['label' => 'Working', 'tone' => 'green'],
        'slow' => ['label' => 'Slow', 'tone' => 'amber'],
        'down' => ['label' => 'Not working', 'tone' => 'rose'],
        'off' => ['label' => 'Not set up', 'tone' => 'slate'],
        'unknown' => ['label' => 'Not checked', 'tone' => 'slate'],
    ];

    public function __construct(private readonly DatabaseBackup $backup, private readonly PaymongoClient $paymongo) {}

    /**
     * Each part as it was at the last check.
     *
     * @return list<array{key: string, name: string, does: string, state: string, badge: array{label: string, tone: string}, note: string|null, checked: string|null}>
     */
    public function parts(): array
    {
        $saved = $this->saved();
        $isFresh = $saved !== null && $saved['at'] >= now()->subMinutes(self::FRESH_MINUTES)->getTimestamp();

        return array_map(function (string $key) use ($saved, $isFresh): array {
            [$state, $note] = $isFresh ? ($saved['parts'][$key] ?? ['unknown', null]) : ['unknown', null];

            return [
                'key' => $key,
                'name' => self::SERVICES[$key][0],
                'does' => self::SERVICES[$key][1],
                'state' => $state,
                'badge' => self::STATES[$state],
                'note' => $note,
                'checked' => $saved === null ? null : LocalTime::clock(CarbonImmutable::createFromTimestamp($saved['at'])),
            ];
        }, array_keys(self::SERVICES));
    }

    /** "Dec 29, 2026, 1:55 PM", or null before the first check. */
    public function checkedAt(): ?string
    {
        $saved = $this->saved();

        return $saved === null ? null : self::exact($saved['at']);
    }

    /**
     * The scheduler's jobs with their last run.
     *
     * @return list<array{name: string, runs: string, last: string|null, badge: array{label: string, tone: string}}>
     */
    public function jobs(): array
    {
        return array_values(array_map(function (array $job): array {
            [$name, $commands, $cron] = $job;
            $runs = array_map(fn (string $command): ?array => Cache::get(self::jobKey($command)), $commands);
            // Of two commands in one row, the one that ran longer ago tells how it goes.
            $last = in_array(null, $runs, true) ? null : collect($runs)->sortBy('at')->first();
            // A run may start a little late, so the time before last counts for ten minutes.
            $due = (new CronExpression($cron))->getPreviousRunDate(LocalTime::now()->subMinutes(10)->toDateTime(), 0, true, LocalTime::ZONE)->getTimestamp();

            return [
                'name' => $name,
                'runs' => match ($cron) {
                    '0 * * * *' => 'Every hour',
                    '*/5 * * * *' => 'Every 5 minutes',
                    default => 'Daily, '.LocalTime::parse('today', explode(' ', $cron)[1].':00')->format('g:i A'),
                },
                'last' => $last === null ? null : self::when($last['at']),
                'badge' => match (true) {
                    $last === null => ['label' => 'Not run yet', 'tone' => 'slate'],
                    // One that is still at work is not late.
                    $last['at'] < $due && ! (in_array('backup:database', $commands, true) && $this->backup->isRunning()),
                    collect($runs)->contains('ok', false) => self::STATES['down'],
                    default => self::STATES['working'],
                },
            ];
        }, self::JOBS));
    }

    /** @return array{last: string|null, problem: string|null, running: bool, keep: int} */
    public function backup(): array
    {
        return ['last' => $this->backup->last(), 'problem' => $this->backup->problem(), 'running' => $this->backup->isRunning(), 'keep' => DatabaseBackup::KEEP_DAYS];
    }

    /** Checks every part now, and keeps the result for the pages. */
    public function check(): void
    {
        $parts = [
            'database' => $this->try(fn () => DB::select('select 1')),
            'live' => $this->live(),
            'work' => $this->work(),
            'payments' => $this->payments(),
            'email' => $this->email(),
            'storage' => $this->try(fn () => $this->store()),
        ];

        Cache::forever(self::PARTS, ['at' => now()->getTimestamp(), 'parts' => $parts]);
        $this->tell();
    }

    /** A queue worker is at work. Heard from App\Providers\AppServiceProvider. */
    public static function workerSeen(): void
    {
        static $last = 0;

        // The worker looks for work every few seconds.
        if (now()->getTimestamp() - $last >= 60) {
            $last = now()->getTimestamp();
            Cache::forever(self::WORKER, $last);
        }
    }

    /**
     * The scheduler ran a command.
     *
     * shortcut: kept in the cache, so clearing it shows "Not run yet" until the next run; use a table if that matters.
     */
    public static function jobRan(?string $command, bool $ok): void
    {
        $name = Str::match('/\bartisan[\'"]?\s+([a-z:-]+)/', (string) $command);

        if ($name !== '') {
            Cache::forever(self::jobKey($name), ['at' => now()->getTimestamp(), 'ok' => $ok]);
        }
    }

    /**
     * Reverb answers on its own address.
     *
     * @return array{0: string, 1: string|null}
     */
    private function live(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return ['off', 'Reverb is not used on this server.'];
        }

        $options = (array) config('broadcasting.connections.reverb.options');

        return $this->try(fn () => Http::connectTimeout(3)->timeout(5)->get("{$options['scheme']}://{$options['host']}:{$options['port']}/up")->throw());
    }

    /** @return array{0: string, 1: string|null} */
    private function work(): array
    {
        if (app(Queues::class)->connection() instanceof SyncQueue) {
            return ['off', 'Work is done at once, without a worker.'];
        }

        // A long backup keeps a worker busy, so it is not heard meanwhile.
        return (int) Cache::get(self::WORKER) >= now()->subMinutes(5)->getTimestamp() || $this->backup->isRunning()
            ? ['working', null]
            : ['down', 'No worker was at work in the last 5 minutes.'];
    }

    /** @return array{0: string, 1: string|null} */
    private function payments(): array
    {
        if (blank(config('services.paymongo.secret_key')) || blank(config('services.paymongo.webhook_secret'))) {
            return ['off', 'The PayMongo keys are not set.'];
        }

        return $this->try(fn () => $this->paymongo->sendsMessages() ?: throw new RuntimeException('PayMongo is not told to send its messages here.'));
    }

    /**
     * Signs in to the mail server without sending anything.
     *
     * @return array{0: string, 1: string|null}
     */
    private function email(): array
    {
        try {
            $transport = Mail::mailer()->getSymfonyTransport();
        } catch (Throwable) {
            return ['down', null];
        }

        if (in_array((string) $transport, ['log', 'array'], true)) {
            return ['off', 'Emails are only written to a log.'];
        }

        // shortcut: only a mail server is checked, add the service's own check when mail goes through one such as SES.
        if (! $transport instanceof SmtpTransport) {
            return ['unknown', 'This mail service cannot be checked from here.'];
        }

        $stream = $transport->getStream();

        if (method_exists($stream, 'setTimeout')) {
            $stream->setTimeout(5);
        }

        return $this->try(function () use ($transport): void {
            $transport->start();
            $transport->stop();
        });
    }

    /** Writes, reads and removes a small file where private files and the website's pictures go. */
    private function store(): void
    {
        foreach ([PrivateFiles::DISK, 'public'] as $name) {
            $disk = Storage::disk($name);
            $file = 'health-'.Str::random(20).'.txt';

            try {
                if (! $disk->put($file, $file) || $disk->get($file) !== $file) {
                    throw new RuntimeException('A file could not be saved.');
                }
            } finally {
                $disk->delete($file);
            }
        }
    }

    /**
     * @param  Closure(): mixed  $check
     * @return array{0: string, 1: string|null}
     */
    private function try(Closure $check): array
    {
        $start = microtime(true);

        try {
            $check();
        } catch (Throwable $exception) {
            report($exception);

            return ['down', null];
        }

        return [microtime(true) - $start > self::SLOW ? 'slow' : 'working', null];
    }

    /** Tells the Administrators of each new problem, once. */
    private function tell(): void
    {
        $bad = [
            ...collect($this->parts())->where('state', 'down')->pluck('name'),
            ...collect($this->jobs())->where('badge.label', self::STATES['down']['label'])->pluck('name'),
            ...($this->backup->problem() === null ? [] : ['Backup']),
        ];
        $new = array_values(array_diff($bad, (array) Cache::get(self::TOLD, [])));
        Cache::forever(self::TOLD, $bad);

        if ($new !== []) {
            // At once and only under the bell: the queue or the email may be what stopped.
            Notification::sendNow(
                User::role(Role::Administrator->value)->active()->get(),
                new WorkNotice('system.problem', 'A part of the system needs a look', 'Not working: '.implode(', ', $new).'.', route('admin.health', absolute: false)),
                ['database'],
            );
        }
    }

    /** @return array{at: int, parts: array<string, array{0: string, 1: string|null}>}|null */
    private function saved(): ?array
    {
        return Cache::get(self::PARTS);
    }

    private static function jobKey(string $command): string
    {
        return "health.job.{$command}";
    }

    /** "1:00 PM", with the day when it was not today. */
    private static function when(int $at): string
    {
        $time = CarbonImmutable::createFromTimestamp($at);

        return LocalTime::since($time) === 'today' ? LocalTime::clock($time) : LocalTime::shortDay($time).', '.LocalTime::clock($time);
    }

    private static function exact(int $at): string
    {
        return LocalTime::from(CarbonImmutable::createFromTimestamp($at))->format('M j, Y, g:i A');
    }
}
