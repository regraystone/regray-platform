<?php

namespace App\Jobs;

use App\Services\DatabaseBackup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Back up now" on the System health page. A queue gives a long job out again
 * after a while: the second one finds the first at work and stops.
 */
class BackUpDatabase implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = DatabaseBackup::LIMIT + 30;

    public function handle(DatabaseBackup $backup): void
    {
        $backup->run();
    }
}
