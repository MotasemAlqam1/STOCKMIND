<?php

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Models\{Company, User};
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

class EmployeeCapacity
{
    public function __construct(private readonly CompanyAccess $access, private readonly SubscriptionCapacity $capacity) {}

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
        return SubscriptionCapacity::limit($snapshot, $key);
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

        $active = self::employees(User::query()->where('company_id', $company->id))->where('is_active', true);
        $this->capacity->requireSeat($subscription, 'employee', $active);
    }

    private function deny(string $code, string $message, bool $platform): never
    {
        if ($platform) {
            throw new Conflict($code, $message);
        }

        abort(response()->json(['message' => $message, 'code' => $code], 403));
    }
}
