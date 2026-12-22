<?php

use App\Enums\Permission;
use App\Http\Controllers\Owner\ApprovalController;
use App\Http\Controllers\Owner\AuditLogController;
use App\Http\Controllers\Owner\BackupController;
use App\Http\Controllers\Owner\InquiryController;
use App\Http\Controllers\Owner\RefundController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use App\Models\Quotation;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('owner')->name('owner.')->group(function () {
        // The owner's backup opens these too.
        Route::middleware('can:viewWaiting,'.Quotation::class)->group(function () {
            Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals');
            Route::get('approvals/{quotation}', [ApprovalController::class, 'show'])->name('approvals.show');
            Route::post('approvals/{quotation}', [ApprovalController::class, 'decide'])->name('approvals.decide');
            Route::get('approvals/refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');
            Route::post('approvals/refunds/{refund}', [RefundController::class, 'decide'])->name('refunds.decide');
        });

        Route::middleware('can:'.Permission::ApprovalsNameBackup->value)->group(function () {
            Route::post('backup', [BackupController::class, 'store'])->name('backup.store');
            Route::delete('backup', [BackupController::class, 'destroy'])->name('backup.destroy');
        });

        Route::middleware('can:'.Permission::InquiriesViewAll->value)->group(function () {
            Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
            Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        });

        Route::get('reports', ReportController::class)->middleware('can:'.Permission::ReportsView->value)->name('reports');

        Route::middleware('can:'.Permission::AuditView->value)->group(function () {
            Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log');
            Route::get('audit-log/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1,audit-export')->name('audit-log.export');
        });
    });
