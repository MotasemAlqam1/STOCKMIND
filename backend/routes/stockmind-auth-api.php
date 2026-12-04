<?php
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
// Included from api.php: /api prefix is applied by Laravel.
Route::get('/auth/me', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'user.active'])->name('stockmind.me');
