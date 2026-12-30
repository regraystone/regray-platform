<?php

use App\Enums\Role;
use App\Http\Controllers\Draftsman\InquiryController;
use App\Http\Controllers\Draftsman\VisitController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

// The draftsman only reads and chats, so their pages need their role, not a permission of their own.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class, RoleMiddleware::using(Role::Draftsman)])
    ->prefix('draftsman')->name('draftsman.')->group(function () {
        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        Route::get('visits', VisitController::class)->name('visits');
    });
