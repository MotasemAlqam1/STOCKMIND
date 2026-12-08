<?php

namespace App\Services\Company;

use App\Enums\UserRole;
use App\Models\{Company, User, UserPermission};
use App\Services\{EmployeeCapacity, TenantSessionCredentials};
use App\Services\Platform\SessionRevocation;
use App\Support\Platform\{Conflict, PlatformList};
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly EmployeeCapacity $capacity,
        private readonly SessionRevocation $sessions,
        private readonly TenantSessionCredentials $credentials,
    ) {}

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', User::class);
        $query = PlatformList::filters(EmployeeCapacity::employees(User::query()->forTenant()), $filters, ['role', 'is_active']);
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'email', 'phone']);
        }

        return PlatformList::paginate($query, $filters);
    }

    public function find(string $id): User
    {
        return EmployeeCapacity::employees(User::query()->forTenant())->findOrFail($id);
    }

    public function create(Request $request, #[\SensitiveParameter] array $data): User
    {
        return $this->withEmailConflict(fn () => $this->writes->run($request, function (Company $company, User $actor) use ($data) {
            Gate::forUser($actor)->authorize('createEmployee', User::class);
            $this->capacity->requireSeat($company);
            $employee = new User(Arr::only($data, ['name', 'email', 'phone', 'password']));
            $employee->forceFill([
                'company_id' => $company->id, 'role' => UserRole::from($data['role']),
                'is_active' => true, 'must_change_password' => true,
            ])->save();

            return $employee;
        }));
    }

    public function update(Request $request, string $id, array $data): User
    {
        return $this->withEmailConflict(fn () => $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($data) {
            Gate::forUser($actor)->authorize('update', $employee);
            $employee->fill(Arr::only($data, ['name', 'email', 'phone']));
            if ($employee->isDirty('email')) {
                $employee->email_verified_at = null;
            }
            $employee->save();

            return $employee;
        }, $id));
    }

    public function changeRole(Request $request, string $id, UserRole $role): User
    {
        return $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($role) {
            Gate::forUser($actor)->authorize('changeRole', [$employee, $role]);
            if ($employee->role !== $role) {
                $compatible = array_diff(array_intersect(
                    config('permissions.ceilings.'.$employee->role->value), config('permissions.ceilings.'.$role->value),
                    config('permissions.company'),
                ), config('permissions.non_delegable'));
                UserPermission::query()->forTenant()->where('user_id', $employee->id)->whereNotIn('permission', $compatible)->delete();
                $employee->role = $role;
                $employee->save();
            }

            return $employee;
        }, $id);
    }

    public function setActive(Request $request, string $id, bool $active): User
    {
        return $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($active) {
            Gate::forUser($actor)->authorize('update', $employee);
            if ($active !== $employee->is_active) {
                if ($active) {
                    $this->capacity->requireSeat($company);
                }
                $employee->is_active = $active;
                $this->applyCredentialChange($employee);
            }

            return $employee;
        }, $id);
    }

    public function resetPassword(Request $request, string $id, #[\SensitiveParameter] string $password): void
    {
        $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($password) {
            Gate::forUser($actor)->authorize('update', $employee);
            if (!$employee->is_active) {
                throw new Conflict('employee_inactive', 'The employee account is inactive.');
            }
            $employee->password = $password;
            $employee->must_change_password = true;
            $this->applyCredentialChange($employee);
        }, $id);
    }

    private function applyCredentialChange(User $employee): void
    {
        $this->credentials->rotate($employee);
        $employee->save();
        $this->sessions->revoke($employee);
    }

    private function withEmailConflict(Closure $operation): User
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $exception) {
            $detail = $exception->errorInfo[2] ?? '';
            if (str_contains($detail, 'users_email_unique') || str_contains($detail, 'UNIQUE constraint failed: users.email')) {
                throw ValidationException::withMessages(['email' => 'This email is already registered.']);
            }

            throw $exception;
        }
    }
}
