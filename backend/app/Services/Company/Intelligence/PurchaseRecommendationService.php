<?php

namespace App\Services\Company\Intelligence;

use App\Models\{Company, Supplier, SupplierPart, User};
use App\Services\Company\Inventory\InventoryCommand;
use App\Support\Platform\Conflict;
use Brick\Math\{BigDecimal, BigInteger, BigRational, RoundingMode};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class PurchaseRecommendationService
{
    public function __construct(
        private readonly AnalyticsSnapshot $snapshot,
        private readonly DemandAnalyticsService $demand,
        private readonly SupplySnapshot $supply,
        private readonly ReplenishmentSettingsService $settings,
        private readonly IntelligenceSupplierTerms $terms,
    ) {}

    public function recommend(User $actor, int $warehouse, int $part, array $filters): array
    {
        return $this->snapshot->run(function () use ($actor, $warehouse, $part, $filters): array {
            $demand = $this->demand->demand($actor, $warehouse, $part, $filters, includeSeries: false);
            $today = CarbonImmutable::parse($demand['until'], 'UTC');
            $supply = $this->supply->procurement($actor, $warehouse, $part, $today);
            $policy = $this->settings->settings($warehouse, $part)->first() ?? $this->settings->defaults();
            foreach (['minimum_stock', 'safety_stock'] as $key) {
                if ($policy->$key < 0 || $policy->$key > InventoryCommand::MAX_QUANTITY) {
                    throw new Conflict('intelligence_integrity_conflict', 'Stored replenishment settings require review.');
                }
            }
            $targetDays = $policy->target_coverage_days;
            if ($targetDays < 1 || $targetDays > 90) {
                throw new Conflict('intelligence_integrity_conflict', 'Stored target coverage requires review.');
            }
            $currency = Company::query()->forTenant()->value('currency');
            $currencyValid = is_string($currency) && preg_match('/\A[A-Z]{3}\z/', $currency);
            $supplier = isset($filters['supplier_id'])
                ? Supplier::query()->forTenant()->findOrFail((int) $filters['supplier_id']) : null;
            $preferred = $policy->preferred_supplier_id;
            $preferredTerm = $preferred === null ? null : $this->terms->active($part)->where('supplier_id', $preferred)->first();
            $rate = $demand['average_daily_demand'] === null ? null
                : BigRational::of($demand['units'])->dividedBy($demand['eligible_days']);
            $response = [
                ...$demand, ...$supply, 'minimum_stock' => (string) $policy->minimum_stock,
                'safety_stock' => (string) $policy->safety_stock, 'target_coverage_days' => $targetDays,
                'currency' => $currencyValid ? $currency : null, 'immediate_stockout_risk' => $demand['stockout'] && ($rate?->isPositive() ?? false),
                'same_day_arrival_uncertain' => BigInteger::of($supply['dated_quantities'][$today->toDateString()] ?? '0')->isPositive(),
                'preferred_supplier_id' => $preferred === null ? null : (string) $preferred,
                'preferred_supplier_eligible' => $preferred === null ? null : ($currencyValid && $this->terms->unitCost($preferredTerm) !== null),
                'proposals' => [], 'has_more' => false, 'candidate_count' => 0,
            ];
            if ($rate === null || !$currencyValid) {
                return [...$response, 'status' => $rate === null ? $demand['sufficiency'] : 'invalid_currency'];
            }
            $candidates = $this->terms->active($part)->when($supplier, fn (Builder $query) => $query->where('supplier_id', $supplier->id))
                ->with(['supplier' => fn ($query) => $query->forTenant()->select('id', 'name')])
                ->orderBy('supplier_id')->limit(101)->get();
            if ($candidates->count() > 100) {
                return [...$response, 'status' => 'supplier_filter_required'];
            }
            [$positions, $firstGap] = $this->positions($today, $rate, $supply, $targetDays + ($candidates->max('lead_time_days') ?? 0));
            $proposals = [];
            $invalid = 0;
            foreach ($candidates as $candidate) {
                $price = $this->terms->unitCost($candidate);
                if ($price === null) {
                    $invalid++;
                    continue;
                }
                $proposals[] = $this->proposal(
                    $candidate, $price, $rate, $positions, $firstGap, $targetDays, $policy->minimum_stock, $policy->safety_stock, $preferred,
                );
            }
            usort($proposals, $this->compare(...));
            $status = match (true) {
                $proposals === [] => ($supplier && $invalid > 0) ? 'invalid_supplier_terms' : 'no_eligible_supplier',
                in_array('order_recommended', array_column($proposals, 'status'), true) => 'order_recommended',
                in_array('review_inbound_timing', array_column($proposals, 'status'), true) => 'review_inbound_timing',
                in_array('quantity_overflow', array_column($proposals, 'status'), true) => 'quantity_overflow',
                default => 'no_order_needed',
            };

            return [...$response, 'status' => $status, 'proposals' => array_slice($proposals, 0, 25),
                'has_more' => count($proposals) > 25, 'candidate_count' => count($proposals), 'invalid_candidate_count' => $invalid];
        });
    }

    private function positions(CarbonImmutable $today, BigRational $rate, array $supply, int $horizon): array
    {
        $position = BigInteger::of($supply['units_on_hand']);
        $positions = [];
        $firstGap = null;
        // The ledger snapshot exposes dated supply only through the maximum supported lead plus target.
        for ($day = 0; $day <= min($horizon, 455); $day++) {
            $date = $today->addDays($day)->toDateString();
            if ($firstGap === null && $rate->multipliedBy($day)->isGreaterThan($position)) {
                $firstGap = $day;
            }
            $position = $position->plus($supply['dated_quantities'][$date] ?? '0');
            $positions[$day] = $position;
        }

        return [$positions, $firstGap];
    }

    private function proposal(SupplierPart $term, string $price, BigRational $rate, array $positions, ?int $gap, int $targetDays, int $minimum, int $safety, ?int $preferred): array
    {
        $lead = $term->lead_time_days;
        $horizon = $lead + $targetDays;
        $reorder = BigInteger::max($minimum, $rate->multipliedBy($lead)->plus($safety)->toScale(0, RoundingMode::Ceiling)->toBigInteger());
        $target = BigInteger::max($reorder, $rate->multipliedBy($horizon)->plus($safety)->toScale(0, RoundingMode::Ceiling)->toBigInteger());
        $trigger = $positions[$lead]->isLessThanOrEqualTo($reorder);
        $net = $trigger ? BigInteger::max(0, $target->minus($positions[$horizon])) : BigInteger::zero();
        $quantity = $net->isPositive() ? BigInteger::max($net, $term->minimum_order_quantity) : $net;
        $overflow = $quantity->isGreaterThan(InventoryCommand::MAX_QUANTITY);
        $timingGap = $gap !== null && $gap <= $horizon;
        $status = match (true) {
            $overflow => 'quantity_overflow',
            $quantity->isPositive() => 'order_recommended',
            $timingGap || ($trigger && $positions[$horizon]->isGreaterThan($positions[$lead])) => 'review_inbound_timing',
            default => 'no_order_needed',
        };

        return [
            'supplier_id' => (string) $term->supplier_id, 'supplier_name' => $term->supplier?->name,
            'preferred' => $term->supplier_id === $preferred,
            'status' => $status, 'lead_time_days' => $lead, 'planning_horizon_days' => $horizon,
            'minimum_order_quantity' => (string) $term->minimum_order_quantity, 'unit_cost' => $price,
            'lead_inventory_position' => (string) $positions[$lead], 'target_inventory_position' => (string) $positions[$horizon],
            'reorder_point' => (string) $reorder, 'target_stock' => (string) $target, 'reorder_triggered' => $trigger,
            'timing_gap' => $timingGap, 'first_gap_day' => $timingGap ? $gap : null,
            'net_quantity' => (string) $net, 'moq_increment' => (string) $quantity->minus($net),
            'recommended_quantity' => $overflow ? null : (string) $quantity,
            'estimated_cost' => $overflow ? null : (string) BigDecimal::of($price)->multipliedBy($quantity),
        ];
    }

    private function compare(array $left, array $right): int
    {
        $leftOrder = $left['status'] === 'order_recommended';
        $rightOrder = $right['status'] === 'order_recommended';
        if ($leftOrder && $rightOrder) {
            return ($left['lead_time_days'] <=> $right['lead_time_days'])
                ?: BigDecimal::of($left['estimated_cost'])->compareTo($right['estimated_cost'])
                ?: BigInteger::of($left['minimum_order_quantity'])->compareTo($right['minimum_order_quantity'])
                ?: ((int) $left['supplier_id'] <=> (int) $right['supplier_id']);
        }

        return ($rightOrder <=> $leftOrder) ?: ((int) $left['supplier_id'] <=> (int) $right['supplier_id']);
    }
}
