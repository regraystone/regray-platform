<?php

namespace App\Services;

use App\Support\LocalTime;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies of the whole database, made by pg_dump every night and when the
 * Administrator asks. They stay on the private disk, outside every page and
 * link of the site. Restore one with pg_restore.
 */
class DatabaseBackup
{
    public const string FOLDER = 'backups';

    public const int KEEP_DAYS = 30;

    /** The longest one backup may take, in seconds. */
    public const int LIMIT = 1_800;

    private const string RESULT = 'health.backup';

    private const string RUNNING = 'health.backup.running';

    /** Makes a backup. False when it failed, which the System health page says. Null when another is already running: two never run at once. */
    public function run(): ?bool
    {
        if (! Cache::add(self::RUNNING, true, self::LIMIT + 60)) {
            return null;
        }

        try {
            $problem = $this->dump();
        } catch (Throwable $exception) {
            report($exception);
            $problem = 'The backup did not finish. The server log says why.';
        } finally {
            Cache::forget(self::RUNNING);
        }

        // shortcut: the result of a failed backup is lost when the cache is cleared; the files themselves still tell the last good one.
        Cache::forever(self::RESULT, ['at' => now()->getTimestamp(), 'problem' => $problem]);

        return $problem === null;
    }

    public function isRunning(): bool
    {
        return Cache::has(self::RUNNING);
    }

    /** What went wrong the last time, or null when it went well or none was made. */
    public function problem(): ?string
    {
        return Cache::get(self::RESULT)['problem'] ?? null;
    }

    /** "Dec 29, 2026, 2:00 AM" for the newest backup on the disk, or null without one. */
    public function last(): ?string
    {
        $times = array_map($this->disk()->lastModified(...), $this->files());

        return $times === [] ? null : LocalTime::now()->setTimestamp(max($times))->format('M j, Y, g:i A');
    }

    /** @return string|null What went wrong. */
    private function dump(): ?string
    {
        $disk = $this->disk();
        $disk->makeDirectory(self::FOLDER);
        $name = self::FOLDER.'/regray-'.LocalTime::now()->format('Y-m-d-His').'.dump';
        $part = "{$name}.part";
        $connection = DB::connection();
        $setting = fn (string $key): string => (string) $connection->getConfig($key);

        try {
            // Only this app may read it, from the first byte.
            $disk->put($part, '');
            @chmod($disk->path($part), 0600);
            $result = Process::timeout(self::LIMIT)
                // The password goes in the environment: a command line can be read by others on the server.
                ->env(['PGPASSWORD' => $setting('password'), 'PGSSLMODE' => $setting('sslmode') ?: 'prefer'])
                ->run([
                    config()->string('database.pg_dump'), '--format=custom', '--no-owner', '--no-password',
                    '--host='.$setting('host'), '--port='.$setting('port'), '--username='.$setting('username'),
                    '--file='.$disk->path($part), $setting('database'),
                ]);

            if ($result->failed()) {
                Log::error('The database backup failed.', ['exit' => $result->exitCode(), 'output' => Str::limit(trim($result->errorOutput()), 1_000)]);

                return $result->exitCode() === 127 || preg_match('/not recognized|not found|cannot find|no such file/i', $result->errorOutput()) === 1
                    ? 'The backup program, pg_dump, is not on the server.'
                    : 'The backup did not finish. The server log says why.';
            }

            if (! $disk->exists($part) || $disk->size($part) === 0) {
                return 'The backup came out empty.';
            }

            $disk->move($part, $name);
        } finally {
            $disk->delete($part);
        }

        // Only after a good one, so failing for a month never removes the last copies.
        $oldest = now()->subDays(self::KEEP_DAYS)->getTimestamp();
        $disk->delete(array_filter($this->files(), fn (string $file): bool => $file !== $name && $disk->lastModified($file) < $oldest));

        // What a backup that was stopped halfway left behind.
        $disk->delete(array_filter($disk->files(self::FOLDER), fn (string $file): bool => str_ends_with($file, '.part') && $disk->lastModified($file) < now()->subDay()->getTimestamp()));

        return null;
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_values(array_filter($this->disk()->files(self::FOLDER), fn (string $file): bool => str_ends_with($file, '.dump')));
    }

    private function disk(): Filesystem
    {
        return Storage::disk(PrivateFiles::DISK);
    }
}
