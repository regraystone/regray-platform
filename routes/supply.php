<?php

use App\Enums\Permission;
use App\Http\Controllers\Supply\InquiryController;
use App\Http\Controllers\Supply\InventoryController;
use App\Http\Controllers\Supply\PreorderController;
use App\Http\Controllers\Supply\ReleaseController;
use App\Http\Controllers\Supply\ReturnController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class])
    ->prefix('supply')->name('supply.')->group(function () {
        Route::middleware('can:'.Permission::MaterialsRelease->value)->group(function () {
            Route::get('releases', [ReleaseController::class, 'index'])->name('releases');
            Route::get('releases/{inquiry}', [ReleaseController::class, 'show'])->name('releases.show');
            Route::post('releases/{inquiry}/slabs', [ReleaseController::class, 'slabs'])->name('releases.slabs');
            Route::post('releases/{inquiry}/quantity', [ReleaseController::class, 'quantity'])->name('releases.quantity');
            Route::post('releases/{inquiry}/supplies/{supply}', [ReleaseController::class, 'supply'])->name('releases.supply');
            Route::post('releases/{inquiry}/supplies/{supply}/back', [ReleaseController::class, 'takeBack'])->name('releases.take-back');
            Route::post('releases/{inquiry}/damaged', [ReleaseController::class, 'damaged'])->name('releases.damaged');
            Route::post('releases/{inquiry}/confirm', [ReleaseController::class, 'confirm'])->name('releases.confirm');

            Route::get('returns/{inquiry}', [ReturnController::class, 'show'])->name('returns.show');
            Route::post('returns/{inquiry}', [ReturnController::class, 'store'])->name('returns.store');

            Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
            Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        });

        Route::middleware('can:'.Permission::InventoryManage->value)->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory');
            Route::post('inventory', [InventoryController::class, 'store'])->name('inventory.store');
            Route::post('inventory/{stockItem}/count', [InventoryController::class, 'count'])->name('inventory.count');
            Route::post('inventory/{stockItem}/move', [InventoryController::class, 'move'])->name('inventory.move');
            Route::post('inventory/{stockItem}/damaged', [InventoryController::class, 'damaged'])->name('inventory.damaged');
            Route::patch('supplies/{product}', [InventoryController::class, 'supply'])->name('supplies.update');

            Route::get('preorders', [PreorderController::class, 'index'])->name('preorders');
            Route::post('preorders/{preorder}/ordered', [PreorderController::class, 'ordered'])->name('preorders.ordered');
            Route::post('preorders/{preorder}/date', [PreorderController::class, 'date'])->name('preorders.date');
            Route::post('preorders/{preorder}/arrived', [PreorderController::class, 'arrived'])->name('preorders.arrived');
            Route::post('preorders/{preorder}/reorder', [PreorderController::class, 'reorder'])->name('preorders.reorder');
        });
    });
