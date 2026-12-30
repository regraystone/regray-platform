<?php

use App\Jobs\HandlePaymongoEvent;
use App\Models\FailedSignIn;
use App\Services\AccountService;
use App\Services\DatabaseBackup;
use App\Services\OnlinePayments;
use App\Services\PaymentReminder;
use App\Services\PaymongoClient;
use App\Services\RefundService;
use App\Services\ScheduleReminder;
use App\Services\ShowroomBookingService;
use App\Services\SystemHealth;
use App\Services\VisitReminder;
use App\Services\WaitingWorkReminder;
use App\Support\LocalTime;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('work:remind', function (WaitingWorkReminder $reminder) {
    $this->info("{$reminder->send()} reminders sent.");
})->purpose('Remind staff of work that has waited for 24 hours');

Artisan::command('visits:expire', function (ShowroomBookingService $visits) {
    $this->info("{$visits->expirePassed()} visits expired.");
})->purpose('Close the showroom visits whose time passed before Sales approved them');

Artisan::command('visits:remind', function (VisitReminder $reminder) {
    $this->info("{$reminder->send()} reminders sent.");
})->purpose('Remind staff of the visits they go to today, and an hour before each');

Artisan::command('accounts:delete', function (AccountService $accounts) {
    $this->info("{$accounts->deleteDue()} accounts deleted.");
})->purpose('Delete the accounts their users deactivated 30 days ago');

Artisan::command('payments:remind', function (PaymentReminder $reminder) {
    $this->info("{$reminder->send()} clients reminded.");
})->purpose('Remind clients of payments they were asked for and have not made');

Artisan::command('schedules:remind', function (ScheduleReminder $reminder) {
    $this->info("{$reminder->send()} reminders sent.");
})->purpose('Remind clients of schedules they have not answered, and everyone of the dates coming tomorrow');

Artisan::command('payments:close', function (OnlinePayments $online, RefundService $refunds) {
    // First, so a page that was paid is not closed.
    $this->info("{$online->readMissed()} missed messages read again.");
    $this->info("{$online->closeOld()} old payment pages checked, {$refunds->checkSending()} refunds followed up.");
})->purpose('Read the PayMongo messages that failed again, close the payment pages whose time passed, and follow up the refunds PayMongo is sending');

Artisan::command('paymongo:webhook {url? : The address PayMongo sends to. The site itself when left out.}', function (PaymongoClient $paymongo) {
    $given = $this->argument('url');
    $url = is_string($given) ? $given : route('webhooks.paymongo');

    if (! str_starts_with($url, 'https://')) {
        $this->error('PayMongo needs an https address that it can reach from the internet.');

        return 1;
    }

    $webhook = $paymongo->createWebhook($url, HandlePaymongoEvent::TYPES);
    $this->info("PayMongo now sends its messages to {$url}.");
    $this->line('Put this in .env, once. It is not shown again:');
    $this->line('PAYMONGO_WEBHOOK_SECRET='.data_get($webhook, 'attributes.secret_key'));

    return 0;
})->purpose('Tell PayMongo where to send its payment messages');

Artisan::command('backup:database', function (DatabaseBackup $backup) {
    $isDone = $backup->run();

    if ($isDone === false) {
        $this->error((string) $backup->problem());

        return 1;
    }

    $this->info($isDone === null ? 'A backup is already running.' : 'Backed up.');

    return 0;
})->purpose('Copy the database to the private disk, and delete the copies older than 30 days');

Artisan::command('health:check', function (SystemHealth $health) {
    $health->check();
    $this->table(['Part', 'State'], array_map(fn (array $part): array => [$part['name'], $part['badge']['label']], $health->parts()));
})->purpose('Check every part of the system, and tell the Administrators of a new problem');

Schedule::command('work:remind')->hourly()->withoutOverlapping();
Schedule::command('visits:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('visits:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('payments:remind')->dailyAt('09:00')->timezone(LocalTime::ZONE)->withoutOverlapping();
Schedule::command('schedules:remind')->dailyAt('08:00')->timezone(LocalTime::ZONE)->withoutOverlapping();
Schedule::command('payments:close')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('accounts:delete')->hourly()->withoutOverlapping();
// Failed tasks are kept for 7 days, as their page says, and failed sign-ins for 30.
Schedule::command('queue:prune-failed', ['--hours' => 24 * 7])->daily();
Schedule::command('model:prune', ['--model' => [FailedSignIn::class]])->daily();
// Last, so the short ones do not wait for them. When a job is added or moved, change SystemHealth::JOBS.
Schedule::command('health:check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('backup:database')->dailyAt('02:00')->timezone(LocalTime::ZONE)->withoutOverlapping();
