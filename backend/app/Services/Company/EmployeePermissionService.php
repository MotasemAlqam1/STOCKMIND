<?php

namespace App\Services\Company;

use App\Models\{Company, User, UserPermission};
use App\Services\{CompanyAccess, EmployeeCapacity, PermissionService};
use App\Support\Platform\Conflict;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeePermissionService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly CompanyAccess $access,
        private readonly EmployeeService $employees,
        private readonly OperationalWrite $writes,
    ) {}

    public function catalog(User $actor): array
    {
        $authority = $this->permissions->permissionsFor($actor);
        $features = config('permissions.entitlements');
        $snapshot = $this->access->activeSubscription($actor->company_id)?->plan_snapshot ?? [];
        $nonDelegable = config('permissions.non_delegable');

        return array_map(function (string $key) use ($authority, $features, $snapshot, $nonDelegable) {
            $feature = $features[$key] ?? null;
            $restricted = in_array($key, $nonDelegable, true);
            $roles = array_filter(EmployeeCapacity::roles(), fn (string $role) => !$restricted
                && in_array($key, config('permissions.ceilings.'.$role), true));

            return [
                'key' => $key, 'non_delegable' => $restricted, 'assignable_to_roles' => array_values($roles),
                'actor_has_permission' => in_array($key, $authority, true), 'feature' => $feature,
                'feature_available' => $feature === null ? null : ($snapshot[$feature] ?? null) === true,
            ];
        }, config('permissions.company'));
    }

    public function show(User $actor, string $id): array
    {
        $employee = $this->employees->find($id);
        Gate::forUser($actor)->authorize('viewEmployeePermissions', $employee);

        return $this->describe($employee);
    }

    public function upsert(Request $request, string $id, array $overrides): array
    {
        return $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($overrides) {
            $this->authorizeMutation($actor, $employee);
            $this->permissions->updateOverrides($actor, $employee, $overrides);

            return $this->describe($employee);
        }, $id);
    }

    public function reset(Request $request, string $id, string $permission): void
    {
        $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($permission) {
            $this->authorizeMutation($actor, $employee);
            $this->permissions->resetOverride($actor, $employee, $permission);
        }, $id);
    }

    private function authorizeMutation(User $actor, User $employee): void
    {
        Gate::forUser($actor)->authorize('viewEmployeePermissions', $employee);
        if (!$employee->is_active) {
            throw new Conflict('employee_inactive', 'The employee account is inactive.');
        }
        Gate::forUser($actor)->authorize('managePermissions', $employee);
    }

    private function describe(User $employee): array
    {
        $role = $employee->role->value;
        $overrides = UserPermission::query()->forTenant()->where('user_id', $employee->id)
            ->whereIn('permission', config('permissions.company'))->with('assignedBy')->orderBy('permission')->get();

        return [
            'employee_id' => $employee->id, 'role' => $role, 'is_active' => $employee->is_active,
            'role_defaults' => config('permissions.defaults.'.$role),
            'role_ceiling' => config('permissions.ceilings.'.$role),
            'overrides' => $overrides->map(fn (UserPermission $override) => [
                'permission' => $override->permission, 'effect' => $override->getRawOriginal('effect'),
                'currently_applies' => $this->permissions->overrideApplies($employee, $override),
            ])->all(),
            'effective_permissions' => $this->permissions->permissionsFor($employee),
        ];
    }
}
