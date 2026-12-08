<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\Platform\NotificationResource;
use App\Services\Company\NotificationInboxService;
use Illuminate\Http\{JsonResponse, Response};
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationInboxService $notifications) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return NotificationResource::collection($this->notifications->paginate($request->user(), $request->validated()));
    }

    public function unreadCount(CompanyQuery $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $this->notifications->unreadCount($request->user())]]);
    }

    public function read(CompanyMutation $request, string $notification): Response
    {
        $this->notifications->markRead($request, $notification);

        return response()->noContent();
    }

    public function readAll(CompanyMutation $request): Response
    {
        $this->notifications->markAllRead($request);

        return response()->noContent();
    }
}
