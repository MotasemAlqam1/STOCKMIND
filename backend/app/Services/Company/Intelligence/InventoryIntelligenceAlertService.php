<?php

namespace App\Services\Company\Intelligence;

use App\Enums\UserRole;
use App\Models\{AppNotification, Company, ReplenishmentSetting, User, Warehouse};
use App\Services\CompanyAccess;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class InventoryIntelligenceAlertService
{
    public const TYPE = 'inventory_intelligence';
    private const CURSOR = 'inventory-intelligence:alerts:cursor:v1';
    private const PAIRS = 500;
    private const RECIPIENTS = 2000;
    private const BATCH = 50;

    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly TenantContext $tenant,
        private readonly IntelligenceScope $scope,
        private readonly DemandAnalyticsService $demand,
        private readonly SupplySnapshot $supply,
        private readonly AnalyticsSnapshot $snapshot,
    ) {}

    public function run(bool $dryRun): ?array
    {
        $cache = Cache::store('database');
        if ($dryRun) {
            return $this->scan(true);
        }

        // The command also takes a lock when invoked outside the scheduler.
        $lock = $cache->lock(self::CURSOR.':run', 3600);
        if (!$lock->get()) {
            return null;
        }
        try {
            return $this->scan(false);
        } finally {
            $lock->release();
        }
    }

    private function scan(bool $dryRun): array
    {
        $cache = Cache::store('database');
        [$pairId, $afterUser] = $cache->get(self::CURSOR, [0, 0]);
        $pairs = ReplenishmentSetting::query()->where('id', $afterUser > 0 ? '>=' : '>', $pairId)
            ->orderBy('id')->limit(self::PAIRS)->get();
        $evaluated = $changed = $scanned = 0;
        foreach ($pairs as $pair) {
            $after = $pair->id === $pairId ? $afterUser : 0;
            $scanned++;
            do {
                $limit = min(self::BATCH, self::RECIPIENTS - $evaluated);
                [$count, $updated, $after] = $this->reconcile($pair, $after, $limit, $dryRun);
                $evaluated += $count;
                $changed += $updated;
                if (!$dryRun) {
                    $cache->forever(self::CURSOR, [$pair->id, $count < $limit ? 0 : $after]);
                }
                if ($evaluated === self::RECIPIENTS) {
                    break 2;
                }
            } while ($count === $limit);
        }
        if (!$dryRun && $evaluated < self::RECIPIENTS && ($pairs->count() < self::PAIRS
            || !ReplenishmentSetting::query()->where('id', '>', $pairs->last()->id)->exists())) {
            $cache->forever(self::CURSOR, [0, 0]);
        }

        return ['pairs' => $scanned, 'recipients' => $evaluated, 'changes' => $changed];
    }

    private function reconcile(ReplenishmentSetting $pair, int $after, int $limit, bool $dryRun): array
    {
        return $this->snapshot->run(function () use ($pair, $after, $limit, $dryRun): array {
            Company::query()->whereKey($pair->company_id)->lockForUpdate()->firstOrFail();
            $current = ReplenishmentSetting::query()->where('company_id', $pair->company_id)->find($pair->id);
            if ($current === null) {
                return [0, 0, $after];
            }
            $prefix = self::TYPE.":v1:{$pair->company_id}:{$pair->warehouse_id}:{$pair->part_id}:";
            $keys = ['stockout' => $prefix.'stockout', 'below_minimum' => $prefix.'below_minimum'];
            $notifications = AppNotification::query()->where('company_id', $pair->company_id)
                ->where('type', self::TYPE)->whereIn('deduplication_key', array_values($keys));
            $users = User::query()->where('company_id', $pair->company_id)->where('id', '>', $after)
                ->where(fn (Builder $user) => $user->where(fn (Builder $admin) => $admin->where('role', UserRole::CompanyAdmin->value)
                    ->where('is_active', true)->where('must_change_password', false))
                    ->orWhereExists((clone $notifications)->whereColumn('user_id', 'users.id')->whereNull('resolved_at')->select('id')->toBase()))
                ->orderBy('id')->limit($limit)->lockForUpdate()->get();
            if ($users->isEmpty()) {
                return [0, 0, $after];
            }
            $eligible = $this->companies->hasEntitlement($pair->company_id, 'has_forecasting')
                ? $users->filter($this->eligible(...)) : collect();
            $condition = $eligible->isEmpty() ? null
                : $this->tenant->runFor($eligible->first(), fn () => $this->condition($eligible->first(), $current));
            $existing = $notifications->whereIn('user_id', $users->modelKeys())->get()->groupBy('user_id');
            $changed = 0;
            foreach ($users as $user) {
                $active = $eligible->contains('id', $user->id) ? $condition : null;
                $records = $existing->get($user->id, collect())->keyBy('deduplication_key');
                foreach ($keys as $name => $key) {
                    $changed += (int) $this->transition($user, $key, $records->get($key), $name === $active, $dryRun);
                }
            }

            return [$users->count(), $changed, $users->last()->id];
        }, readOnly: false);
    }

    private function eligible(User $user): bool
    {
        return $user->is_active && !$user->must_change_password && $user->getRawOriginal('role') === UserRole::CompanyAdmin->value;
    }

    private function condition(User $actor, ReplenishmentSetting $pair): ?string
    {
        $warehouse = Warehouse::query()->forTenant()->where('is_active', true)->find($pair->warehouse_id);
        if (!$warehouse || !$this->scope->parts()->whereKey($pair->part_id)->exists()) {
            return null;
        }
        $onHand = $this->supply->onHand($actor, $warehouse, [$pair->part_id])[$pair->part_id] ?? '0';
        if ($onHand !== '0') {
            return BigInteger::of($onHand)->isLessThan($pair->minimum_stock) ? 'below_minimum' : null;
        }
        if ($pair->minimum_stock > 0) {
            return 'stockout';
        }
        $demand = $this->demand->demand($actor, $pair->warehouse_id, $pair->part_id, [], includeSeries: false);

        return $demand['sufficiency'] === 'sufficient' ? 'stockout' : null;
    }

    private function transition(User $user, string $key, ?AppNotification $notification, bool $active, bool $dryRun): bool
    {
        if ($active) {
            if ($notification && $notification->resolved_at === null) {
                return false;
            }
            if (!$dryRun) {
                $notification ??= (new AppNotification)->forceFill([
                    'company_id' => $user->company_id, 'user_id' => $user->id, 'deduplication_key' => $key,
                    'type' => self::TYPE, 'title' => 'Inventory needs attention',
                    'message' => 'Open Inventory Intelligence to review current stock alerts.',
                ]);
                $notification->forceFill(['read_at' => null, 'resolved_at' => null])->save();
            }

            return true;
        }
        if (!$notification || $notification->resolved_at !== null) {
            return false;
        }
        if (!$dryRun) {
            $notification->forceFill(['resolved_at' => now()])->save();
        }

        return true;
    }
}
