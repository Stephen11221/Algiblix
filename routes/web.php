<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ArchivedProductController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\BulkIncompleteProductController;
use App\Http\Controllers\Admin\BulkProductImageImportController;
use App\Http\Controllers\Admin\CatalogImportController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CategoryImportController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HomepageSlideController;
use App\Http\Controllers\Admin\IncompleteProductController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductImportController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', StorefrontController::class)->name('home')->block();
Route::get('/catalog', StorefrontController::class)->name('catalog')->block();
Route::get('/products/{product}', StorefrontController::class)->whereNumber('product')->name('products.show')->block();

Route::post('/cart/{product}', [CartController::class, 'store'])->whereNumber('product')->name('cart.store')->block();
Route::patch('/cart/{product}', [CartController::class, 'update'])->whereNumber('product')->name('cart.update')->block();
Route::delete('/cart/{product}', [CartController::class, 'destroy'])->whereNumber('product')->name('cart.destroy')->block();

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:5,1')->name('login.store');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
        Route::put('/account', [AccountController::class, 'update'])->middleware('throttle:5,1')->name('account.update');
        Route::get('/branding', [BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('/branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::resource('slides', HomepageSlideController::class)->except('show');
        Route::get('/products/incomplete', IncompleteProductController::class)->name('products.incomplete');
        Route::patch('/products/incomplete/{product}/publish', [ProductController::class, 'publishIncomplete'])->name('products.incomplete.publish');
        Route::patch('/products/{product}/incomplete-review', [ProductController::class, 'restoreIncompleteReview'])->name('products.incomplete.restore-review');
        Route::get('/products/incomplete/bulk/{category}', [BulkIncompleteProductController::class, 'edit'])->name('products.incomplete.bulk.edit');
        Route::get('/products/incomplete/images/example', [BulkProductImageImportController::class, 'example'])->name('products.incomplete.bulk.images.example');
        Route::post('/products/incomplete/bulk/{category}/images', [BulkProductImageImportController::class, 'store'])->name('products.incomplete.bulk.images');
        Route::post('/products/incomplete/bulk/{category}/{product}', [BulkIncompleteProductController::class, 'update'])->name('products.incomplete.bulk.update');
        Route::delete('/products/incomplete', [ProductController::class, 'destroyIncomplete'])->name('products.destroy-incomplete');
        Route::get('/products/missing-specifications/export', [ProductImportController::class, 'missingSpecifications'])->name('products.missing-specifications.export');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::get('/products/import', [ProductImportController::class, 'create'])->name('products.import');
        Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store');
        Route::put('/products/image-prompt', [ProductController::class, 'updateImagePrompt'])->name('products.image-prompt.update');
        Route::patch('/products/category-visibility', [ProductController::class, 'updateCategoryVisibility'])->name('products.category-visibility.update');
        Route::get('/catalog-import', [CatalogImportController::class, 'create'])->name('catalog-import');
        Route::post('/catalog-import', [CatalogImportController::class, 'store'])->name('catalog-import.store');
        Route::get('/catalog-import/image-template', [CatalogImportController::class, 'template'])->name('catalog-import.image-template');
        Route::delete('/products', [ProductController::class, 'destroyAll'])->name('products.destroy-all');
        Route::get('/categories/import/template', [CategoryImportController::class, 'template'])->name('categories.import.template');
        Route::get('/categories/without-images', [CategoryController::class, 'withoutImages'])->name('categories.without-images');
        Route::get('/categories/duplicates', [CategoryController::class, 'duplicates'])->name('categories.duplicates');
        Route::get('/categories/merge/{first}/{second}', [CategoryController::class, 'confirmMerge'])->whereNumber(['first', 'second'])->name('categories.merge.confirm');
        Route::post('/categories/merge', [CategoryController::class, 'merge'])->name('categories.merge');
        Route::get('/categories/import', [CategoryImportController::class, 'create'])->name('categories.import');
        Route::post('/categories/import', [CategoryImportController::class, 'store'])->name('categories.import.store');
        Route::delete('/categories', [CategoryController::class, 'destroyEmpty'])->name('categories.destroy-empty');
        Route::get('/products/archive', [ArchivedProductController::class, 'index'])->name('products.archive');
        Route::post('/products/archive/restore', [ArchivedProductController::class, 'restoreAll'])->name('products.archive.restore-all');
        Route::post('/products/archive/{product}/restore', [ArchivedProductController::class, 'restore'])->withTrashed()->name('products.archive.restore');
        Route::resource('products', ProductController::class)->except('show');
        Route::resource('categories', CategoryController::class)->except('show');
    });
});
