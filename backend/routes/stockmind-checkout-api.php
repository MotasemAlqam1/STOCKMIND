<?php

use App\Http\Controllers\Api\Company\SubscriptionCheckoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('company/subscriptions/{subscription}/checkout')->name('company.subscriptions.checkout.')
    ->whereNumber('subscription')
    ->middleware(['auth:sanctum', 'user.active', 'role:company_admin', 'tenant.session', 'tenant', 'password.changed'])
    ->group(function () {
        Route::get('/', [SubscriptionCheckoutController::class, 'show'])
            ->middleware(['permission:company.subscription.view', 'throttle:checkout-status'])->name('show');
        Route::post('/', [SubscriptionCheckoutController::class, 'store'])
            ->middleware(['company.active', 'permission:company.subscription.manage', 'throttle:checkout-start'])->name('store');
    });
