<?php

namespace App\Support\Tenancy;

use App\Models\User;
use App\Services\AccountAccess;
use Closure;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TenantContext
{
    private ?int $companyId = null;

    public function __construct(private readonly AccountAccess $accounts) {}

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function requireCompanyId(): int
    {
        return $this->companyId ?? throw new NotFoundHttpException('Tenant context is required.');
    }

    public function runFor(User $identity, Closure $callback): mixed
    {
        $account = $this->accounts->current($identity);
        abort_if($account?->company_id === null, 403, 'Tenant access is required.');

        $previousCompany = $this->companyId;
        $this->companyId = $account->company_id;

        try {
            return $callback();
        } finally {
            $this->companyId = $previousCompany;
        }
    }
}
