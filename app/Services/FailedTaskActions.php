<?php

namespace App\Services;

use App\Exceptions\ActionBlocked;
use App\Models\PaymongoWebhookEvent;
use App\Models\User;
use App\Queries\FailedTasks;
use Illuminate\Contracts\Queue\Factory as Queues;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Tries failed tasks again, or dismisses them. Trying a payment message again
 * is safe: App\Jobs\HandlePaymongoEvent leaves one that was handled, and
 * App\Services\OnlinePayments counts a payment once. Closing a payment page
 * that is closed does nothing.
 */
class FailedTaskActions
{
    public function __construct(private readonly AuditLogger $audit, private readonly FailedTasks $tasks, private readonly Queues $queues) {}

    /**
     * @param  string|null  $id  Null for every task.
     * @return int How many go back to the worker.
     */
    public function retry(User $by, ?string $id): int
    {
        return DB::transaction(function () use ($by, $id): int {
            // Locked, so two Administrators do not send the same email twice.
            $rows = FailedTasks::open()->when($id !== null, fn ($query) => $query->where('uuid', $id))->orderBy('id')->lockForUpdate()->get(['uuid', 'connection', 'payload']);

            if ($id !== null && $rows->isEmpty()) {
                throw new ActionBlocked('This task is not in the list any more.');
            }

            $ready = $rows->filter(fn (object $row): bool => FailedTasks::isOurs($row->payload)
                // Without a worker, the queue would drop it silently.
                && ! $this->queues->connection($row->connection) instanceof SyncQueue);

            if ($ready->isEmpty()) {
                throw new ActionBlocked($id === null ? 'No task here can be tried again.' : 'This task cannot be tried again from here.');
            }

            $this->audit->record($by, 'system.task_retried', $by, ['task' => [null, $this->names($ready->pluck('uuid')->all())]]);
            // Last, as it cannot be taken back: gives each to its own queue, and takes it off the list.
            Artisan::call('queue:retry', ['id' => $ready->pluck('uuid')->all()]);

            return $ready->count();
        });
    }

    public function dismiss(User $by, string $id): void
    {
        DB::transaction(function () use ($by, $id): void {
            $row = FailedTasks::open()->where('uuid', $id)->lockForUpdate()->first(['payload']);

            if ($row === null) {
                throw new ActionBlocked('This task is not in the list any more.');
            }

            $name = $this->names([$id]);
            DB::table('failed_jobs')->where('uuid', $id)->delete();
            // Or the scheduler would go on reading it.
            PaymongoWebhookEvent::query()->whereKey(FailedTasks::eventId($row->payload))->whereNull('processed_at')->update(['processed_at' => now()]);
            $this->audit->record($by, 'system.task_dismissed', $by, ['task' => [$name, null]]);
        });
    }

    /** @param  array<int, string>  $ids */
    private function names(array $ids): string
    {
        return $this->tasks->all()->whereIn('id', $ids)
            ->map(fn (array $task): string => $task['name'].($task['note'] === '' ? '' : " ({$task['note']})"))->implode('; ');
    }
}
