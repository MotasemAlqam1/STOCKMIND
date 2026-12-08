<?php

namespace App\Http\Middleware;

use App\Services\AccountAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function __construct(private readonly AccountAccess $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->accounts->current($request->user());
        abort_unless($user, 403, 'Account disabled.');
        if ($user->must_change_password) {
            return response()->json(['message' => 'Change your temporary password to continue.', 'code' => 'password_change_required'], 403);
        }

        return $next($request);
    }
}
