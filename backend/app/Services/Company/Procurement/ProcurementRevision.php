<?php

namespace App\Services\Company\Procurement;

use App\Models\{PurchaseOrder, PurchaseOrderItem, Shipment, ShipmentAllocation, ShipmentItem};
use Illuminate\Support\Collection;

final class ProcurementRevision
{
    public static function shipment(Shipment $shipment): string
    {
        $items = $shipment->shipmentItems->sortBy('id')->values()->map(fn (ShipmentItem $item) => [
            (string) $item->id, (string) $item->purchase_order_item_id,
            $item->received_quantity, $item->rejected_quantity, $item->rejection_reason,
            $item->shipmentAllocations->sortBy('id')->values()->map(fn (ShipmentAllocation $allocation) => [
                (string) $allocation->id, (string) $allocation->shelf_id, $allocation->quantity,
            ])->all(),
        ])->all();

        return hash('sha256', json_encode([
            'shipment-v1', (string) $shipment->company_id, (string) $shipment->purchase_order_id, (string) $shipment->id,
            $shipment->shipment_number, $shipment->arrived_at?->toISOString(), (string) $shipment->received_by,
            $shipment->notes, $items,
        ], JSON_THROW_ON_ERROR));
    }
    public static function order(PurchaseOrder $order, Collection $items): string
    {
        $lines = $items->sortBy('id')->values()->map(fn (PurchaseOrderItem $item) => [
            (string) $item->id, (string) $item->part_id, $item->ordered_quantity, $item->received_quantity,
            PurchaseOrderAmounts::unitCost($item->getRawOriginal('unit_cost')),
        ])->all();

        return hash('sha256', json_encode([
            'purchase-order-v1', (string) $order->company_id, (string) $order->id,
            (string) $order->supplier_id, (string) $order->warehouse_id, $order->order_number,
            $order->getRawOriginal('status'), $order->currency, (string) $order->created_by,
            $order->approved_by === null ? null : (string) $order->approved_by,
            $order->approved_at?->toISOString(), $order->ordered_at?->toISOString(),
            $order->expected_delivery_date?->toDateString(), $order->notes, $order->rejection_reason,
            $order->cancellation_reason, $lines,
        ], JSON_THROW_ON_ERROR));
    }
}
