<?php

use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\ManagerController;
use App\Http\Controllers\Api\Admin\NurseryController;
use App\Http\Controllers\Api\Admin\NurseryVarietyController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\CustomerAuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerOrderController;
use App\Http\Controllers\Api\CustomerProfileController;
use App\Http\Controllers\Api\CustomerReturnController;
use App\Http\Controllers\Api\NurseryItemController;
use App\Http\Controllers\Api\PublicCartController;
use App\Http\Controllers\Api\PublicCheckoutController;
use App\Http\Controllers\Api\PublicMarketplaceController;
use App\Http\Controllers\Api\PublicNurseryController;
use App\Http\Controllers\Api\RazorpayPaymentController;
use App\Http\Controllers\Api\RazorpayWebhookController;
use App\Http\Controllers\Api\ReturnRequestController;
use App\Http\Controllers\Api\SalesReportController;
use App\Http\Controllers\Api\StoreSettingsController;
use App\Http\Controllers\Api\VarietyController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::get('public/marketplace', [PublicMarketplaceController::class, 'index'])->name('api.public.marketplace.index');
    Route::get('public/varieties/{variety}/offers', [PublicMarketplaceController::class, 'offers'])->name('api.public.varieties.offers');
    Route::get('public/nurseries/{slug}', [PublicNurseryController::class, 'show'])->name('api.public.nurseries.show');
    Route::get('public/nurseries/{slug}/cart', [PublicCartController::class, 'show'])->name('api.public.cart.show');
    Route::post('public/nurseries/{slug}/cart/items', [PublicCartController::class, 'addItem'])->name('api.public.cart.items.store');
    Route::patch('public/nurseries/{slug}/cart/items/{cartItem}', [PublicCartController::class, 'updateItem'])->name('api.public.cart.items.update');
    Route::delete('public/nurseries/{slug}/cart/items/{cartItem}', [PublicCartController::class, 'removeItem'])->name('api.public.cart.items.destroy');
    Route::delete('public/nurseries/{slug}/cart', [PublicCartController::class, 'clear'])->name('api.public.cart.clear');
    Route::post('public/nurseries/{slug}/checkout/preview', [PublicCheckoutController::class, 'preview'])->name('api.public.checkout.preview');
    Route::post('public/nurseries/{slug}/checkout', [PublicCheckoutController::class, 'store'])->name('api.public.checkout.store');
    Route::post('public/nurseries/{slug}/payments/razorpay/verify', [RazorpayPaymentController::class, 'verify'])->name('api.public.payments.razorpay.verify');
    Route::post('public/nurseries/{slug}/orders/{bookingId}/razorpay/retry', [RazorpayPaymentController::class, 'publicRetry'])->name('api.public.orders.razorpay.retry');

    Route::middleware('throttle:login')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->name('api.login');
        Route::post('/customer/register', [CustomerAuthController::class, 'register'])->name('api.customer.register');
        Route::post('/customer/login', [CustomerAuthController::class, 'login'])->name('api.customer.login');
    });
    Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::middleware(['auth:sanctum', 'role:super_admin,manager,customer'])->get('/me', [AuthController::class, 'me'])->name('api.me');

    Route::middleware(['auth:sanctum', 'role:customer'])->prefix('customer')->group(function (): void {
        Route::get('profile', [CustomerProfileController::class, 'show'])->name('api.customer.profile.show');
        Route::patch('profile', [CustomerProfileController::class, 'update'])->name('api.customer.profile.update');
        Route::patch('password', [CustomerProfileController::class, 'updatePassword'])->name('api.customer.password.update');
        Route::get('orders', [CustomerOrderController::class, 'index'])->name('api.customer.orders.index');
        Route::get('orders/{booking}', [CustomerOrderController::class, 'show'])->name('api.customer.orders.show');
        Route::post('orders/{booking}/cancel', [CustomerOrderController::class, 'cancel'])->name('api.customer.orders.cancel');
        Route::post('orders/{booking}/razorpay/retry', [RazorpayPaymentController::class, 'retry'])->name('api.customer.orders.razorpay.retry');
        Route::get('returns', [CustomerReturnController::class, 'index'])->name('api.customer.returns.index');
        Route::post('orders/{booking}/returns', [CustomerReturnController::class, 'store'])->name('api.customer.returns.store');
    });

    Route::middleware(['auth:sanctum', 'role:super_admin,manager'])->group(function (): void {
        Route::get('fruit-types', [VarietyController::class, 'fruitTypes'])->name('api.fruit-types.index');
        Route::get('varieties', [VarietyController::class, 'index'])->name('api.varieties.index');
        Route::post('varieties', [VarietyController::class, 'store'])->name('api.varieties.store');
    });

    Route::middleware(['auth:sanctum', 'role:manager'])->patch('my/varieties/{variety}', [VarietyController::class, 'updateForManager'])
        ->name('api.manager.varieties.update');

    Route::prefix('admin')->middleware(['auth:sanctum', 'role:super_admin'])->group(function (): void {
        Route::get('dashboard', [AdminDashboardController::class, 'index'])->name('api.admin.dashboard');
        Route::get('users', [AdminUserController::class, 'index'])->name('api.admin.users.index');
        Route::post('users', [AdminUserController::class, 'store'])->name('api.admin.users.store');
        Route::get('users/{user}', [AdminUserController::class, 'show'])->name('api.admin.users.show');
        Route::patch('users/{user}', [AdminUserController::class, 'update'])->name('api.admin.users.update');
        Route::get('orders', [AdminOrderController::class, 'index'])->name('api.admin.orders.index');
        Route::get('returns', [AdminOrderController::class, 'returns'])->name('api.admin.returns.index');
        Route::apiResource('nurseries', NurseryController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::get('nurseries/{nursery}/items', [NurseryController::class, 'items'])->name('api.admin.nurseries.items.index');
        Route::patch('nurseries/{nursery}/items/{item}', [NurseryController::class, 'toggleItem'])->name('api.admin.nurseries.items.update');
        Route::get('nurseries/{nursery}/bookings', [NurseryController::class, 'bookings'])->name('api.admin.nurseries.bookings.index');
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
        Route::post('bookings/{booking}/refund', [BookingController::class, 'storeRefund'])->name('api.bookings.refund.store');
        Route::get('returns', [ReturnRequestController::class, 'index'])->name('api.returns.index');
        Route::patch('returns/{returnRequest}/review', [ReturnRequestController::class, 'review'])->name('api.returns.review');
        Route::post('returns/{returnRequest}/receive', [ReturnRequestController::class, 'receive'])->name('api.returns.receive');
        Route::post('returns/{returnRequest}/refund', [ReturnRequestController::class, 'refund'])->name('api.returns.refund');
        Route::get('reports/sales/export', [SalesReportController::class, 'export'])->name('api.reports.sales.export');
        Route::get('reports/sales', [SalesReportController::class, 'index'])->name('api.reports.sales.index');
        Route::get('store-settings', [StoreSettingsController::class, 'show'])->name('api.store-settings.show');
        Route::patch('store-settings', [StoreSettingsController::class, 'update'])->name('api.store-settings.update');
        Route::apiResource('coupons', CouponController::class)->only(['index', 'store', 'update', 'destroy']);
    });
});

Route::post('webhooks/razorpay/{nursery}', [RazorpayWebhookController::class, 'handle'])->name('api.webhooks.razorpay');
