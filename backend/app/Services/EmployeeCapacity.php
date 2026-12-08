<?php

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Models\{Company, User};
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

class EmployeeCapacity
{
    public function __construct(private readonly CompanyAccess $access) {}

    public static function employees(Builder $query): Builder
    {
        $roles = self::roles();
        $query->whereIn('role', $roles);
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // Keep the indexable filter and exclude malformed legacy roles under case-insensitive collations.
            $query->whereIn(new Expression('BINARY '.$query->qualifyColumn('role')), $roles);
        }

        return $query;
    }

    public static function roles(): array
    {
        return array_keys(config('permissions.ceilings'));
    }

    public static function limit(array $snapshot, string $key): array
    {
        if (array_key_exists($key, $snapshot)) {
            $value = $snapshot[$key];
            if ($value === null) {
                return ['unlimited', null];
            }
            if (is_int($value) && $value >= 1 && $value <= 4294967295) {
                return ['finite', $value];
            }
        }

        return ['unknown', null];
    }

    // Call inside the transaction after taking the company row lock.
    public function requireSeat(Company $company, bool $platform = false): void
    {
        if ($company->getRawOriginal('status') !== CompanyStatus::Active->value) {
            $this->deny('company_inactive', 'An active company is required.', $platform);
        }
        $subscription = $this->access->activeSubscription($company->id, lock: true);
        if (!$subscription) {
            $this->deny('subscription_inactive', 'A valid active subscription is required.', $platform);
        }

        [$state, $limit] = self::limit($subscription->plan_snapshot, 'employee_limit');
        if ($state === 'unknown') {
            throw new Conflict('employee_limit_unavailable', 'The purchased employee limit requires review.');
        }
        if ($state === 'finite' && self::employees(User::query()->where('company_id', $company->id))->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->get(['id'])->count() >= $limit) {
            throw new Conflict('employee_limit_reached', 'The purchased employee limit has been reached.');
        }
    }

    private function deny(string $code, string $message, bool $platform): never
    {
        if ($platform) {
            throw new Conflict($code, $message);
        }

        abort(response()->json(['message' => $message, 'code' => $code], 403));
    }
}
