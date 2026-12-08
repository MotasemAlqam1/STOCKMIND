<?php

use App\Http\Controllers\Api\Company\{InventoryController, StockMovementController};
use Illuminate\Support\Facades\Route;

Route::prefix('company/inventory')->name('company.inventory.')
    ->where(['inventory' => '[0-9]+', 'movement' => '[0-9]+'])
    ->middleware([
        'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active',
    ])->group(function () {
        Route::middleware('permission:company.inventory.view')->group(function () {
            Route::get('/', [InventoryController::class, 'index'])->name('index');
            Route::get('/summary', [InventoryController::class, 'summary'])->name('summary');
            Route::get('/movements', [StockMovementController::class, 'index'])->name('movements.index');
            Route::get('/movements/{movement}', [StockMovementController::class, 'show'])->name('movements.show');
            Route::get('/{inventory}', [InventoryController::class, 'show'])->name('show');
        });
        Route::post('/opening-stock', [StockMovementController::class, 'openingStock'])
            ->middleware('permission:company.inventory.adjust')->name('opening-stock');
        Route::post('/receipts', [StockMovementController::class, 'receipt'])
            ->middleware('permission:company.inventory.receive')->name('receipts');
        Route::post('/issues', [StockMovementController::class, 'issue'])
            ->middleware('permission:company.inventory.issue')->name('issues');
        Route::post('/transfers', [StockMovementController::class, 'transfer'])
            ->middleware('permission:company.inventory.transfer')->name('transfers');
        Route::post('/adjustments', [StockMovementController::class, 'adjust'])
            ->middleware('permission:company.inventory.adjust')->name('adjustments');
    });
