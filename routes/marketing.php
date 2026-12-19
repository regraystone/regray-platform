<?php

use App\Enums\Permission;
use App\Http\Controllers\Marketing\ClientController;
use App\Http\Controllers\Marketing\HomeController;
use App\Http\Controllers\Marketing\InboxController;
use App\Http\Controllers\Marketing\InquiryController;
use App\Http\Controllers\Marketing\LeadController;
use App\Http\Controllers\Marketing\PlaceController;
use App\Http\Controllers\Marketing\VisitController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])->group(function () {
    // Private files open only for whoever may see them, through a link that expires.
    Route::get('files/{file}', PrivateFileController::class)->middleware('signed')->name('files.show');

    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');

    Route::middleware('can:'.Permission::LeadsClaim->value)->prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', HomeController::class)->name('home');

        Route::get('leads', [LeadController::class, 'index'])->name('leads');
        Route::post('leads/{lead}/claim', [LeadController::class, 'claim'])->name('leads.claim');
        Route::post('leads/{lead}/notes', [LeadController::class, 'storeNote'])->name('leads.notes.store');

        Route::get('clients/create', [ClientController::class, 'create'])->name('clients.create');
        Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
        Route::get('clients/on-file', [ClientController::class, 'onFile'])->name('clients.on-file');
        Route::post('clients/{client}/use', [ClientController::class, 'useExisting'])->name('clients.use');

        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/create', [InquiryController::class, 'create'])->name('inquiries.create');
        Route::post('inquiries', [InquiryController::class, 'store'])->name('inquiries.store');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        Route::post('inquiries/{inquiry}/qualify', [InquiryController::class, 'qualify'])->name('inquiries.qualify');
        Route::post('inquiries/{inquiry}/lost', [InquiryController::class, 'markLost'])->name('inquiries.lost');

        // The lists an address is picked from.
        Route::get('places/cities', [PlaceController::class, 'cities'])->name('places.cities');
        Route::get('places/barangays', [PlaceController::class, 'barangays'])->name('places.barangays');
        Route::get('places/match', [PlaceController::class, 'match'])->name('places.match');

        Route::get('visits', [VisitController::class, 'index'])->name('visits');
        Route::get('visits/book', [VisitController::class, 'create'])->name('visits.create');
        Route::post('visits', [VisitController::class, 'store'])->name('visits.store');
        Route::post('visits/{booking}/assign', [VisitController::class, 'assign'])->name('visits.assign');
        Route::post('visits/{booking}/remind', [VisitController::class, 'remind'])->name('visits.remind');
        Route::put('visits/{booking}', [VisitController::class, 'update'])->name('visits.update');
        Route::post('visits/{booking}/cancel', [VisitController::class, 'cancel'])->name('visits.cancel');

        Route::get('inbox', [InboxController::class, 'index'])->name('inbox');
        Route::post('inbox/staff', [InboxController::class, 'openStaffChat'])->name('inbox.staff');
        Route::post('inbox/{conversation}/messages', [InboxController::class, 'send'])->middleware('throttle:60,1')->name('inbox.send');
        Route::post('inbox/{conversation}/ask-for-form', [InboxController::class, 'askForForm'])->name('inbox.ask-for-form');
    });
});
