<?php

use App\Http\Controllers\Api\Company\AccountStatusController;
use App\Http\Controllers\Api\Company\DashboardController;
use App\Http\Controllers\Api\Company\EmployeeController;
use App\Http\Controllers\Api\Company\NotificationController;
use App\Http\Controllers\Api\Company\PaymentController;
use App\Http\Controllers\Api\Company\PermissionController;
use App\Http\Controllers\Api\Company\ProfileController;
use App\Http\Controllers\Api\Company\RoleController;
use App\Http\Controllers\Api\Company\SettingsController;
use App\Http\Controllers\Api\Company\SubscriptionController;
use App\Http\Controllers\Api\Company\WarehouseAssignmentController;
use App\Http\Controllers\Api\Company\WorkspaceAccessController;
use Illuminate\Support\Facades\Route;

Route::prefix('company')->name('company.')
    ->middleware(['auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer', 'tenant.session', 'tenant'])
    ->group(function () {
        Route::get('workspace-access', [WorkspaceAccessController::class, 'show'])->name('workspace-access.show');

        Route::middleware(['password.changed', 'permission:company.notifications.view'])->group(function () {
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread');
            Route::patch('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
            Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])
                ->whereNumber('notification')->name('notifications.read');
        });
    });

Route::prefix('company')->name('company.')
    ->middleware(['auth:sanctum', 'user.active', 'role:company_admin', 'tenant.session', 'tenant'])
    ->group(function () {
        Route::get('account-status', [AccountStatusController::class, 'show'])->name('account-status.show');

        Route::middleware('password.changed')->group(function () {
            Route::middleware('permission:company.subscription.view')->group(function () {
                Route::get('subscription', [SubscriptionController::class, 'current'])->name('subscriptions.current');
                Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
                Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'show'])
                    ->whereNumber('subscription')->name('subscriptions.show');
                Route::get('plan-usage', [SubscriptionController::class, 'usage'])->name('subscriptions.usage');
                Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
                Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('payments.show');
            });

            Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');

            Route::middleware(['company.active', 'subscription.active'])->group(function () {
                Route::get('dashboard', [DashboardController::class, 'index'])
                    ->middleware('permission:company.dashboard.view')->name('dashboard.index');

                Route::middleware('permission:company.employees.view')->group(function () {
                    Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
                    Route::get('employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
                    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
                });

                Route::middleware('permission:company.employees.manage')->group(function () {
                    Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
                    Route::patch('employees/{employee}', [EmployeeController::class, 'update'])->whereNumber('employee')->name('employees.update');
                    Route::patch('employees/{employee}/role', [EmployeeController::class, 'updateRole'])->whereNumber('employee')->name('employees.role');
                    Route::patch('employees/{employee}/activate', [EmployeeController::class, 'activate'])->whereNumber('employee')->name('employees.activate');
                    Route::patch('employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->whereNumber('employee')->name('employees.deactivate');
                    Route::patch('employees/{employee}/password', [EmployeeController::class, 'resetPassword'])
                        ->whereNumber('employee')->middleware('throttle:tenant-employee-password')->name('employees.password');
                });

                Route::middleware('permission:company.permissions.manage')->group(function () {
                    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
                    Route::get('employees/{employee}/permissions', [PermissionController::class, 'show'])
                        ->whereNumber('employee')->name('permissions.show');
                    Route::put('employees/{employee}/permissions', [PermissionController::class, 'update'])
                        ->whereNumber('employee')->name('permissions.update');
                    Route::delete('employees/{employee}/permissions/{permission}', [PermissionController::class, 'destroy'])
                        ->whereNumber('employee')->name('permissions.destroy');
                });

                Route::get('warehouses/options', [WarehouseAssignmentController::class, 'options'])
                    ->middleware('permission:company.warehouses.view')->name('warehouses.options');
                Route::get('employees/{employee}/warehouses', [WarehouseAssignmentController::class, 'show'])
                    ->whereNumber('employee')->middleware('permission:company.employees.view,company.warehouses.view')->name('warehouses.show');
                Route::put('employees/{employee}/warehouses', [WarehouseAssignmentController::class, 'update'])
                    ->whereNumber('employee')->middleware('permission:company.employees.manage,company.warehouses.view')->name('warehouses.update');

                Route::get('settings', [SettingsController::class, 'show'])
                    ->middleware('permission:company.settings.manage')->name('settings.show');
                Route::patch('settings', [SettingsController::class, 'update'])
                    ->middleware('permission:company.settings.manage')->name('settings.update');
            });
        });
    });
