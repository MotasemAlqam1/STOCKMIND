<?php

use App\Http\Controllers\Api\Company\PurchaseOrderController;
use App\Http\Controllers\Api\Company\ShipmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('company/purchase-orders')->name('company.purchasing.orders.')
    ->where(['order' => '[0-9]+'])
    ->middleware([
        'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active',
        'permission:company.purchase_orders.view',
    ])->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [PurchaseOrderController::class, 'show'])->name('show');
        Route::middleware('permission:company.purchase_orders.create')->group(function () {
            Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
            Route::post('/{order}/submit', [PurchaseOrderController::class, 'submit'])->name('submit');
        });
        Route::middleware('permission:company.purchase_orders.manage')->group(function () {
            Route::patch('/{order}', [PurchaseOrderController::class, 'update'])->name('update');
            Route::post('/{order}/mark-ordered', [PurchaseOrderController::class, 'markOrdered'])->name('markOrdered');
            Route::post('/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('cancel');
        });
        Route::middleware('permission:company.purchase_orders.approve')->group(function () {
            Route::post('/{order}/approve', [PurchaseOrderController::class, 'approve'])->name('approve');
            Route::post('/{order}/reject', [PurchaseOrderController::class, 'reject'])->name('reject');
        });
    });

Route::prefix('company/shipments')->name('company.purchasing.shipments.')
    ->where(['shipment' => '[0-9]+'])
    ->middleware([
        'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active',
        'permission:company.shipments.view',
    ])->group(function () {
        Route::get('/', [ShipmentController::class, 'index'])->name('index');
        Route::middleware('permission:company.shipments.receive')->group(function () {
            Route::get('/order-options', [ShipmentController::class, 'orderOptions'])->name('orderOptions');
            Route::get('/{shipment}/worksheet', [ShipmentController::class, 'worksheet'])->name('worksheet');
            Route::post('/', [ShipmentController::class, 'store'])->name('store');
            Route::patch('/{shipment}', [ShipmentController::class, 'update'])->name('update');
            Route::put('/{shipment}/inspection', [ShipmentController::class, 'inspect'])->name('inspect');
            Route::put('/{shipment}/allocations', [ShipmentController::class, 'allocate'])->name('allocate');
            Route::post('/{shipment}/cancel', [ShipmentController::class, 'cancel'])->name('cancel');
        });
        Route::get('/{shipment}', [ShipmentController::class, 'show'])->name('show');
        Route::put('/{shipment}/confirmation', [ShipmentController::class, 'confirm'])
            ->middleware('permission:company.shipments.confirm')->name('confirm');
    });
