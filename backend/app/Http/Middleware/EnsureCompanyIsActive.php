<?php

namespace App\Http\Middleware;

use App\Services\CompanyAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyIsActive
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CompanyAccess $companies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->companies->isActive($this->tenant->requireCompanyId())) {
            return response()->json(['message' => 'An active company is required.', 'code' => 'company_inactive'], 403);
        }

        return $next($request);
    }
}
