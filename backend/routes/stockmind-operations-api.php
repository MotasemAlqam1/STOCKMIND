<?php

use App\Http\Controllers\Api\Company\{
    CategoryController, PartController, PartImageController, ShelfController, SupplierController, SupplierPartController,
    WarehouseController, WarehouseFloorController
};
use Illuminate\Support\Facades\Route;

$operational = [
    'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
    'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active',
];

Route::prefix('company/warehouses')->name('company.operations.')
    ->where(['warehouse' => '[0-9]+', 'floor' => '[0-9]+', 'shelf' => '[0-9]+'])
    ->middleware($operational)->group(function () {
        Route::middleware('permission:company.warehouses.view')->group(function () {
            Route::get('/', [WarehouseController::class, 'index'])->name('warehouses.index');
        });

        Route::middleware(['role:company_admin', 'permission:company.warehouses.manage'])->group(function () {
            Route::post('/', [WarehouseController::class, 'store'])->name('warehouses.store');
        });

        Route::prefix('{warehouse}')->middleware('warehouse.access:metadata')->group(function () {
            Route::middleware('permission:company.warehouses.view')->group(function () {
                Route::get('/', [WarehouseController::class, 'show'])->name('warehouses.show');
                Route::get('floors', [WarehouseFloorController::class, 'index'])->name('floors.index');
                Route::get('floors/{floor}', [WarehouseFloorController::class, 'show'])->name('floors.show');
                Route::get('floors/{floor}/shelves', [ShelfController::class, 'index'])->name('shelves.index');
                Route::get('floors/{floor}/shelves/{shelf}', [ShelfController::class, 'show'])->name('shelves.show');
            });

            Route::middleware(['role:company_admin', 'permission:company.warehouses.manage'])->group(function () {
                Route::patch('activate', [WarehouseController::class, 'activate'])->name('warehouses.activate');
                Route::patch('deactivate', [WarehouseController::class, 'deactivate'])->name('warehouses.deactivate');
            });

            Route::middleware(['role:company_admin,warehouse_manager', 'permission:company.warehouses.manage'])->group(function () {
                Route::patch('/', [WarehouseController::class, 'update'])->name('warehouses.update');
                Route::post('floors', [WarehouseFloorController::class, 'store'])->name('floors.store');
                Route::patch('floors/{floor}', [WarehouseFloorController::class, 'update'])->name('floors.update');
                Route::patch('floors/{floor}/activate', [WarehouseFloorController::class, 'activate'])->name('floors.activate');
                Route::patch('floors/{floor}/deactivate', [WarehouseFloorController::class, 'deactivate'])->name('floors.deactivate');
                Route::post('floors/{floor}/shelves', [ShelfController::class, 'store'])->name('shelves.store');
                Route::patch('floors/{floor}/shelves/{shelf}', [ShelfController::class, 'update'])->name('shelves.update');
                Route::patch('floors/{floor}/shelves/{shelf}/activate', [ShelfController::class, 'activate'])->name('shelves.activate');
                Route::patch('floors/{floor}/shelves/{shelf}/deactivate', [ShelfController::class, 'deactivate'])->name('shelves.deactivate');
            });
        });
    });

Route::prefix('company')->name('company.operations.')
    ->where(['category' => '[0-9]+', 'part' => '[0-9]+', 'supplier' => '[0-9]+'])
    ->middleware($operational)->group(function () {
        Route::middleware('permission:company.categories.view')->group(function () {
            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
        });
        Route::middleware(['role:company_admin', 'permission:company.categories.manage'])->group(function () {
            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::patch('categories/{category}/activate', [CategoryController::class, 'activate'])->name('categories.activate');
            Route::patch('categories/{category}/deactivate', [CategoryController::class, 'deactivate'])->name('categories.deactivate');
        });

        Route::middleware('permission:company.parts.view')->group(function () {
            Route::get('parts', [PartController::class, 'index'])->name('parts.index');
            Route::get('parts/{part}', [PartController::class, 'show'])->name('parts.show');
            Route::get('parts/{part}/image', [PartImageController::class, 'show'])->name('parts.image.show');
        });
        Route::middleware(['role:company_admin', 'permission:company.parts.manage'])->group(function () {
            Route::post('parts', [PartController::class, 'store'])->name('parts.store');
            Route::patch('parts/{part}', [PartController::class, 'update'])->name('parts.update');
            Route::patch('parts/{part}/activate', [PartController::class, 'activate'])->name('parts.activate');
            Route::patch('parts/{part}/deactivate', [PartController::class, 'deactivate'])->name('parts.deactivate');
            Route::post('parts/{part}/image', [PartImageController::class, 'store'])->name('parts.image.store');
            Route::delete('parts/{part}/image', [PartImageController::class, 'destroy'])->name('parts.image.destroy');
        });

        Route::middleware('role:company_admin,purchasing_officer')->group(function () {
            Route::middleware('permission:company.suppliers.view')->group(function () {
                Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
                Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
            });
            Route::middleware('permission:company.suppliers.manage')->group(function () {
                Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
                Route::patch('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
                Route::patch('suppliers/{supplier}/activate', [SupplierController::class, 'activate'])->name('suppliers.activate');
                Route::patch('suppliers/{supplier}/deactivate', [SupplierController::class, 'deactivate'])->name('suppliers.deactivate');
            });
            Route::middleware('permission:company.suppliers.view,company.parts.view')->group(function () {
                Route::get('suppliers/{supplier}/parts', [SupplierPartController::class, 'index'])->name('supplier-parts.index');
                Route::get('suppliers/{supplier}/parts/{part}', [SupplierPartController::class, 'show'])->name('supplier-parts.show');
                Route::get('parts/{part}/suppliers', [SupplierPartController::class, 'suppliers'])->name('supplier-parts.suppliers');
            });
            Route::middleware('permission:company.suppliers.manage,company.parts.view')->group(function () {
                Route::post('suppliers/{supplier}/parts', [SupplierPartController::class, 'store'])->name('supplier-parts.store');
                Route::patch('suppliers/{supplier}/parts/{part}', [SupplierPartController::class, 'update'])->name('supplier-parts.update');
                Route::patch('suppliers/{supplier}/parts/{part}/activate', [SupplierPartController::class, 'activate'])->name('supplier-parts.activate');
                Route::patch('suppliers/{supplier}/parts/{part}/deactivate', [SupplierPartController::class, 'deactivate'])->name('supplier-parts.deactivate');
            });
        });
    });
