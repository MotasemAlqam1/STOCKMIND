<?php

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

class CompanyAccess
{
    public function isActive(int $companyId): bool
    {
        return Company::query()->whereKey($companyId)
            ->first(['status'])?->getRawOriginal('status') === CompanyStatus::Active->value;
    }

    public function activeSubscription(int $companyId, ?CarbonInterface $at = null, bool $lock = false): ?Subscription
    {
        $subscriptions = $this->activeWindows($at ?? now())->where('company_id', $companyId)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->limit(2)
            ->get();

        if ($subscriptions->count() !== 1) {
            return null;
        }

        $subscription = $subscriptions->first();

        $start = self::date($subscription->getRawOriginal('starts_at'));
        $end = self::date($subscription->getRawOriginal('expires_at'));

        return $subscription->getRawOriginal('status') === SubscriptionStatus::Active->value
            && $start && $end && $start->lt($end)
            && is_array($subscription->plan_snapshot) && !array_is_list($subscription->plan_snapshot)
            ? $subscription
            : null;
    }

    public static function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || str_starts_with($value, '0000-')
            || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone(config('app.timezone')));

        return $parsed && $parsed->format('Y-m-d H:i:s') === $value ? CarbonImmutable::instance($parsed) : null;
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
