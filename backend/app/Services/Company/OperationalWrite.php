<?php

namespace App\Services\Company;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, User};
use App\Services\{AccountAccess, CompanyAccess, EmployeeCapacity, TenantSessionCredentials};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationalWrite
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly CompanyAccess $access,
        private readonly TenantSessionCredentials $credentials,
    ) {}

    public function run(Request $request, Closure $operation, ?string $employeeId = null): mixed
    {
        $employeeId = $employeeId === null ? null : (ltrim($employeeId, '0') ?: '0');

        return DB::transaction(function () use ($request, $operation, $employeeId) {
            $company = Company::query()->forTenant()->lockForUpdate()->firstOrFail();
            $actorId = $request->user()->id;
            $ids = $employeeId === null ? [$actorId] : [$actorId, $employeeId];
            $users = User::query()->forTenant()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get($actorId);
            abort_unless($actor && $this->accounts->isEligible($actor) && $actor->role === UserRole::CompanyAdmin, 403);
            abort_unless($this->credentials->matches($request, $actor), 401);
            if ($actor->must_change_password) {
                $this->deny('password_change_required', 'Change your temporary password to continue.');
            }
            if ($company->getRawOriginal('status') !== CompanyStatus::Active->value) {
                $this->deny('company_inactive', 'An active company is required.');
            }
            if (!$this->access->activeSubscription($company->id, lock: true)) {
                $this->deny('subscription_inactive', 'A valid active subscription is required.');
            }
            $employee = $users->get($employeeId);
            if ($employeeId !== null) {
                abort_unless($employee && in_array($employee->getRawOriginal('role'), EmployeeCapacity::roles(), true), 404);
            }

            return $operation($company, $actor, $employee);
        }, 3);
    }

    private function deny(string $code, string $message): never
    {
        abort(response()->json(['message' => $message, 'code' => $code], 403));
    }
}
