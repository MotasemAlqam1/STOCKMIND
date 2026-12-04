<?php

namespace App\Http\Middleware;

use App\Services\CompanyAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionIsActive
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CompanyAccess $companies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->companies->activeSubscription($this->tenant->requireCompanyId())) {
            return response()->json(['message' => 'A valid active subscription is required.', 'code' => 'subscription_inactive'], 403);
        }

        return $next($request);
    }
}
