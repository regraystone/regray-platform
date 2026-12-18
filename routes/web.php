<?php

use App\Enums\LegalDocumentType;
use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\BlogController;
use App\Http\Controllers\Public\BrandController;
use App\Http\Controllers\Public\FinishedProjectController;
use App\Http\Controllers\Public\FurnitureController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LegalPageController;
use App\Http\Controllers\Public\ShowroomController;
use App\Http\Controllers\Public\StoneController;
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
Route::inertia('rewards', 'public/rewards')->name('rewards');
Route::inertia('contact', 'public/contact')->name('contact');

Route::get('terms', LegalPageController::class)->defaults('type', LegalDocumentType::Terms->value)->name('legal.terms');
Route::get('privacy', LegalPageController::class)->defaults('type', LegalDocumentType::Privacy->value)->name('legal.privacy');
Route::get('refund-policy', LegalPageController::class)->defaults('type', LegalDocumentType::Refund->value)->name('legal.refund');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
