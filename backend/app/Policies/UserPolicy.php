<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AccountAccess;
use App\Services\PermissionService;

class UserPolicy
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->permissions->hasPermission($user, 'platform.users.view')
            || $this->permissions->allowsOperation($user, 'company.employees.view');
    }

    public function view(User $user, User $target): bool
    {
        return $this->permissions->hasPermission($user, 'platform.users.view')
            || ($this->isTenantEmployee($user, $target) && $this->permissions->allowsOperation($user, 'company.employees.view'));
    }

    public function update(User $user, User $target): bool
    {
        return $this->isTenantEmployee($user, $target)
            && $this->permissions->allowsOperation($user, 'company.employees.manage');
    }

    public function createEmployee(User $user): bool
    {
        return $this->accounts->current($user)?->role === UserRole::CompanyAdmin
            && $this->permissions->allowsOperation($user, 'company.employees.manage');
    }

    public function viewEmployeePermissions(User $user, User $target): bool
    {
        return $this->isTenantEmployee($user, $target)
            && $this->permissions->allowsOperation($user, 'company.permissions.manage');
    }

    public function changeRole(User $user, User $target, UserRole $role): bool
    {
        return isset(config('permissions.ceilings')[$role->value]) && $this->update($user, $target);
    }

    public function managePermissions(User $user, User $target): bool
    {
        return $this->permissions->canManageOverrides($user, $target);
    }

    public function managePlatformAvailability(User $actor, User $target): bool
    {
        $role = UserRole::tryFrom((string) $target->getRawOriginal('role'));

        return $this->permissions->hasPermission($actor, 'platform.users.manage')
            && $target->id !== $actor->id && $role !== null && $role !== UserRole::SuperAdmin
            && $target->company_id !== null && $target->company()->exists();
    }

    private function isTenantEmployee(User $user, User $target): bool
    {
        $actor = $this->accounts->current($user);
        $employee = User::query()->find($target->getRawOriginal('id'));

        return $actor?->role === UserRole::CompanyAdmin && $employee
            && $actor->company_id === $employee->company_id
            && isset(config('permissions.ceilings')[$employee->getRawOriginal('role')]);
    }
}
