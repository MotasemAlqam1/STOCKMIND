<?php

namespace App\Http\Middleware;

use App\Services\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function __construct(private readonly AccountAccess $accounts) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (!$request->user()) {
            return response()->json(['message' => 'Unauthenticated.', 'code' => 'unauthenticated'], 401);
        }

        $user = $this->accounts->current($request->user());

        if (!$user || !in_array($user->role->value, $roles, true)) {
            return response()->json(['message' => 'The required role is missing.', 'code' => 'role_denied'], 403);
        }

        return $next($request);
    }
}
