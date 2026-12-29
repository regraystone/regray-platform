<?php

use App\Enums\LegalDocumentType;
use App\Http\Controllers\Auth\DeactivatedAccountController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\PasswordLinkController;
use App\Http\Controllers\Auth\SetPasswordController;
use App\Http\Controllers\Auth\TermsUpdateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\BlogController;
use App\Http\Controllers\Public\BrandController;
use App\Http\Controllers\Public\FinishedProjectController;
use App\Http\Controllers\Public\FurnitureController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LegalPageController;
use App\Http\Controllers\Public\RewardController;
use App\Http\Controllers\Public\ShowroomController;
use App\Http\Controllers\Public\StoneController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

/*
 * The public website. Anyone can browse it without signing in.
 */
Route::get('/', HomeController::class)->name('home');

Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
Route::get('brands/regray-stone/company-profile', [BrandController::class, 'companyProfile'])->name('brands.company-profile');
Route::get('brands/{brand:slug}', [BrandController::class, 'show'])->name('brands.show');

Route::get('stones/{product:slug}', StoneController::class)->name('stones.show');
Route::get('furniture/{product:slug}', FurnitureController::class)->name('furniture.show');

Route::get('blogs', [BlogController::class, 'index'])->name('blogs.index');
Route::get('blogs/{finishedProject:slug}', [BlogController::class, 'show'])->name('blogs.show');
Route::get('projects/{finishedProject:slug}', FinishedProjectController::class)->name('projects.show');

Route::get('showroom', ShowroomController::class)->name('showroom');
Route::get('about', AboutController::class)->name('about');
Route::get('rewards', RewardController::class)->name('rewards');
Route::inertia('contact', 'public/contact')->name('contact');

Route::get('terms', LegalPageController::class)->defaults('type', LegalDocumentType::Terms->value)->name('legal.terms');
Route::get('privacy', LegalPageController::class)->defaults('type', LegalDocumentType::Privacy->value)->name('legal.privacy');
Route::get('refund-policy', LegalPageController::class)->defaults('type', LegalDocumentType::Refund->value)->name('legal.refund');

/*
 * Sign in and sign up with Google. The callback is the authorised redirect URI
 * of the Google OAuth client (config/services.php), so its path must not change.
 */
Route::middleware('throttle:social-login')->prefix('auth/google')->name('auth.google.')->group(function () {
    Route::get('redirect', [GoogleController::class, 'redirect'])->middleware('guest')->name('redirect');
    Route::get('callback', [GoogleController::class, 'callback'])->name('callback');
    Route::get('finish', [GoogleController::class, 'showFinish'])->middleware('guest')->name('finish');
    Route::post('finish', [GoogleController::class, 'finish'])->middleware('guest')->name('finish.store');
    // A Google email that is already an account's: its password, before connecting.
    Route::get('confirm', [GoogleController::class, 'showConfirm'])->middleware('guest')->name('confirm');
    Route::post('confirm', [GoogleController::class, 'confirm'])->middleware(['guest', 'throttle:6,1'])->name('confirm.store');
    Route::delete('confirm', [GoogleController::class, 'cancelConfirm'])->middleware('guest')->name('confirm.cancel');
});

/*
 * Steps a signed-in user takes before using their account: choosing their own
 * password for one made with a temporary password, agreeing to new Terms, and
 * taking back an account they deactivated.
 */
Route::middleware('auth')->group(function () {
    Route::get('set-password', [SetPasswordController::class, 'show'])->name('password.set');
    Route::put('set-password', [SetPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.set.store');

    Route::get('terms/agree', [TermsUpdateController::class, 'show'])->middleware(EnsurePasswordIsSet::class)->name('terms.update');
    Route::post('terms/agree', [TermsUpdateController::class, 'store'])->middleware(EnsurePasswordIsSet::class)->name('terms.update.store');

    Route::get('account-deactivated', [DeactivatedAccountController::class, 'show'])->name('account.deactivated');
    Route::post('account-deactivated', [DeactivatedAccountController::class, 'store'])->name('account.reactivate');

    Route::post('password-link', PasswordLinkController::class)->middleware('throttle:6,1,password-link')->name('password.link');
});

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/staff.php';
require __DIR__.'/marketing.php';
require __DIR__.'/sales.php';
require __DIR__.'/owner.php';
require __DIR__.'/accounting.php';
require __DIR__.'/records.php';
require __DIR__.'/operations.php';
require __DIR__.'/installation.php';
require __DIR__.'/supply.php';
require __DIR__.'/project.php';
require __DIR__.'/draftsman.php';
require __DIR__.'/client.php';
require __DIR__.'/admin.php';
require __DIR__.'/admin-catalog.php';
require __DIR__.'/admin-day.php';
require __DIR__.'/admin-clients.php';
require __DIR__.'/admin-rules.php';
require __DIR__.'/admin-monitoring.php';
require __DIR__.'/admin-loyalty.php';
