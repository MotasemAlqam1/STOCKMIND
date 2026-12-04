<?php

namespace App\Http\Middleware;

use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.', 'code' => 'unauthenticated'], 401);
        }

        if (!$this->permissions->hasAllPermissions($user, $permissions)) {
            return response()->json(['message' => 'The required permission is missing.', 'code' => 'permission_denied'], 403);
        }

        foreach ($permissions as $permission) {
            if (isset(config('permissions.entitlements')[$permission]) && !$this->permissions->allowsOperation($user, $permission)) {
                return response()->json(['message' => 'The plan does not allow this feature.', 'code' => 'feature_unavailable'], 403);
            }
        }

        return $next($request);
    }
}
