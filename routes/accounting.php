<?php

use App\Enums\Permission;
use App\Http\Controllers\Accounting\InquiryController;
use App\Http\Controllers\Accounting\PaymentController;
use App\Http\Controllers\Accounting\RefundController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class, 'can:'.Permission::PaymentsManage->value])
    ->prefix('accounting')->name('accounting.')->group(function () {
        Route::get('payments', [PaymentController::class, 'index'])->name('payments');
        Route::post('inquiries/{inquiry}/request', [PaymentController::class, 'ask'])->name('payments.ask');
        Route::post('requests/{paymentRequest}/remind', [PaymentController::class, 'remind'])->name('payments.remind');
        Route::post('requests/{paymentRequest}/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('payments/{payment}/clear', [PaymentController::class, 'clear'])->name('payments.clear');
        Route::post('payments/{payment}/correct', [PaymentController::class, 'correct'])->name('payments.correct');
        Route::post('payments/{payment}/files', [PaymentController::class, 'attach'])->name('payments.attach');

        Route::get('refunds', [RefundController::class, 'index'])->name('refunds');
        Route::post('refunds/{refund}/online', [RefundController::class, 'online'])->name('refunds.online');
        Route::post('refunds/{refund}', [RefundController::class, 'store'])->name('refunds.store');

        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
    });
