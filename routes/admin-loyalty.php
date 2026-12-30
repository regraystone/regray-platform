<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\Loyalty\BenefitController;
use App\Http\Controllers\Admin\Loyalty\HistoryController;
use App\Http\Controllers\Admin\Loyalty\PointController;
use App\Http\Controllers\Admin\Loyalty\RuleController;
use App\Http\Controllers\Admin\Loyalty\TierController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// Points, tiers and benefits.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class])
    ->prefix('admin/loyalty')->name('admin.loyalty.')->group(function () {
        Route::middleware('can:'.Permission::LoyaltyManage->value)->group(function () {
            Route::get('points', [PointController::class, 'index'])->name('points');
            Route::post('points/{client}/opening', [PointController::class, 'open'])->name('points.open');
            Route::delete('points/{client}/opening', [PointController::class, 'removeOpening'])->name('points.remove');
            Route::get('history', [HistoryController::class, 'index'])->name('history');
            Route::get('tiers', [TierController::class, 'index'])->name('tiers');
            Route::post('tiers', [TierController::class, 'store'])->name('tiers.store');
            Route::patch('tiers/{tier}', [TierController::class, 'update'])->name('tiers.update');
            Route::delete('tiers/{tier}', [TierController::class, 'archive'])->name('tiers.archive');
            Route::post('tiers/{tier}/restore', [TierController::class, 'restore'])->name('tiers.restore');
            Route::get('benefits', [BenefitController::class, 'index'])->name('benefits');
            Route::post('benefits', [BenefitController::class, 'store'])->name('benefits.store');
            Route::patch('benefits/{benefit}', [BenefitController::class, 'update'])->name('benefits.update');
            Route::patch('benefits/{benefit}/show', [BenefitController::class, 'show'])->name('benefits.show');
            Route::delete('benefits/{benefit}', [BenefitController::class, 'archive'])->name('benefits.archive');
            Route::post('benefits/{benefit}/restore', [BenefitController::class, 'restore'])->name('benefits.restore');
            Route::get('rules', [RuleController::class, 'index'])->name('rules');
            Route::patch('rules', [RuleController::class, 'update'])->name('rules.update');
        });
    });
