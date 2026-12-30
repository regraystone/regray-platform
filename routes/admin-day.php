<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\HomeController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// The Administrator’s first page.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:'.Permission::AccountsManage->value)->group(function () {
            Route::get('home', [HomeController::class, 'index'])->name('home');
        });
    });
