<?php

use App\Http\Controllers\Api\Platform\DashboardController;
use App\Http\Controllers\Api\Platform\CompanyController;
use App\Http\Controllers\Api\Platform\UserController;
use App\Http\Controllers\Api\Platform\PlanController;
use App\Http\Controllers\Api\Platform\SubscriptionController;
use App\Http\Controllers\Api\Platform\PaymentController;
use App\Http\Controllers\Api\Platform\NotificationController;
use App\Http\Controllers\Api\Platform\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->name('platform.')->middleware(['auth:sanctum', 'user.active', 'role:super_admin'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:platform.dashboard.view')->name('dashboard.index');

    Route::get('companies', [CompanyController::class, 'index'])
        ->middleware('permission:platform.companies.view')->name('companies.index');
    Route::get('companies/{company}', [CompanyController::class, 'show'])->whereNumber('company')
        ->middleware('permission:platform.companies.view')->name('companies.show');
    Route::patch('companies/{company}/approve', [CompanyController::class, 'approve'])->whereNumber('company')
        ->middleware('permission:platform.companies.approve')->name('companies.approve');
    Route::patch('companies/{company}/reject', [CompanyController::class, 'reject'])->whereNumber('company')
        ->middleware('permission:platform.companies.reject')->name('companies.reject');
    Route::patch('companies/{company}/suspend', [CompanyController::class, 'suspend'])->whereNumber('company')
        ->middleware('permission:platform.companies.suspend')->name('companies.suspend');
    Route::patch('companies/{company}/reactivate', [CompanyController::class, 'reactivate'])->whereNumber('company')
        ->middleware('permission:platform.companies.reactivate')->name('companies.reactivate');

    Route::get('users', [UserController::class, 'index'])
        ->middleware('permission:platform.users.view')->name('users.index');
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')
        ->middleware('permission:platform.users.view')->name('users.show');
    Route::patch('users/{user}/activate', [UserController::class, 'activate'])->whereNumber('user')
        ->middleware('permission:platform.users.manage')->name('users.activate');
    Route::patch('users/{user}/deactivate', [UserController::class, 'deactivate'])->whereNumber('user')
        ->middleware('permission:platform.users.manage')->name('users.deactivate');

    Route::get('plans', [PlanController::class, 'index'])
        ->middleware('permission:platform.plans.view')->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])
        ->middleware('permission:platform.plans.manage')->name('plans.store');
    Route::get('plans/{plan}', [PlanController::class, 'show'])->whereNumber('plan')
        ->middleware('permission:platform.plans.view')->name('plans.show');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->whereNumber('plan')
        ->middleware('permission:platform.plans.manage')->name('plans.update');
    Route::patch('plans/{plan}/activate', [PlanController::class, 'activate'])->whereNumber('plan')
        ->middleware('permission:platform.plans.manage')->name('plans.activate');
    Route::patch('plans/{plan}/deactivate', [PlanController::class, 'deactivate'])->whereNumber('plan')
        ->middleware('permission:platform.plans.manage')->name('plans.deactivate');

    Route::get('subscriptions', [SubscriptionController::class, 'index'])
        ->middleware('permission:platform.subscriptions.view')->name('subscriptions.index');
    Route::post('subscriptions', [SubscriptionController::class, 'store'])
        ->middleware('permission:platform.subscriptions.manage')->name('subscriptions.store');
    Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'show'])->whereNumber('subscription')
        ->middleware('permission:platform.subscriptions.view')->name('subscriptions.show');
    Route::post('subscriptions/{subscription}/activate', [SubscriptionController::class, 'activate'])->whereNumber('subscription')
        ->middleware('permission:platform.subscriptions.manage')->name('subscriptions.activate');
    Route::post('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->whereNumber('subscription')
        ->middleware('permission:platform.subscriptions.manage')->name('subscriptions.cancel');
    Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->whereNumber('subscription')
        ->middleware('permission:platform.subscriptions.manage')->name('subscriptions.renew');

    Route::get('payments', [PaymentController::class, 'index'])
        ->middleware('permission:platform.payments.view')->name('payments.index');
    Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')
        ->middleware('permission:platform.payments.view')->name('payments.show');

    Route::get('notifications', [NotificationController::class, 'index'])
        ->middleware('permission:platform.notifications.view')->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('permission:platform.notifications.view')->name('notifications.unreadCount');
    Route::patch('notifications/read-all', [NotificationController::class, 'readAll'])
        ->middleware('permission:platform.notifications.view')->name('notifications.readAll');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')
        ->middleware('permission:platform.notifications.view')->name('notifications.read');

    Route::get('profile', [ProfileController::class, 'show'])
        ->middleware('permission:platform.profile.manage')->name('profile.show');
    Route::patch('profile', [ProfileController::class, 'update'])
        ->middleware('permission:platform.profile.manage')->name('profile.update');
    Route::patch('profile/password', [ProfileController::class, 'password'])
        ->middleware(['permission:platform.profile.manage', 'throttle:platform-password'])->name('profile.password');
});
