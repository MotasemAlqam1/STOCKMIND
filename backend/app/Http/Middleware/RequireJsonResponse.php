<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class RequireJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->expectsJson()) return response()->json(['message'=>'Send Accept: application/json.'],406);
        return $next($request);
    }
}
