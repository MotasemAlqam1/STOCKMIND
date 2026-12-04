<?php

namespace App\Services;

use App\Enums\PermissionEffect;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class PermissionService
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly CompanyAccess $companies,
    ) {}

    public function permissionsFor(User $user): array
    {
        $account = $this->accounts->current($user);

        return $account ? $this->effectivePermissions($account) : [];
    }

    public function hasPermission(User $user, string $permission): bool
    {
        return $this->hasAllPermissions($user, [$permission]);
    }

    public function hasAnyPermission(User $user, array $permissions): bool
    {
        return array_intersect($permissions, $this->permissionsFor($user)) !== [];
    }

    public function hasAllPermissions(User $user, array $permissions): bool
    {
        return $permissions !== [] && array_diff($permissions, $this->permissionsFor($user)) === [];
    }

    public function allowsOperation(User $user, string $permission): bool
    {
        $account = $this->accounts->current($user);

        if (!$account || !in_array($permission, $this->effectivePermissions($account), true)) {
            return false;
        }

        if ($account->role === UserRole::SuperAdmin) {
            return true;
        }

        $feature = config('permissions.entitlements')[$permission] ?? null;

        return $feature === null
            ? $this->companies->allowsOperations($account->company_id)
            : $this->companies->hasEntitlement($account->company_id, $feature);
    }

    public function canManageOverrides(User $actor, User $target): bool
    {
        $administrator = $this->accounts->current($actor);
        $employee = $this->accounts->current($target);

        return $this->canManage($administrator, $employee);
    }

    public function grant(User $actor, User $target, string $permission): UserPermission
    {
        return $this->writeOverride($actor, $target, $permission, PermissionEffect::Grant);
    }

    public function revoke(User $actor, User $target, string $permission): UserPermission
    {
        return $this->writeOverride($actor, $target, $permission, PermissionEffect::Revoke);
    }

    private function effectivePermissions(User $user): array
    {
        $defaults = config('permissions.defaults.'.$user->role->value, []);
        $ceiling = config('permissions.ceilings.'.$user->role->value, []);

        if ($ceiling === []) {
            return $defaults;
        }

        $grants = [];
        $revocations = [];
        $overrides = $user->permissionOverrides()->where('company_id', $user->company_id)
            ->with('assignedBy')->get();

        foreach ($overrides as $override) {
            $permission = $override->permission;

            if (!$this->canDelegate($user, $permission)) {
                continue;
            }

            $effect = PermissionEffect::tryFrom((string) $override->getRawOriginal('effect'));

            if ($effect === PermissionEffect::Revoke) {
                $revocations[] = $permission;
            } elseif ($effect === PermissionEffect::Grant && $this->validGrantor($user, $override->assignedBy, $permission)) {
                $grants[] = $permission;
            }
        }

        return array_values(array_diff(array_unique([...$defaults, ...$grants]), $revocations));
    }

    private function writeOverride(User $actor, User $target, string $permission, PermissionEffect $effect): UserPermission
    {
        if (!$actor->exists || !$target->exists) {
            throw new AuthorizationException('Permission override is not allowed.');
        }

        return DB::transaction(function () use ($actor, $target, $permission, $effect) {
            // Lock both persisted identities in the same order for all override writes.
            $actorId = $actor->getRawOriginal('id');
            $targetId = $target->getRawOriginal('id');
            $users = User::query()->whereKey([$actorId, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $administrator = $users->get($actorId);
            $employee = $users->get($targetId);

            if (!$this->canManage($administrator, $employee)
                || !$this->canDelegate($employee, $permission)
                || !in_array($permission, $this->effectivePermissions($administrator), true)) {
                throw new AuthorizationException('Permission override is not allowed.');
            }

            $override = UserPermission::query()->where('company_id', $employee->company_id)
                ->where('user_id', $employee->id)
                ->where('permission', $permission)
                ->first() ?? new UserPermission;

            $override->forceFill([
                'company_id' => $employee->company_id,
                'user_id' => $employee->id,
                'permission' => $permission,
                'effect' => $effect,
                'assigned_by' => $administrator->id,
            ])->save();

            return $override;
        }, 3);
    }

    private function canManage(?User $actor, ?User $target): bool
    {
        return $actor && $target
            && $this->accounts->isEligible($actor) && $this->accounts->isEligible($target)
            && $actor->role === UserRole::CompanyAdmin
            && isset(config('permissions.ceilings')[$target->role->value])
            && $actor->company_id === $target->company_id
            && $actor->id !== $target->id
            && in_array('company.permissions.manage', $this->effectivePermissions($actor), true)
            && $this->companies->allowsOperations($actor->company_id);
    }

    private function canDelegate(User $target, string $permission): bool
    {
        return in_array($permission, config('permissions.company'), true)
            && in_array($permission, config('permissions.ceilings.'.$target->role->value, []), true)
            && !in_array($permission, config('permissions.non_delegable'), true);
    }

    private function validGrantor(User $target, ?User $grantor, string $permission): bool
    {
        return $grantor && $grantor->is_active
            && $grantor->company_id === $target->company_id
            && $grantor->getRawOriginal('role') === UserRole::CompanyAdmin->value
            && in_array($permission, config('permissions.defaults.company_admin'), true);
    }
}
