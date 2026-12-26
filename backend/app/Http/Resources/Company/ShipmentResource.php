<?php

namespace App\Http\Resources\Company;

use App\Enums\ShipmentStatus;
use App\Services\Company\Procurement\ProcurementRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $shipment = $this->resource;
        $order = $shipment->purchaseOrder;
        $summary = [
            'id' => (string) $shipment->id,
            'shipment_number' => $shipment->shipment_number,
            'purchase_order_id' => (string) $order->id,
            'order_number' => $order->order_number,
            'warehouse_id' => (string) $order->warehouse_id,
            'warehouse' => ['id' => (string) $order->warehouse_id, ...$order->warehouse->only(['name', 'code', 'is_active'])],
            'status' => $shipment->getRawOriginal('status'),
            'arrived_at' => $shipment->arrived_at?->toISOString(),
        ];
        if (! $shipment->relationLoaded('shipmentItems')) {
            return $summary;
        }

        return [
            ...$summary,
            'notes' => $shipment->notes,
            'received_by' => (string) $shipment->received_by,
            'confirmed_by' => $shipment->confirmed_by === null ? null : (string) $shipment->confirmed_by,
            'confirmed_at' => $shipment->confirmed_at?->toISOString(),
            'revision' => ProcurementRevision::shipment($shipment),
            'items' => $shipment->shipmentItems->map(fn ($item) => [
                'id' => (string) $item->id, 'purchase_order_item_id' => (string) $item->purchase_order_item_id,
                'part_id' => (string) $item->purchaseOrderItem->part_id,
                'part' => $item->purchaseOrderItem->part?->only(['name', 'name_ar', 'sku']),
                'received_quantity' => $item->received_quantity, 'rejected_quantity' => $item->rejected_quantity,
                'accepted_quantity' => $item->received_quantity - $item->rejected_quantity,
                'rejection_reason' => $item->rejection_reason,
                'allocated_quantity' => $item->shipmentAllocations->sum('quantity'),
                'allocations' => $item->shipmentAllocations->map(fn ($allocation) => [
                    'id' => (string) $allocation->id, 'shelf_id' => (string) $allocation->shelf_id,
                    'quantity' => $allocation->quantity, 'shelf' => InventoryResource::location($allocation->shelf),
                ])->all(),
            ])->all(),
            'confirmation' => $shipment->getRawOriginal('status') === ShipmentStatus::Confirmed->value
                ? new ShipmentConfirmationResource($shipment) : null,
        ];
    }
}
