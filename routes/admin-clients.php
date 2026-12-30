<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\ReassignmentController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// The Administrator’s client pages.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:'.Permission::ClientsLink->value)->group(function () {
            Route::get('clients', [ClientController::class, 'index'])->name('clients');
            Route::post('clients/{client}/link/{user}', [ClientController::class, 'link'])->name('clients.link');
            Route::post('clients/{client}/separate/{user}', [ClientController::class, 'separate'])->name('clients.separate');
        });
        Route::post('leads/{lead}/move', [ReassignmentController::class, 'lead'])->middleware('can:'.Permission::LeadsReassign->value)->name('leads.move');
        Route::post('inquiries/{inquiry}/team', [ReassignmentController::class, 'team'])->middleware('can:'.Permission::InquiriesReplaceStaff->value)->name('inquiries.team');
    });
