<?php

use App\Http\Controllers\Client\CalendarController;
use App\Http\Controllers\Client\ScheduleController;
use App\Http\Controllers\Client\SiteVisitController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Support\Facades\Route;

/*
 * The client's own pages. Each shows only what is theirs, so they need no
 * permission.
 */
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])
    ->prefix('my')->name('client.')->group(function () {
        Route::get('calendar', CalendarController::class)->name('calendar');
        Route::get('schedules/{inquiry}', [ScheduleController::class, 'show'])->name('schedules.show');
        Route::post('schedules/{inquiry}/{schedule}', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::post('visits/{siteVisit}', [SiteVisitController::class, 'store'])->name('visits.store');
    });
