<?php

use App\Http\Controllers\Api\Company\{InventoryIntelligenceController, ReplenishmentSettingsController};
use Illuminate\Support\Facades\Route;

Route::prefix('company/inventory-intelligence/warehouses/{warehouse}')->name('company.inventory-intelligence.')
    ->where(['warehouse' => '[0-9]+', 'part' => '[0-9]+'])
    ->middleware([
        'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active',
    ])->group(function () {
        Route::middleware(['permission:company.reports.view,company.inventory.view', 'throttle:intelligence-read'])->group(function () {
            Route::get('/overview', [InventoryIntelligenceController::class, 'overview'])->name('overview');
            Route::get('/parts/{part}/demand', [InventoryIntelligenceController::class, 'demand'])->name('demand');
        });
        Route::get('/parts/{part}/settings', [ReplenishmentSettingsController::class, 'show'])
            ->middleware(['permission:company.inventory.view,company.forecasting.view', 'throttle:intelligence-read'])
            ->name('settings.show');
        Route::put('/parts/{part}/settings', [ReplenishmentSettingsController::class, 'update'])
            ->middleware(['permission:company.inventory.view,company.forecasting.view,company.settings.manage', 'throttle:intelligence-write'])
            ->name('settings.update');
        Route::get('/parts/{part}/forecast', [InventoryIntelligenceController::class, 'forecast'])
            ->middleware(['permission:company.inventory.view,company.forecasting.view', 'throttle:intelligence-read'])
            ->name('forecast');
        Route::get('/parts/{part}/recommendations', [InventoryIntelligenceController::class, 'recommendations'])
            ->middleware([
                'permission:company.inventory.view,company.forecasting.view,company.purchase_orders.view,company.suppliers.view',
                'throttle:intelligence-read',
            ])->name('recommendations');
    });
