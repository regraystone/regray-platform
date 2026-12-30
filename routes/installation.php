<?php

use App\Enums\Permission;
use App\Http\Controllers\Installation\AssignmentController;
use App\Http\Controllers\Installation\InquiryController;
use App\Http\Controllers\Installation\InstallerController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('installation')->name('installation.')->group(function () {
        Route::middleware('can:'.Permission::InstallersAssign->value)->group(function () {
            Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments');
            Route::get('assignments/{inquiry}', [AssignmentController::class, 'show'])->name('assignments.show');
            Route::post('assignments/{inquiry}/installer', [AssignmentController::class, 'assign'])->name('assignments.assign');
            Route::post('assignments/{inquiry}/check', [AssignmentController::class, 'check'])->name('assignments.check');

            Route::post('assignments/{inquiry}/supplies', [AssignmentController::class, 'addSupply'])->name('supplies.store');
            Route::patch('assignments/{inquiry}/supplies/{supply}', [AssignmentController::class, 'updateSupply'])->name('supplies.update');
            Route::delete('assignments/{inquiry}/supplies/{supply}', [AssignmentController::class, 'removeSupply'])->name('supplies.destroy');
            Route::post('assignments/{inquiry}/materials', [AssignmentController::class, 'submit'])->name('materials.submit');

            Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
            Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        });

        Route::middleware('can:'.Permission::InstallersManage->value)->group(function () {
            Route::get('installers', [InstallerController::class, 'index'])->name('installers');
            Route::post('installers', [InstallerController::class, 'store'])->name('installers.store');
            Route::get('installers/{installer}', [InstallerController::class, 'show'])->name('installers.show');
            Route::patch('installers/{installer}', [InstallerController::class, 'update'])->name('installers.update');
        });
    });
