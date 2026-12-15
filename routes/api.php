<?php

use App\Http\Controllers\Api\Admin\ManagerController;
use App\Http\Controllers\Api\Admin\NurseryController;
use App\Http\Controllers\Api\Admin\NurseryVarietyController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\NurseryItemController;
use App\Http\Controllers\Api\PublicNurseryController;
use App\Http\Controllers\Api\SalesReportController;
use App\Http\Controllers\Api\VarietyController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::get('public/nurseries/{slug}', [PublicNurseryController::class, 'show'])->name('api.public.nurseries.show');

    Route::middleware('throttle:login')->post('/login', [AuthController::class, 'login'])->name('api.login');
    Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::middleware(['auth:sanctum', 'role:super_admin,manager'])->get('/me', [AuthController::class, 'me'])->name('api.me');

    Route::middleware(['auth:sanctum', 'role:super_admin,manager'])->group(function (): void {
        Route::get('fruit-types', [VarietyController::class, 'fruitTypes'])->name('api.fruit-types.index');
        Route::get('varieties', [VarietyController::class, 'index'])->name('api.varieties.index');
        Route::post('varieties', [VarietyController::class, 'store'])->name('api.varieties.store');
    });

    Route::middleware(['auth:sanctum', 'role:manager'])->patch('my/varieties/{variety}', [VarietyController::class, 'updateForManager'])
        ->name('api.manager.varieties.update');

    Route::prefix('admin')->middleware(['auth:sanctum', 'role:super_admin'])->group(function (): void {
        Route::apiResource('nurseries', NurseryController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::get('nurseries/{nursery}/varieties', [NurseryVarietyController::class, 'index'])->name('api.admin.nurseries.varieties.index');
        Route::patch('nurseries/{nursery}/varieties/{variety}', [NurseryVarietyController::class, 'update'])->name('api.admin.nurseries.varieties.update');
        Route::patch('varieties/{variety}', [VarietyController::class, 'update'])->name('api.admin.varieties.update');
        Route::get('nurseries/{nursery}/managers', [ManagerController::class, 'index'])->name('api.admin.nurseries.managers.index');
        Route::post('nurseries/{nursery}/managers', [ManagerController::class, 'store'])->name('api.admin.nurseries.managers.store');
        Route::patch('nurseries/{nursery}/managers/{manager}', [ManagerController::class, 'update'])->name('api.admin.nurseries.managers.update');
        Route::delete('nurseries/{nursery}/managers/{manager}', [ManagerController::class, 'destroy'])->name('api.admin.nurseries.managers.destroy');
    });

    Route::apiResource('items', NurseryItemController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware(['auth:sanctum', 'role:manager']);
    Route::post('items/{item}/image', [NurseryItemController::class, 'updateImage'])
        ->middleware(['auth:sanctum', 'role:manager'])
        ->name('api.items.image.update');

    Route::middleware(['auth:sanctum', 'role:manager'])->group(function (): void {
        Route::apiResource('customers', CustomerController::class)->only(['index', 'store', 'show']);
        Route::get('bookings', [BookingController::class, 'index'])->name('api.bookings.index');
        Route::post('bookings', [BookingController::class, 'store'])->name('api.bookings.store');
        Route::patch('bookings/{booking}/status', [BookingController::class, 'updateStatus'])->name('api.bookings.status.update');
        Route::post('bookings/{booking}/payments', [BookingController::class, 'storePayment'])->name('api.bookings.payments.store');
        Route::get('reports/sales/export', [SalesReportController::class, 'export'])->name('api.reports.sales.export');
        Route::get('reports/sales', [SalesReportController::class, 'index'])->name('api.reports.sales.index');
    });
});
