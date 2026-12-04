<?php

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class CompanyAccess
{
    public function isActive(int $companyId): bool
    {
        return Company::query()->whereKey($companyId)
            ->first(['status'])?->getRawOriginal('status') === CompanyStatus::Active->value;
    }

    public function activeSubscription(int $companyId): ?Subscription
    {
        $subscriptions = $this->activeWindows(now())->where('company_id', $companyId)
            ->limit(2)
            ->get();

        if ($subscriptions->count() !== 1) {
            return null;
        }

        $subscription = $subscriptions->first();

        return $subscription->getRawOriginal('status') === SubscriptionStatus::Active->value
            && !str_starts_with($subscription->getRawOriginal('starts_at'), '0000-')
            && is_array($subscription->plan_snapshot) && !array_is_list($subscription->plan_snapshot)
            ? $subscription
            : null;
    }

    public function activeWindows(CarbonInterface $now): Builder
    {
        return Subscription::query()->where('status', SubscriptionStatus::Active->value)
            ->whereNull('cancelled_at')->where('starts_at', '<=', $now)->where('expires_at', '>', $now);
    }

    public function healthySubscriptions(CarbonInterface $now): Builder
    {
        $windows = $this->activeWindows($now);
        $singleWindows = (clone $windows)->select('company_id')->groupBy('company_id')->havingRaw('COUNT(*) = 1');
        $sqlite = $windows->getConnection()->getDriverName() === 'sqlite';

        return $windows->whereIn('company_id', $singleWindows)
            ->where('starts_at', 'not like', '0000-%')
            ->whereRaw($sqlite
                ? "CASE WHEN json_valid(plan_snapshot) THEN json_type(plan_snapshot) = 'object' AND json(plan_snapshot) <> '{}' ELSE 0 END"
                : "BINARY status = 'active' AND JSON_TYPE(plan_snapshot) = 'OBJECT' AND JSON_LENGTH(plan_snapshot) > 0");
    }

    public function allowsOperations(int $companyId): bool
    {
        return $this->isActive($companyId) && $this->activeSubscription($companyId) !== null;
    }

    public function hasEntitlement(int $companyId, string $feature): bool
    {
        if (!in_array($feature, config('permissions.entitlements'), true) || !$this->isActive($companyId)) {
            return false;
        }

        $snapshot = $this->activeSubscription($companyId)?->plan_snapshot;

        return ($snapshot[$feature] ?? null) === true;
    }
}
