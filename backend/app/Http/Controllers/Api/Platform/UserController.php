<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Requests\Platform\PlatformMutation;
use App\Http\Resources\Platform\PlatformUserResource;
use App\Models\User;
use App\Services\Platform\PlatformUserService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters(User::query()->with('company:id,name,status'), $filters, ['company_id', 'role', 'is_active']);
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'email', 'phone']);
        }

        return PlatformUserResource::collection(PlatformList::paginate($query, $filters));
    }

    public function show(string $user): PlatformUserResource
    {
        $target = User::query()->with('company:id,name,status')->findOrFail($user);
        Gate::authorize('view', $target);

        return new PlatformUserResource($target);
    }

    public function activate(PlatformMutation $request, string $user, PlatformUserService $service): PlatformUserResource
    {
        return new PlatformUserResource($service->setActive($request->user(), $user, true));
    }

    public function deactivate(PlatformMutation $request, string $user, PlatformUserService $service): PlatformUserResource
    {
        return new PlatformUserResource($service->setActive($request->user(), $user, false));
    }
}
