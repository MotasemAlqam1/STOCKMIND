<?php

namespace App\Services\Company\Intelligence;

use App\Enums\UserRole;
use App\Models\{Part, ReplenishmentSetting, User, Warehouse};
use App\Services\CompanyAccess;
use App\Support\Platform\Conflict;
use Brick\Math\{BigInteger, RoundingMode};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class DemandAnalyticsService
{
    public const BACKTEST_DAYS = 60;

    public function __construct(
        private readonly AnalyticsSnapshot $snapshot,
        private readonly IntelligenceScope $scope,
        private readonly ReplenishmentSettingsService $settings,
        private readonly SupplySnapshot $supply,
        private readonly DemandHistory $history,
    ) {}

    public function overview(User $actor, int $warehouse, array $filters): LengthAwarePaginator
    {
        return $this->snapshot->run(function () use ($actor, $warehouse, $filters): LengthAwarePaginator {
            $location = $this->scope->warehouse($actor, $warehouse);
            if (isset($filters['part_id'])) {
                $this->scope->parts()->findOrFail((int) $filters['part_id']);
            }
            $query = $this->scope->parts()->select('parts.*')->join('replenishment_settings as rs', function ($join) use ($location): void {
                $join->on('rs.company_id', 'parts.company_id')->on('rs.part_id', 'parts.id')->where('rs.warehouse_id', $location->id);
            })->addSelect(['rs.demand_window_days', 'rs.dead_stock_days'])
                ->when(isset($filters['part_id']), fn (Builder $query) => $query->whereKey((int) $filters['part_id']));
            $page = $query->orderBy('parts.id')->paginate((int) ($filters['per_page'] ?? 15))->appends($filters);
            $policies = $page->getCollection()->keyBy('id');
            $rows = $this->analyze($actor, $location, $page->getCollection(), $policies, $filters, includeSeries: false);

            return $page->setCollection($rows->values());
        });
    }

    public function demand(User $actor, int $warehouse, int $part, array $filters, bool $includeSeries = true): array
    {
        return $this->detail($actor, $warehouse, $part, $filters, $includeSeries);
    }

    public function forecastHistory(User $actor, int $warehouse, int $part, array $filters): array
    {
        return $this->detail($actor, $warehouse, $part, $filters, timeline: true);
    }

    private function detail(User $actor, int $warehouse, int $part, array $filters, bool $includeSeries = false, bool $timeline = false): array
    {
        return $this->snapshot->run(function () use ($actor, $warehouse, $part, $filters, $includeSeries, $timeline): array {
            $location = $this->scope->warehouse($actor, $warehouse);
            $record = $this->scope->parts()->findOrFail($part);
            $policy = $this->settings->settings($warehouse, $part)->first() ?? $this->settings->defaults();

            return $this->analyze($actor, $location, collect([$record]), collect([$part => $policy]), $filters, $includeSeries, $timeline)->get($part);
        });
    }

    private function analyze(User $actor, Warehouse $warehouse, Collection $parts, Collection $policies, array $filters, bool $includeSeries, bool $timeline = false): Collection
    {
        if ($parts->isEmpty()) {
            return collect();
        }
        $until = CarbonImmutable::now('UTC')->startOfDay();
        $windows = $policies->map(fn (Part|ReplenishmentSetting $policy) => $this->windows($policy, $filters));
        $maxDays = $windows->max(fn (array $window) => max($window[0] + ($timeline ? self::BACKTEST_DAYS : 0), $window[1]));
        $ids = $parts->pluck('id')->all();
        $onHand = $this->supply->onHand($actor, $warehouse, $ids);
        $anchors = CompanyAccess::date($warehouse->getRawOriginal('created_at'))
            ? $this->history->anchors($actor, $warehouse, $ids, $until) : [];
        $daily = $anchors === [] ? collect() : $this->history->daily($actor, $warehouse, $ids, $until->subDays($maxDays), $until, $timeline);
        $scope = $actor->role === UserRole::CompanyAdmin ? 'warehouse_history' : 'active_assigned_hierarchy';

        return $parts->mapWithKeys(function (Part $part) use ($warehouse, $windows, $onHand, $anchors, $daily, $scope, $until, $includeSeries, $timeline): array {
            [$days, $deadDays] = $windows->get($part->id);
            $validDates = CompanyAccess::date($warehouse->getRawOriginal('created_at'))
                && CompanyAccess::date($part->getRawOriginal('created_at'));
            $anchor = $validDates ? CompanyAccess::date($anchors[$part->id] ?? null)?->utc() : null;
            $start = $anchor?->startOfDay()->addDay();
            $facts = $daily->get($part->id, collect())->keyBy('day');
            $window = $this->period($until, $start, $days, $facts, $includeSeries);
            $dead = $this->period($until, $start, $deadDays, $facts, false);
            $stock = $onHand[$part->id] ?? '0';
            $required = max(7, intdiv(3 * $days + 3, 4));
            $status = match (true) {
                !$validDates || $window['incomplete_days'] > 0 => 'incomplete_history',
                $window['eligible_days'] < $required => 'insufficient_history',
                $window['units']->isZero() => 'zero_observed_demand',
                default => 'sufficient',
            };
            $usable = in_array($status, ['sufficient', 'zero_observed_demand'], true);
            $units = $window['units'];
            $eligible = $window['eligible_days'];
            $coverage = $status === 'sufficient'
                ? BigInteger::of($stock)->multipliedBy($eligible)->toBigDecimal()->dividedBy($units, 3, RoundingMode::HalfUp)
                : null;
            $classification = $this->classify($status, $stock, $window, $dead, $deadDays);
            $window['units'] = (string) $units;

            $result = [
                'warehouse_id' => (string) $warehouse->id, 'part_id' => (string) $part->id,
                'part_name' => $part->name, 'part_name_ar' => $part->name_ar, 'sku' => $part->sku, 'units_on_hand' => $stock,
                'stockout' => $stock === '0', 'history_scope' => $scope, 'timezone' => 'UTC',
                'since' => $until->subDays($days)->toDateString(), 'until' => $until->toDateString(),
                'anchor_date' => $anchor?->toDateString(), 'observation_start' => $start?->toDateString(),
                'requested_days' => $days, 'required_days' => $required, ...$window,
                'sufficiency' => $status,
                'average_daily_demand' => $usable ? (string) $units->toBigDecimal()->dividedBy($eligible, 3, RoundingMode::HalfUp) : null,
                'stock_coverage_days' => $coverage === null ? null : (string) $coverage,
                'coverage_reason' => $coverage === null ? $status : null,
                'classification' => $classification,
                'fast_moving_threshold' => '1.000', 'dead_stock_days' => $deadDays,
                'dead_stock_eligible_days' => $dead['eligible_days'], 'dead_stock_demand_units' => (string) $dead['units'],
            ];

            return [$part->id => $timeline ? ['analysis' => $result, 'facts' => $facts, 'start' => $start, 'until' => $until] : $result];
        });
    }

    private function windows(Part|ReplenishmentSetting $policy, array $filters): array
    {
        $demand = (int) $policy->demand_window_days;
        $dead = (int) $policy->dead_stock_days;
        if ($demand < 7 || $demand > 180 || $dead < 7 || $dead > 180) {
            throw new Conflict('intelligence_integrity_conflict', 'Stored replenishment windows require review.');
        }

        return [(int) ($filters['window_days'] ?? $demand), $dead];
    }

    public function period(CarbonImmutable $until, ?CarbonImmutable $start, int $days, Collection $facts, bool $includeSeries = false): array
    {
        $eligible = $positive = $incomplete = $depleted = 0;
        $units = BigInteger::zero();
        $series = [];
        $cutoff = $until->toDateString();
        for ($day = $until->subDays($days); $day->lt($until); $day = $day->addDay()) {
            $date = $day->toDateString();
            $fact = $facts->get($date);
            $observed = $start !== null && $day->gte($start);
            $reversed = $fact?->reversed_on ?? null;
            $invalid = $observed && (($fact?->incomplete ?? false) || ($reversed !== null && $reversed < $cutoff));
            $quantity = $observed && !$invalid ? (string) ($fact?->quantity ?? '0') : null;
            $incomplete += (int) $invalid;
            if ($quantity !== null) {
                $eligible++;
                $positive += (int) ($quantity !== '0');
                $depleted += (int) ($fact?->depleted ?? false);
                $units = $units->plus($quantity);
            }
            if ($includeSeries) {
                $series[] = ['date' => $date, 'quantity' => $quantity, 'eligible' => $quantity !== null];
            }
        }

        return [
            'units' => $units, 'eligible_days' => $eligible, 'positive_demand_days' => $positive,
            'incomplete_days' => $incomplete, 'unobserved_days' => $days - $eligible - $incomplete,
            'source_shelf_depletion_days' => $depleted, ...($includeSeries ? ['series' => $series] : []),
        ];
    }

    private function classify(string $status, string $stock, array $window, array $dead, int $days): ?string
    {
        return match (true) {
            !in_array($status, ['sufficient', 'zero_observed_demand'], true) => null,
            $stock !== '0' && $dead['incomplete_days'] > 0 => null,
            $stock !== '0' && $dead['units']->isZero() => $dead['eligible_days'] === $days ? 'dead_stock' : 'insufficient_history',
            $window['units']->isGreaterThanOrEqualTo($window['eligible_days']) => 'fast_moving',
            $stock === '0' && $window['units']->isZero() => 'no_observed_demand',
            default => 'slow_moving',
        };
    }
}
