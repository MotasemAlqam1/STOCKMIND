<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Services\AccountAccess;
use App\Services\CompanyAccess;
use App\Services\PermissionService;

class CompanyPolicy
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly CompanyAccess $companies,
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->permissions->hasPermission($user, 'platform.companies.view');
    }

    public function view(User $user, Company $company): bool
    {
        return $this->viewAny($user) || $this->belongsToCompany($user, $company);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->belongsToCompany($user, $company)
            && $this->permissions->allowsOperation($user, 'company.settings.manage');
    }

    public function approve(User $user, Company $company): bool
    {
        return $this->permissions->hasPermission($user, 'platform.companies.approve');
    }

    public function reject(User $user, Company $company): bool
    {
        return $this->permissions->hasPermission($user, 'platform.companies.reject');
    }

    public function suspend(User $user, Company $company): bool
    {
        return $this->permissions->hasPermission($user, 'platform.companies.suspend');
    }

    public function reactivate(User $user, Company $company): bool
    {
        return $this->permissions->hasPermission($user, 'platform.companies.reactivate');
    }

    public function renewSubscription(User $user, Company $company): bool
    {
        $account = $this->accounts->current($user);

        return $account?->role === UserRole::CompanyAdmin
            && $account->company_id === (int) $company->getRawOriginal('id')
            && $this->companies->isActive($account->company_id)
            && $this->permissions->hasPermission($account, 'company.subscription.manage');
    }

    private function belongsToCompany(User $user, Company $company): bool
    {
        $companyId = $this->accounts->current($user)?->company_id;

        return $companyId !== null && $companyId === (int) $company->getRawOriginal('id');
    }
}
