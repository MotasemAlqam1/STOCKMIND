<?php

use App\Http\Controllers\Api\Company\{AiConversationController, AiMessageController};
use Illuminate\Support\Facades\Route;

Route::prefix('company/ai')->name('company.ai.')
    ->middleware([
        'auth:sanctum', 'user.active', 'role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer',
        'tenant.session', 'tenant', 'password.changed', 'company.active', 'subscription.active', 'permission:company.ai.use',
    ])->group(function () {
        Route::get('conversations', [AiConversationController::class, 'index'])
            ->middleware('throttle:ai-history')->name('conversations.index');
        Route::get('conversations/{conversation}', [AiConversationController::class, 'show'])->whereUuid('conversation')
            ->middleware('throttle:ai-history')->name('conversations.show');
        Route::post('messages', [AiMessageController::class, 'store'])
            ->middleware('throttle:ai-messages')->name('messages.store');
    });
