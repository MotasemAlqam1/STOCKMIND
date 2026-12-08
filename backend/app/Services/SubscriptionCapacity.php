<?php

namespace App\Services;

use App\Models\{Part, Subscription, Warehouse};
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;

class SubscriptionCapacity
{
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

    public static function activeWarehouses(int $companyId): Builder
    {
        return Warehouse::query()->where('company_id', $companyId)->where('is_active', true);
    }

    public static function activeParts(int $companyId): Builder
    {
        return Part::query()->where('company_id', $companyId)->where('is_active', true);
    }

    // The caller holds the company row lock and supplies the qualifying locked subscription.
    public function requireWarehouseSeat(Subscription $subscription): void
    {
        $this->requireSeat($subscription, 'warehouse', self::activeWarehouses($subscription->company_id));
    }

    public function requirePartSeat(Subscription $subscription): void
    {
        $this->requireSeat($subscription, 'part', self::activeParts($subscription->company_id));
    }

    public function requireSeat(Subscription $subscription, string $resource, Builder $active): void
    {
        $key = $resource.'_limit';
        [$state, $limit] = self::limit($subscription->plan_snapshot, $key);

        if ($state === 'unknown') {
            throw new Conflict($key.'_unavailable', "The purchased {$resource} limit requires review.");
        }
        // A locking read of the last permitted seat uses current data, even under REPEATABLE READ.
        if ($state === 'finite' && $active->orderBy('id')->offset($limit - 1)->lockForUpdate()->first(['id'])) {
            throw new Conflict($key.'_reached', "The purchased {$resource} limit has been reached.");
        }
    }
}
