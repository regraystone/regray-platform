<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\LegalController;
use App\Http\Controllers\Admin\LimitController;
use App\Http\Controllers\Admin\TermController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// The rules the Administrator sets.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:'.Permission::AccountsManage->value)->group(function () {
            Route::get('terms', [TermController::class, 'index'])->name('terms');
            Route::post('terms', [TermController::class, 'store'])->name('terms.store');
            Route::put('terms/{term}', [TermController::class, 'update'])->whereNumber('term')->name('terms.update');
            Route::post('terms/{term}/move', [TermController::class, 'move'])->whereNumber('term')->name('terms.move');
            Route::delete('terms/{term}', [TermController::class, 'destroy'])->whereNumber('term')->name('terms.destroy');
            Route::get('limits', [LimitController::class, 'index'])->name('limits');
            Route::put('limits', [LimitController::class, 'update'])->name('limits.update');
            Route::get('legal', [LegalController::class, 'index'])->name('legal');
            Route::post('legal/{type}/draft', [LegalController::class, 'draft'])->name('legal.draft');
            Route::post('legal/{type}/publish', [LegalController::class, 'publish'])->name('legal.publish');
        });
    });
