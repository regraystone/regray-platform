<?php

use App\Enums\Permission;
use App\Http\Controllers\Supply\InquiryController;
use App\Http\Controllers\Supply\InventoryController;
use App\Http\Controllers\Supply\InventoryFurnitureController;
use App\Http\Controllers\Supply\InventoryStoneController;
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
            Route::post('releases/{inquiry}/release', [ReleaseController::class, 'release'])->name('releases.release');
            Route::post('releases/{inquiry}/supplies/{supply}/back', [ReleaseController::class, 'takeBack'])->name('releases.take-back');
            Route::post('releases/{inquiry}/stone/back', [ReleaseController::class, 'takeBackStone'])->name('releases.take-back-stone');
            Route::post('releases/{inquiry}/damaged', [ReleaseController::class, 'damaged'])->name('releases.damaged');
            Route::post('releases/{inquiry}/confirm', [ReleaseController::class, 'confirm'])->name('releases.confirm');

            Route::get('returns/{inquiry}', [ReturnController::class, 'show'])->name('returns.show');
            Route::post('returns/{inquiry}', [ReturnController::class, 'store'])->name('returns.store');

            Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
            Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
        });

        Route::middleware('can:'.Permission::InventoryManage->value)->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory');
            Route::post('inventory/stones', [InventoryStoneController::class, 'store'])->name('inventory.stones.store');
            Route::post('inventory/stones/{product}', [InventoryStoneController::class, 'update'])->name('inventory.stones.update');
            Route::post('inventory/furniture', [InventoryFurnitureController::class, 'store'])->name('inventory.furniture.store');
            Route::post('inventory/furniture/{stockItem}', [InventoryFurnitureController::class, 'update'])->name('inventory.furniture.update');
            Route::post('inventory/furniture/{stockItem}/archive', [InventoryFurnitureController::class, 'archive'])->name('inventory.furniture.archive');
            Route::post('inventory/materials', [InventoryController::class, 'material'])->name('inventory.materials.store');
            Route::post('inventory/{stockItem}/count', [InventoryController::class, 'count'])->name('inventory.count');
            Route::post('inventory/{stockItem}/details', [InventoryStoneController::class, 'details'])->name('inventory.details');
            Route::post('inventory/{stockItem}/damaged', [InventoryController::class, 'damaged'])->name('inventory.damaged');
            Route::patch('supplies/{product}', [InventoryController::class, 'supply'])->name('supplies.update');

            Route::post('preorders/{preorder}/date', [PreorderController::class, 'date'])->name('preorders.date');
            Route::post('preorders/{preorder}/arrived', [PreorderController::class, 'arrived'])->name('preorders.arrived');
        });
    });
