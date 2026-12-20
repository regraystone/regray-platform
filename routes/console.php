<?php

use App\Services\AccountService;
use App\Services\ShowroomBookingService;
use App\Services\VisitReminder;
use App\Services\WaitingWorkReminder;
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

Schedule::command('work:remind')->hourly()->withoutOverlapping();
Schedule::command('visits:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('visits:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('accounts:delete')->hourly()->withoutOverlapping();
