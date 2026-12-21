<?php

namespace App\Http\Resources\Company;

use App\Services\Company\Procurement\ProcurementRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentWorksheetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        ['shipment' => $shipment, 'lines' => $lines, 'quantities' => $quantities] = $this->resource;

        return [
            'id' => (string) $shipment->id,
            'shipment_number' => $shipment->shipment_number,
            'status' => $shipment->getRawOriginal('status'),
            'revision' => ProcurementRevision::shipment($shipment),
            'lines' => $lines->map(fn ($line) => [
                'id' => (string) $line->id,
                'part_id' => (string) $line->part_id,
                'part' => $line->part->only(['name', 'name_ar']),
                'outstanding_quantity' => $quantities[$line->id]['outstanding_quantity'],
                'available_to_receive_quantity' => $quantities[$line->id]['available_to_receive_quantity'],
            ])->all(),
            'items' => $shipment->shipmentItems->map(fn ($item) => [
                'id' => (string) $item->id,
                'purchase_order_item_id' => (string) $item->purchase_order_item_id,
                'part_id' => (string) $item->purchaseOrderItem->part_id,
                'received_quantity' => $item->received_quantity,
                'rejected_quantity' => $item->rejected_quantity,
                'rejection_reason' => $item->rejection_reason,
                'accepted_quantity' => $item->received_quantity - $item->rejected_quantity,
                'allocated_quantity' => $item->shipmentAllocations->sum('quantity'),
                'allocations' => $item->shipmentAllocations->map(fn ($allocation) => [
                    'id' => (string) $allocation->id,
                    'quantity' => $allocation->quantity,
                    'shelf' => InventoryResource::location($allocation->shelf),
                ])->all(),
            ])->all(),
        ];
    }
}
