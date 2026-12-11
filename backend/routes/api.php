<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HealthController;

Route::get('/health', [HealthController::class,'index']);

require __DIR__.'/stockmind-auth-api.php';
require __DIR__.'/stockmind-platform-api.php';
require __DIR__.'/stockmind-company-api.php';
require __DIR__.'/stockmind-checkout-api.php';
require __DIR__.'/stockmind-stripe-webhook-api.php';
require __DIR__.'/stockmind-operations-api.php';
require __DIR__.'/stockmind-inventory-api.php';
require __DIR__.'/stockmind-purchasing-api.php';
require __DIR__.'/stockmind-intelligence-api.php';
require __DIR__.'/stockmind-ai-api.php';
