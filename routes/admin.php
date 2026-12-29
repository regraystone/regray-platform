<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\LegalController;
use App\Http\Controllers\Admin\PeopleController;
use App\Http\Controllers\Admin\PriceController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// The Administrator's own pages. They also open every other staff page.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        // Every approval waits here. Each opens on the page that gives it, which checks the step.
        Route::middleware('can:'.Permission::ApprovalsNameBackup->value)->group(function () {
            Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals');
            Route::post('backup', [BackupController::class, 'store'])->name('backup.store');
            Route::delete('backup/{owner}', [BackupController::class, 'destroy'])->name('backup.destroy');
        });

        Route::get('people', [PeopleController::class, 'index'])->middleware('can:'.Permission::LeadsReassign->value)->name('people');
        Route::middleware('can:'.Permission::ClientsLink->value)->group(function () {
            Route::post('people/links/{client}/{user}', [PeopleController::class, 'link'])->name('people.link');
            Route::post('people/links/{client}/{user}/dismiss', [PeopleController::class, 'dismiss'])->name('people.dismiss');
        });
        Route::middleware('can:'.Permission::LeadsReassign->value)->group(function () {
            Route::get('people/leads', [PeopleController::class, 'leads'])->name('people.leads');
            Route::post('people/leads/{lead}/move', [PeopleController::class, 'moveLead'])->name('people.move');
        });
        Route::middleware('can:'.Permission::InquiriesReplaceStaff->value)->group(function () {
            Route::get('people/inquiries', [PeopleController::class, 'inquiries'])->name('people.inquiries');
            Route::post('people/inquiries/{inquiry}/replace', [PeopleController::class, 'replace'])->name('people.replace');
        });

        Route::middleware('can:'.Permission::AccountsManage->value)->group(function () {
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts');
            Route::post('accounts', [AccountController::class, 'store'])->middleware('throttle:30,1')->name('accounts.store');
            Route::get('accounts/{user}', [AccountController::class, 'show'])->name('accounts.show');
            Route::put('accounts/{user}', [AccountController::class, 'update'])->name('accounts.update');
            Route::post('accounts/{user}/password', [AccountController::class, 'resetPassword'])->middleware('throttle:10,1')->name('accounts.password');
            Route::post('accounts/{user}/deactivate', [AccountController::class, 'deactivate'])->name('accounts.deactivate');
            Route::post('accounts/{user}/reactivate', [AccountController::class, 'reactivate'])->name('accounts.reactivate');

            Route::get('roles', [RoleController::class, 'index'])->name('roles');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');

            Route::get('settings', [SettingsController::class, 'index'])->name('settings');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

            Route::get('settings/legal', [LegalController::class, 'index'])->name('legal');
            Route::post('settings/legal/{type}/draft', [LegalController::class, 'draft'])->name('legal.draft');
            Route::post('settings/legal/{type}/publish', [LegalController::class, 'publish'])->name('legal.publish');
        });

        Route::middleware('can:'.Permission::CatalogManage->value)->group(function () {
            Route::get('prices', [PriceController::class, 'index'])->name('prices');
            Route::post('prices', [PriceController::class, 'store'])->name('prices.store');

            Route::get('holidays', [HolidayController::class, 'index'])->name('holidays');
            Route::post('holidays', [HolidayController::class, 'store'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
        });
    });
