<?php

use App\Enums\Permission;
use App\Http\Controllers\Operations\InquiryController;
use App\Http\Controllers\Operations\JobOrderController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class, 'can:'.Permission::JobOrdersCreate->value])
    ->prefix('operations')->name('operations.')->group(function () {
        Route::get('job-orders', [JobOrderController::class, 'index'])->name('job-orders');
        Route::get('job-orders/{inquiry}', [JobOrderController::class, 'show'])->name('job-orders.show');
        Route::post('job-orders/{inquiry}', [JobOrderController::class, 'store'])->name('job-orders.store');
        Route::delete('job-orders/{inquiry}/file', [JobOrderController::class, 'destroyFile'])->name('job-orders.file.destroy');

        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
    });
