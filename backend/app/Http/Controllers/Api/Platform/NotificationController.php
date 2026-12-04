<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Requests\Platform\PlatformMutation;
use App\Http\Resources\Platform\NotificationResource;
use App\Services\Platform\NotificationService;
use Illuminate\Http\{JsonResponse, Request, Response};
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters($this->notifications->forPlatformUser($request->user()), $filters, ['type']);
        if (array_key_exists('read', $filters)) {
            $request->boolean('read') ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        }

        return NotificationResource::collection(PlatformList::paginate($query, $filters));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $this->notifications->forPlatformUser($request->user())->whereNull('read_at')->count()]]);
    }

    public function read(PlatformMutation $request, string $notification): Response
    {
        $query = $this->notifications->forPlatformUser($request->user())->whereKey($notification);
        abort_unless((clone $query)->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function readAll(PlatformMutation $request): Response
    {
        $this->notifications->forPlatformUser($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }
}
