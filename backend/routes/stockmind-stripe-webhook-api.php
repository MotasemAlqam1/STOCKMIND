<?php

use App\Http\Controllers\Api\StripeWebhookController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::post('webhooks/stripe', StripeWebhookController::class)
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->name('webhooks.stripe');
