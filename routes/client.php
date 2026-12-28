<?php

use App\Http\Controllers\Client\ScheduleController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Support\Facades\Route;

/*
 * The client's own pages, inside the website. Each checks that the inquiry is
 * theirs, so they need no permission.
 */
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])
    ->prefix('my')->name('client.')->group(function () {
        Route::get('schedules/{inquiry}', [ScheduleController::class, 'show'])->name('schedules.show');
        Route::post('schedules/{inquiry}/{schedule}', [ScheduleController::class, 'store'])->name('schedules.store');
    });
