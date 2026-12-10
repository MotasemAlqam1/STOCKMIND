<?php

namespace App\Services\Company\Intelligence;

use App\Enums\PurchaseOrderStatus;
use App\Models\{Inventory, User, Warehouse};
use App\Services\PermissionService;
use App\Support\Platform\Conflict;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SupplySnapshot
{
    public function __construct(
        private readonly IntelligenceScope $scope,
        private readonly AnalyticsSnapshot $snapshot,
        private readonly PermissionService $permissions,
    ) {}

    public function onHand(User $actor, Warehouse $warehouse, array $parts): array
    {
        return Inventory::query()->forTenant()->whereIn('part_id', $parts)
            ->whereIn('shelf_id', $this->scope->shelves($actor, $warehouse, true))
            ->groupBy('part_id')->selectRaw('part_id, SUM(quantity) AS units, MIN(quantity) AS smallest')
            ->toBase()->get()->mapWithKeys(function ($row): array {
                if ($row->smallest < 0) {
                    $this->invalidSupply();
                }

                return [$row->part_id => (string) $row->units];
            })->all();
    }

    public function procurement(User $actor, int $warehouse, int $part, CarbonImmutable $today): array
    {
        abort_unless($this->permissions->allowsOperation($actor, 'company.purchase_orders.view'), 403);

        return $this->snapshot->run(function () use ($actor, $warehouse, $part, $today): array {
            $location = $this->scope->warehouse($actor, $warehouse);
            $this->scope->parts()->findOrFail($part);
            $today = $today->utc()->startOfDay();
            $last = $today->addDays(455);
            $bucket = "CASE WHEN o.expected_delivery_date IS NULL THEN 'unknown'"
                ." WHEN o.expected_delivery_date < ? THEN 'overdue' WHEN o.expected_delivery_date > ? THEN 'later'"
                .' ELSE o.expected_delivery_date END';
            $date = 'o.expected_delivery_date';
            $sqlite = DB::connection()->getDriverName() === 'sqlite';
            $invalidDate = $sqlite
                ? "DATE($date, '+0 days') IS NULL OR DATE($date, '+0 days') <> $date"
                : "LAST_DAY($date) IS NULL OR DAYOFMONTH($date) NOT BETWEEN 1 AND DAYOFMONTH(LAST_DAY($date)) OR YEAR($date) = 0";
            $rows = DB::table('purchase_orders as o')
                ->join('purchase_order_items as i', fn ($join) => $join->on('i.purchase_order_id', 'o.id')->on('i.company_id', 'o.company_id'))
                ->where('o.company_id', $actor->company_id)->where('o.warehouse_id', $location->id)->where('i.part_id', $part)
                ->whereIn('o.status', [PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value])
                ->when(!$sqlite, fn ($query) => $query->whereRaw('BINARY o.status IN (?, ?)', [
                    PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value,
                ]))
                ->selectRaw($bucket.' AS bucket', [$today->toDateString(), $last->toDateString()])
                ->selectRaw('SUM(CASE WHEN i.ordered_quantity >= i.received_quantity THEN i.ordered_quantity - i.received_quantity ELSE 0 END) AS units')
                ->selectRaw('MAX(CASE WHEN i.ordered_quantity <= 0 OR i.received_quantity < 0 OR i.received_quantity > i.ordered_quantity'
                    ." OR ($date IS NOT NULL AND ($invalidDate))"
                    .' THEN 1 ELSE 0 END) AS invalid')
                ->groupBy('bucket')->get();

            $total = BigInteger::zero();
            $buckets = [];
            foreach ($rows as $row) {
                if ($row->invalid) {
                    $this->invalidSupply();
                }
                $total = $total->plus($row->units);
                $buckets[$row->bucket] = (string) $row->units;
            }
            $dated = array_diff_key($buckets, array_flip(['unknown', 'overdue', 'later']));
            ksort($dated);

            return [
                'units_on_hand' => $this->onHand($actor, $location, [$part])[$part] ?? '0',
                'outstanding_total' => (string) $total,
                'outstanding_overdue' => $buckets['overdue'] ?? '0',
                'outstanding_unknown' => $buckets['unknown'] ?? '0',
                'outstanding_later' => $buckets['later'] ?? '0',
                'outstanding_dated' => (string) $total->minus($buckets['unknown'] ?? '0')->minus($buckets['overdue'] ?? '0'),
                'dated_quantities' => $dated,
            ];
        });
    }

    private function invalidSupply(): never
    {
        throw new Conflict('intelligence_integrity_conflict', 'Stored inventory or purchasing quantities require review.');
    }
}
