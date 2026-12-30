<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\Catalog\RestoreController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use App\Services\Catalog\CatalogRestore;
use Illuminate\Support\Facades\Route;

// The Administrator's own pages. They also open every other staff page.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        // Every approval waits here. Each answer goes to the route of its own role, which checks the step.
        Route::middleware('can:'.Permission::ApprovalsNameBackup->value)->group(function () {
            Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals');
            Route::post('backup', [BackupController::class, 'store'])->name('backup.store');
            Route::delete('backup/{owner}', [BackupController::class, 'destroy'])->name('backup.destroy');
        });

        Route::middleware('can:'.Permission::AccountsManage->value)->group(function () {
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts');
            Route::post('accounts', [AccountController::class, 'store'])->middleware('throttle:30,1,account-create')->name('accounts.store');
            Route::put('accounts/{user}', [AccountController::class, 'update'])->name('accounts.update');
            Route::post('accounts/{user}/password', [AccountController::class, 'resetPassword'])->middleware('throttle:10,1,account-password')->name('accounts.password');
            Route::delete('accounts/{user}/two-factor', [AccountController::class, 'turnOffTwoFactor'])->name('accounts.two-factor');
            Route::post('accounts/{user}/deactivate', [AccountController::class, 'deactivate'])->name('accounts.deactivate');
            Route::post('accounts/{user}/reactivate', [AccountController::class, 'reactivate'])->name('accounts.reactivate');

            Route::get('roles', [RoleController::class, 'index'])->name('roles');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        });

        Route::middleware('can:'.Permission::CatalogManage->value)->group(function () {
            Route::get('holidays', [HolidayController::class, 'index'])->name('holidays');
            Route::post('holidays', [HolidayController::class, 'store'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
            Route::post('holidays/{id}/restore', [HolidayController::class, 'restore'])->whereNumber('id')->name('holidays.restore');

            // Brings back an archived item of any catalog page.
            Route::post('catalog/restore/{type}/{id}', RestoreController::class)->whereIn('type', CatalogRestore::types())->whereNumber('id')->name('catalog.restore');
        });
    });
