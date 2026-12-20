<?php

use App\Http\Controllers\Settings\EmailPreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
 * The user's own account, laid out as in Regray: the Profile hub, the Settings
 * hub under it, Account & Security, and the password and two-factor page under
 * that. Managing one's own account needs no permission. Each limit is named,
 * because unnamed ones share one count per user, with the inbox as well.
 */
Route::middleware(['auth', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])->group(function () {
    // The old addresses, kept for bookmarks.
    Route::redirect('settings', '/profile');
    Route::redirect('settings/profile', '/profile/account-security');
    Route::redirect('settings/security', '/profile/account-security/security');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('profile/settings', [ProfileController::class, 'settings'])->name('profile.settings');

    Route::get('profile/account-security', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile/account-security', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('profile/account-security/email-preferences', [EmailPreferencesController::class, 'update'])
        ->middleware('throttle:6,1,email-switch')
        ->name('email-preferences.update');
});

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])->group(function () {
    Route::delete('profile/account-security', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('profile/account-security/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('profile/account-security/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1,password')
        ->name('user-password.update');
});
