<?php
use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\RequireJsonResponse;
// Included from web.php: session and CSRF middleware apply to all three routes.
Route::post('/api/auth/register-company', [AuthController::class, 'register'])->middleware([RequireJsonResponse::class, 'throttle:10,1,stockmind-register'])->name('stockmind.register');
Route::post('/login', [AuthController::class, 'login'])->middleware([RequireJsonResponse::class, 'throttle:20,1,stockmind-login'])->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware([RequireJsonResponse::class, 'auth:web'])->name('logout');
