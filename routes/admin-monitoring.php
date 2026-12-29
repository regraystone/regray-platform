<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\FailedTaskController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\SignInController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// How the system is doing.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:'.Permission::SystemMonitor->value)->group(function () {
            Route::get('sign-ins', [SignInController::class, 'index'])->name('sign-ins');
            Route::delete('sign-ins/{user}', [SignInController::class, 'destroy'])->name('sign-ins.destroy');
            Route::get('failed-tasks', [FailedTaskController::class, 'index'])->name('failed');
            Route::post('failed-tasks/retry/{id?}', [FailedTaskController::class, 'retry'])->whereUuid('id')->name('failed.retry');
            Route::delete('failed-tasks/{id}', [FailedTaskController::class, 'destroy'])->whereUuid('id')->name('failed.destroy');
            Route::get('health', [HealthController::class, 'index'])->name('health');
            Route::post('health/check', [HealthController::class, 'check'])->middleware('throttle:10,1,health-check')->name('health.check');
            Route::post('health/backup', [HealthController::class, 'backUp'])->middleware('throttle:3,10,backup')->name('health.backup');
        });
    });
