<?php

use App\Enums\Permission;
use App\Http\Controllers\Records\ApprovalController;
use App\Http\Controllers\Records\CheckController;
use App\Http\Controllers\Records\InquiryController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('records')->name('records.')->group(function () {
        Route::middleware('can:'.Permission::OrdersVerify->value)->group(function () {
            Route::get('checks', [CheckController::class, 'index'])->name('checks');
            Route::get('checks/{inquiry}', [CheckController::class, 'show'])->name('checks.show');
            Route::post('checks/{inquiry}', [CheckController::class, 'store'])->name('checks.store');

            Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
            Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        });

        Route::middleware('can:'.Permission::ApprovalsRecord->value)->group(function () {
            Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals');
            Route::post('approvals', [ApprovalController::class, 'store'])->name('approvals.store');
        });
    });
