<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Requests\Company\AiMessageRequest;
use App\Services\AI\{AiConversationService, AiProviderFailure};
use Illuminate\Http\JsonResponse;

class AiMessageController
{
    public function store(AiMessageRequest $request, AiConversationService $conversations): JsonResponse
    {
        try {
            $turn = $conversations->send($request, $request->validated());
        } catch (AiProviderFailure $error) {
            return response()->json(['code' => $error->identifier, 'message' => $error->getMessage()],
                $error->status, ['Cache-Control' => 'no-store']);
        }

        return response()->json(['data' => $turn], 201, ['Cache-Control' => 'no-store']);
    }
}
