<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\Staff\CalendarController;
use App\Http\Controllers\Staff\InboxController;
use App\Http\Controllers\Staff\InquiryEditController;
use App\Http\Controllers\Staff\MessageController;
use App\Http\Controllers\Staff\PlaceController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

/* What every staff role shares. Each role's own pages are in its own file. */
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])->group(function () {
    // Private files open only for whoever may see them, through a link that expires.
    Route::get('files/{file}', PrivateFileController::class)->middleware('signed')->name('files.show');

    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');

    // Any staff role, and no client. Each page checks its own permission.
    Route::middleware(RoleMiddleware::using(Role::cases()))->prefix('staff')->name('staff.')->group(function () {
        Route::get('inbox', [InboxController::class, 'index'])->name('inbox');
        Route::post('inbox/staff', [InboxController::class, 'openStaffChat'])->middleware('can:'.Permission::ChatsDirect->value)->name('inbox.staff');
        Route::post('inbox/{conversation}/messages', [InboxController::class, 'send'])->middleware('throttle:60,1')->name('inbox.send');
        Route::post('inbox/{conversation}/ask-for-form', [InboxController::class, 'askForForm'])->name('inbox.ask-for-form');

        Route::post('inbox/{conversation}/typing', [MessageController::class, 'typing'])->middleware('throttle:60,1')->name('inbox.typing');
        Route::post('inbox/{conversation}/mute', [MessageController::class, 'mute'])->name('inbox.mute');
        Route::put('messages/{message}', [MessageController::class, 'update'])->name('messages.update');
        Route::delete('messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::post('notifications/email', [NotificationController::class, 'email'])->name('notifications.email');

        Route::get('calendar', CalendarController::class)->name('calendar');

        Route::get('inquiries/{inquiry}/edit', [InquiryEditController::class, 'edit'])->name('inquiries.edit');
        // A post, since PHP only reads uploaded files from one.
        Route::post('inquiries/{inquiry}', [InquiryEditController::class, 'update'])->name('inquiries.update');

        // The lists an address is picked from.
        Route::get('places/cities', [PlaceController::class, 'cities'])->name('places.cities');
        Route::get('places/barangays', [PlaceController::class, 'barangays'])->name('places.barangays');
        Route::get('places/match', [PlaceController::class, 'match'])->name('places.match');
    });
});
