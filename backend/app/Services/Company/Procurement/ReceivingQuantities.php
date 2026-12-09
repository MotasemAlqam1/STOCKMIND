<?php

namespace App\Services\Company\Procurement;

use App\Enums\{PurchaseOrderStatus, ShipmentStatus};
use App\Models\{PurchaseOrder, PurchaseOrderItem};
use App\Services\Company\Inventory\InventoryCommand;
use App\Support\Platform\Conflict;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\{Builder, Expression};
use Illuminate\Support\Facades\DB;

final class ReceivingQuantities
{
    public static function exactStatus(string $column): Expression
    {
        return new Expression(in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'BINARY '.$column : $column);
    }

    /** @return list<string> */
    public static function openOrderStates(): array
    {
        return [
            PurchaseOrderStatus::Draft->value, PurchaseOrderStatus::PendingApproval->value,
            PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::Ordered->value,
            PurchaseOrderStatus::PartiallyReceived->value,
        ];
    }

    public static function reservedAvailable(int $outstanding, BigInteger $reserved): int
    {
        return $reserved->isGreaterThanOrEqualTo($outstanding) ? 0 : $outstanding - $reserved->toInt();
    }

    public function summaries(PurchaseOrder $order, Collection $items, bool $includeReservations, ?int $exceptShipment = null): array
    {
        $scope = DB::table('shipment_items AS inspection')
            ->join('shipments AS shipment', function ($join): void {
                $join->on('shipment.company_id', '=', 'inspection.company_id')->on('shipment.id', '=', 'inspection.shipment_id');
            })
            ->where('inspection.company_id', $order->company_id)
            ->where('shipment.purchase_order_id', $order->id)
            ->whereIn('inspection.purchase_order_item_id', $items->modelKeys());
        $status = self::exactStatus('shipment.status');
        $confirmed = (clone $scope)->where($status, ShipmentStatus::Confirmed->value)
            ->selectRaw('inspection.purchase_order_item_id, SUM(inspection.received_quantity) AS gross, SUM(inspection.rejected_quantity) AS rejected')
            ->groupBy('inspection.purchase_order_item_id')->get()->keyBy('purchase_order_item_id');
        $reserved = $includeReservations
            ? $scope->where($status, ShipmentStatus::Draft->value)
                ->when($exceptShipment !== null, fn (Builder $query) => $query->where('shipment.id', '<>', $exceptShipment))
                ->selectRaw('inspection.purchase_order_item_id, SUM(inspection.received_quantity) AS gross')
                ->groupBy('inspection.purchase_order_item_id')->get()->keyBy('purchase_order_item_id')
            : collect();
        $open = in_array($order->getRawOriginal('status'), self::openOrderStates(), true);

        return $items->mapWithKeys(function (PurchaseOrderItem $item) use ($confirmed, $reserved, $open, $includeReservations): array {
            $unfulfilled = max(0, $item->ordered_quantity - $item->received_quantity);
            $outstanding = $open ? $unfulfilled : 0;
            $line = [
                'gross_received_quantity' => (string) ($confirmed->get($item->id)?->gross ?? 0),
                'rejected_quantity' => (string) ($confirmed->get($item->id)?->rejected ?? 0),
                'outstanding_quantity' => $outstanding,
                'unfulfilled_quantity' => $unfulfilled,
            ];
            if ($includeReservations) {
                $reservedGross = BigInteger::of((string) ($reserved->get($item->id)?->gross ?? 0));
                $line['reserved_quantity'] = (string) $reservedGross;
                $line['available_to_receive_quantity'] = self::reservedAvailable($outstanding, $reservedGross);
            }

            return [$item->id => $line];
        })->all();
    }

    /** Must run under the company and order locks. */
    public function lockShipments(PurchaseOrder $order): Collection
    {
        return $order->shipments()->forTenant()->orderBy('id')->lockForUpdate()->get();
    }

    public static function receivableStates(): array
    {
        return [PurchaseOrderStatus::Ordered->value, PurchaseOrderStatus::PartiallyReceived->value];
    }

    public function withAvailableQuantity(\Illuminate\Database\Eloquent\Builder $lines): void
    {
        $reserved = DB::table('shipment_items AS inspection')
            ->join('shipments AS shipment', function ($join): void {
                $join->on('shipment.company_id', '=', 'inspection.company_id')->on('shipment.id', '=', 'inspection.shipment_id');
            })
            ->whereColumn('inspection.company_id', 'purchase_order_items.company_id')
            ->whereColumn('inspection.purchase_order_item_id', 'purchase_order_items.id')
            ->whereColumn('shipment.purchase_order_id', 'purchase_order_items.purchase_order_id')
            ->where(self::exactStatus('shipment.status'), ShipmentStatus::Draft->value)
            ->selectRaw('COALESCE(SUM(inspection.received_quantity), 0)');
        $lines->forTenant()->whereRaw('purchase_order_items.ordered_quantity - purchase_order_items.received_quantity > ('.$reserved->toSql().')',
            $reserved->getBindings());
    }

    public function assertCounters(PurchaseOrder $order, Collection $items): void
    {
        $crossOrder = DB::table('shipment_items AS inspection')
            ->join('shipments AS shipment', function ($join): void {
                $join->on('shipment.company_id', '=', 'inspection.company_id')->on('shipment.id', '=', 'inspection.shipment_id');
            })
            ->join('purchase_order_items AS line', function ($join): void {
                $join->on('line.company_id', '=', 'inspection.company_id')->on('line.id', '=', 'inspection.purchase_order_item_id');
            })
            ->where('inspection.company_id', $order->company_id)
            ->where(fn (Builder $query) => $query->where('shipment.purchase_order_id', $order->id)->orWhere('line.purchase_order_id', $order->id))
            ->whereColumn('shipment.purchase_order_id', '<>', 'line.purchase_order_id')->exists();
        if ($crossOrder) {
            throw new Conflict('procurement_integrity_conflict', 'A stored shipment item belongs to a different order.');
        }

        $totals = $this->summaries($order, $items, false);
        foreach ($items as $item) {
            $line = $totals[$item->id];
            $accepted = BigInteger::of($line['gross_received_quantity'])->minus($line['rejected_quantity']);
            if ($item->ordered_quantity < 1 || $item->ordered_quantity > InventoryCommand::MAX_QUANTITY
                || $item->received_quantity < 0 || $item->received_quantity > $item->ordered_quantity
                || !$accepted->isEqualTo($item->received_quantity)) {
                throw new Conflict('procurement_integrity_conflict', 'A stored purchase order quantity is inconsistent.');
            }
        }
    }
}
