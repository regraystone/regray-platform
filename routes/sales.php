<?php

use App\Enums\Permission;
use App\Http\Controllers\Sales\HomeController;
use App\Http\Controllers\Sales\InquiryController;
use App\Http\Controllers\Sales\QuotationController;
use App\Http\Controllers\Sales\SiteVisitController;
use App\Http\Controllers\Sales\VisitController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, 'can:'.Permission::QuotationsSubmit->value])
    ->prefix('sales')->name('sales.')->group(function () {
        Route::get('/', HomeController::class)->name('home');

        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        Route::post('inquiries/{inquiry}/status', [InquiryController::class, 'status'])->name('inquiries.status');
        Route::post('inquiries/{inquiry}/notes', [InquiryController::class, 'storeNote'])->name('inquiries.notes');

        Route::get('quotations', [QuotationController::class, 'index'])->name('quotations');
        Route::get('quotations/create', [QuotationController::class, 'create'])->name('quotations.create');

        // A quotation is found by its revision number: inquiries/INQ-1162/quotations/2
        Route::prefix('inquiries/{inquiry}/quotations')->name('quotations.')->group(function () {
            Route::post('/', [QuotationController::class, 'store'])->name('store');
            Route::get('{quotation:revision}', [QuotationController::class, 'edit'])->name('edit');
            Route::post('{quotation:revision}', [QuotationController::class, 'update'])->name('update');
            Route::get('{quotation:revision}/letter', [QuotationController::class, 'letter'])->name('letter');
            Route::post('{quotation:revision}/withdraw', [QuotationController::class, 'withdraw'])->name('withdraw');
            Route::post('{quotation:revision}/drawings', [QuotationController::class, 'storeDrawings'])->name('drawings.store');
            Route::delete('{quotation:revision}/drawings/{file}', [QuotationController::class, 'destroyDrawing'])->withoutScopedBindings()->name('drawings.destroy');
        });

        Route::get('visits', [VisitController::class, 'index'])->name('visits');
        Route::post('visits/{booking}/approve', [VisitController::class, 'approve'])->name('visits.approve');
        Route::post('visits/{booking}/decline', [VisitController::class, 'decline'])->name('visits.decline');
        Route::post('visits/{booking}/attendance', [VisitController::class, 'attendance'])->name('visits.attendance');

        Route::get('site-visits/create', [SiteVisitController::class, 'create'])->name('site-visits.create');
        Route::post('inquiries/{inquiry}/site-visits', [SiteVisitController::class, 'store'])->name('site-visits.store');
        Route::put('site-visits/{siteVisit}', [SiteVisitController::class, 'update'])->name('site-visits.update');
        Route::post('site-visits/{siteVisit}/cancel', [SiteVisitController::class, 'cancel'])->name('site-visits.cancel');
        Route::post('site-visits/{siteVisit}/visited', [SiteVisitController::class, 'visited'])->name('site-visits.visited');
    });
