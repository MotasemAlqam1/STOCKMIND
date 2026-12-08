<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\AuthService;
use App\Services\AccountAccess;
class EnsureUserIsActive
{
    public function __construct(private readonly AccountAccess $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) abort(401);
        if (!$this->accounts->current($request->user())) {
            if ($request->hasSession()) app(AuthService::class)->logout($request, currentDeviceOnly: true);
            abort(403, 'Account disabled.');
        }
        return $next($request);
    }
}
