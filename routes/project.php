<?php

use App\Enums\Permission;
use App\Http\Controllers\Project\InquiryController;
use App\Http\Controllers\Project\ProjectController;
use App\Http\Controllers\Project\ScheduleController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class, 'can:'.Permission::SchedulesManage->value])
    ->prefix('project')->name('project.')->group(function () {
        Route::get('projects', [ProjectController::class, 'index'])->name('projects');
        Route::get('projects/{inquiry}', [ProjectController::class, 'show'])->name('projects.show');
        Route::post('projects/{inquiry}/status', [ProjectController::class, 'status'])->name('projects.status');
        Route::post('projects/{inquiry}/projects/{project}/start', [ProjectController::class, 'start'])->name('projects.start');
        Route::post('projects/{inquiry}/projects/{project}/finish', [ProjectController::class, 'finish'])->name('projects.finish');
        Route::post('projects/{inquiry}/projects/{project}/undo-start', [ProjectController::class, 'undoStart'])->name('projects.undo-start');
        Route::post('projects/{inquiry}/projects/{project}/undo-finish', [ProjectController::class, 'undoFinish'])->name('projects.undo-finish');
        Route::post('projects/{inquiry}/complete', [ProjectController::class, 'complete'])->name('projects.complete');

        Route::get('projects/{inquiry}/schedule', [ScheduleController::class, 'show'])->name('schedule');
        Route::post('projects/{inquiry}/schedule', [ScheduleController::class, 'store'])->name('schedule.store');
        Route::post('projects/{inquiry}/installers/{assignment}/change', [ScheduleController::class, 'requestChange'])->name('installers.change');

        Route::get('inquiries', [InquiryController::class, 'index'])->name('inquiries');
        Route::get('inquiries/{inquiry}', [InquiryController::class, 'show'])->name('inquiries.show');
    });
