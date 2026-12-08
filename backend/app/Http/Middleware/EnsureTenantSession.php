<?php

namespace App\Http\Middleware;

use App\Services\{AccountAccess, AuthService, TenantSessionCredentials};
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantSession
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly TenantSessionCredentials $credentials,
        private readonly AuthService $auth,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->accounts->current($request->user());
        abort_unless($user, 403, 'Account disabled.');
        if (!$user->isSuperAdmin() && !$this->credentials->matches($request, $user)) {
            if ($request->hasSession()) {
                $this->auth->logout($request, currentDeviceOnly: true);
            }

            return response()->json(['message' => 'Unauthenticated.', 'code' => 'unauthenticated'], 401);
        }

        return $next($request);
    }
}
