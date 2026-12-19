<?php

use App\Services\ShowroomBookingService;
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

Schedule::command('work:remind')->hourly()->withoutOverlapping();
Schedule::command('visits:expire')->everyFiveMinutes()->withoutOverlapping();
