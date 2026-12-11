<?php

namespace App\Http\Controllers\Api\Company;

use App\Services\AI\AiConversationService;
use Illuminate\Http\{JsonResponse, Request};

class AiConversationController
{
    public function index(Request $request, AiConversationService $conversations): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($conversations->list($request->user(), $cursor, $limit), 200, ['Cache-Control' => 'no-store']);
    }

    public function show(Request $request, string $conversation, AiConversationService $conversations): JsonResponse
    {
        [$cursor, $limit] = $this->page($request);

        return response()->json($conversations->show($request->user(), strtolower($conversation), $cursor, $limit), 200, ['Cache-Control' => 'no-store']);
    }

    private function page(Request $request): array
    {
        $input = validator(['query' => $request->query()], [
            'query' => ['array:cursor,per_page'],
            'query.cursor' => ['sometimes', 'required', 'string', 'max:1024'],
            'query.per_page' => ['sometimes', 'required', 'integer', 'between:1,30'],
        ])->validate()['query'];

        return [$input['cursor'] ?? null, (int) ($input['per_page'] ?? 20)];
    }
}
