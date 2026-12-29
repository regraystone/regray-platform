<?php

use App\Catalog\CatalogList;
use App\Enums\Permission;
use App\Http\Controllers\Admin\Catalog\BrandController;
use App\Http\Controllers\Admin\Catalog\CheckController;
use App\Http\Controllers\Admin\Catalog\ListController;
use App\Http\Controllers\Admin\Catalog\ProductController;
use App\Http\Controllers\Admin\Catalog\ProjectController;
use App\Http\Controllers\Admin\Catalog\ServiceController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureCurrentTermsAccepted;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\EnsureTwoFactorIsOn;
use Illuminate\Support\Facades\Route;

// Catalog administration: the brands, products, services and finished projects of the website.
Route::middleware(['auth', 'verified', EnsureAccountIsActive::class, EnsurePasswordIsSet::class, EnsureCurrentTermsAccepted::class, EnsureTwoFactorIsOn::class, 'can:'.Permission::CatalogManage->value])
    ->prefix('admin/catalog')->name('admin.')->group(function () {
        Route::name('catalog.')->group(function () {
            Route::get('brands', [BrandController::class, 'index'])->name('brands');
            Route::post('brands', [BrandController::class, 'store'])->name('brands.store');
            // Saves send pictures, so they are posted.
            Route::post('brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
            Route::patch('brands/{brand}/switch', [BrandController::class, 'switch'])->name('brands.switch');
            Route::delete('brands/{brand}', [BrandController::class, 'archive'])->name('brands.archive');

            Route::get('products', [ProductController::class, 'index'])->name('products');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::post('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('products/{product}/switch', [ProductController::class, 'switch'])->name('products.switch');
            Route::delete('products/{product}', [ProductController::class, 'archive'])->name('products.archive');

            Route::get('checks', [CheckController::class, 'index'])->name('checks');
            Route::post('checks/{product}', [CheckController::class, 'check'])->name('checks.check');

            Route::get('services', [ServiceController::class, 'index'])->name('services');
            Route::post('services', [ServiceController::class, 'store'])->name('services.store');
            Route::post('services/{service}', [ServiceController::class, 'update'])->name('services.update');
            Route::patch('services/{service}/switch', [ServiceController::class, 'switch'])->name('services.switch');
            Route::delete('services/{service}', [ServiceController::class, 'archive'])->name('services.archive');

            Route::get('projects', [ProjectController::class, 'index'])->name('projects');
            Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
            Route::post('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
            Route::patch('projects/{project}/switch', [ProjectController::class, 'switch'])->name('projects.switch');
            Route::delete('projects/{project}', [ProjectController::class, 'archive'])->name('projects.archive');

            // The simple lists, such as Stone types or Choices, on one page.
            Route::whereIn('list', CatalogList::values())->whereNumber('id')->group(function () {
                Route::get('lists/{list}', [ListController::class, 'index'])->name('list');
                Route::post('lists/{list}', [ListController::class, 'store'])->name('list.store');
                Route::post('lists/{list}/{id}', [ListController::class, 'update'])->name('list.update');
                Route::patch('lists/{list}/{id}/switch', [ListController::class, 'switch'])->name('list.switch');
                Route::delete('lists/{list}/{id}', [ListController::class, 'archive'])->name('list.archive');
            });
        });
    });
