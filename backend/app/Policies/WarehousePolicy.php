<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountAccess;
use App\Services\PermissionService;
use App\Services\WarehouseAccessService;

class WarehousePolicy
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly PermissionService $permissions,
        private readonly WarehouseAccessService $warehouses,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->permissions->allowsOperation($user, 'company.warehouses.view');
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->canOperate($user, $warehouse, 'company.warehouses.view');
    }

    public function create(User $user): bool
    {
        return $this->accounts->current($user)?->role === UserRole::CompanyAdmin
            && $this->permissions->allowsOperation($user, 'company.warehouses.manage');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $this->canOperate($user, $warehouse, 'company.warehouses.manage');
    }

    public function canOperate(User $user, Warehouse $warehouse, string $permission): bool
    {
        return str_starts_with($permission, 'company.')
            && $this->permissions->allowsOperation($user, $permission)
            && $this->warehouses->canAccess($user, $warehouse);
    }
}
