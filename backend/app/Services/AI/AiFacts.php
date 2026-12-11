<?php

namespace App\Services\AI;

use App\Enums\AiIntent;
use App\Models\User;
use App\Services\{CompanyAccess, PermissionService};
use App\Services\Company\Intelligence\{DemandAnalyticsService, DemandForecastService, IntelligenceScope, IntelligenceSupplierTerms, PurchaseRecommendationService, ReplenishmentSettingsService};
use App\Services\Company\Inventory\InventoryReadService;
use App\Services\Company\Procurement\ProcurementReadService;
use Brick\Math\BigInteger;
use Illuminate\Support\Arr;

class AiFacts
{
    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly PermissionService $permissions,
        private readonly IntelligenceScope $scope,
        private readonly InventoryReadService $inventory,
        private readonly ProcurementReadService $procurement,
        private readonly DemandAnalyticsService $demand,
        private readonly DemandForecastService $forecast,
        private readonly PurchaseRecommendationService $recommendations,
        private readonly ReplenishmentSettingsService $settings,
        private readonly IntelligenceSupplierTerms $suppliers,
    ) {}

    public function authorize(User $actor, AiIntent $intent, array $selector): void
    {
        abort_unless($this->permissions->hasAllPermissions($actor, $intent->permissions()), 403, 'The required permission is missing.');
        if ($intent->needsForecasting() && !$this->companies->hasEntitlement($actor->company_id, 'has_forecasting')) {
            abort(response()->json(['message' => 'The plan does not allow this feature.', 'code' => 'feature_unavailable'], 403));
        }

        $this->scope->warehouse($actor, $selector['warehouse_id']);
        if ($intent === AiIntent::PurchaseOrder) {
            $this->procurement->visibleOrders($actor)->where('warehouse_id', $selector['warehouse_id'])
                ->findOrFail($selector['purchase_order_id'], ['id']);
        } else {
            $this->scope->parts()->findOrFail($selector['part_id'], ['id']);
        }
    }

    public function suppliersVisible(int $part, array $ids): bool
    {
        return $ids === [] || $this->suppliers->active($part)->whereIn('supplier_id', $ids)->count() === count($ids);
    }

    public function read(User $actor, AiIntent $intent, array $args): array
    {
        $warehouse = $args['warehouse_id'];
        $part = $args['part_id'] ?? null;
        $data = match ($intent) {
            AiIntent::Stock => ['on_hand' => $this->inventory->summary($actor, $args)['units_on_hand']],
            AiIntent::PurchaseOrder => $this->order($actor, $args['purchase_order_id']),
            AiIntent::Demand => $this->demandFacts($this->demand->demand($actor, $warehouse, $part,
                ['window_days' => $args['window_days'] ?? 30], includeSeries: false)),
            AiIntent::Forecast => $this->forecastFacts($actor, $warehouse, $part, $args),
            AiIntent::Recommendation => $this->recommendationFacts($this->recommendations->recommend($actor, $warehouse, $part, [])),
        };

        return $data;
    }

    public function available(AiIntent $intent, array $data): bool
    {
        return match ($intent) {
            AiIntent::Stock => true,
            AiIntent::PurchaseOrder => isset($data['ordered']),
            AiIntent::Demand => in_array($data['sufficiency'], ['sufficient', 'zero_observed_demand'], true),
            AiIntent::Forecast => $data['forecast_total'] !== null,
            AiIntent::Recommendation => $data['proposals'] !== [],
        };
    }

    private function order(User $actor, int $id): array
    {
        $header = $this->procurement->visibleOrders($actor)->findOrFail($id, ['id', 'status']);
        if ($header->purchaseOrderItems()->forTenant()->offset(100)->limit(1)->exists()) {
            return ['order_status' => $header->status->value, 'reason' => 'order_line_limit'];
        }
        $order = $this->procurement->order($actor, $id);
        $totals = ['ordered' => BigInteger::zero(), 'accepted' => BigInteger::zero(), 'outstanding' => BigInteger::zero()];
        foreach ($order->purchaseOrderItems as $line) {
            $totals['ordered'] = $totals['ordered']->plus($line->ordered_quantity);
            $totals['accepted'] = $totals['accepted']->plus($line->received_quantity);
            $totals['outstanding'] = $totals['outstanding']->plus($order->receivingQuantities[$line->id]['outstanding_quantity']);
        }

        return ['order_status' => $order->status->value, ...array_map(strval(...), $totals)];
    }

    private function demandFacts(array $data): array
    {
        return [...Arr::only($data, ['units', 'eligible_days', 'since', 'until', 'sufficiency', 'classification', 'average_daily_demand']),
            'zero_demand_days' => $data['eligible_days'] - $data['positive_demand_days']];
    }

    private function forecastFacts(User $actor, int $warehouse, int $part, array $args): array
    {
        $window = $args['window_days'] ?? min(90, $this->settings->settings($warehouse, $part)->value('demand_window_days')
            ?? $this->settings->defaults()->demand_window_days);
        $data = $this->forecast->forecast($actor, $warehouse, $part, [
            'window_days' => $window, 'horizon_days' => $args['horizon_days'] ?? 30,
        ]);

        return [...$this->demandFacts($data), ...Arr::only($data, ['method', 'forecast_start', 'horizon_days', 'forecast_total']),
            ...Arr::only($data['evaluation'], ['evaluated_days', 'skipped_days', 'mae', 'mae_reason', 'wape', 'wape_reason'])];
    }

    private function recommendationFacts(array $data): array
    {
        $proposals = [];
        foreach (array_slice($data['proposals'], 0, 3) as $rank => $proposal) {
            $proposals[] = [
                'rank' => $rank + 1, 'supplier_id' => (int) $proposal['supplier_id'],
                ...Arr::only($proposal, ['status', 'lead_time_days', 'minimum_order_quantity', 'unit_cost',
                    'reorder_point', 'target_stock', 'reorder_triggered', 'timing_gap', 'recommended_quantity', 'estimated_cost']),
                'lead_window_supply' => (string) BigInteger::of($proposal['lead_inventory_position'])->minus($data['units_on_hand']),
            ];
        }

        return [...Arr::only($data, ['units_on_hand', 'outstanding_total', 'immediate_stockout_risk', 'currency', 'status', 'until']),
            'proposals' => $proposals];
    }
}
