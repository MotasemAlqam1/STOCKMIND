<?php
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
// Included from api.php: /api prefix is applied by Laravel.
Route::get('/auth/me', [AuthController::class, 'me'])
    ->middleware(['auth:sanctum', 'user.active', 'tenant.session'])->name('stockmind.me');

Route::patch('/auth/password', [AuthController::class, 'password'])
    ->middleware(['auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'throttle:tenant-password'])->name('stockmind.password');
