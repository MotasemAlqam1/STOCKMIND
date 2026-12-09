<?php

namespace App\Http\Resources\Company;

use App\Services\Company\Procurement\ProcurementRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentConfirmationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $shipment = $this->resource;
        $movements = $shipment->shipmentItems->flatMap(fn ($item) => $item->shipmentAllocations)
            ->sortBy('id')->pluck('stockMovement')->filter()->values();

        return [
            'shipment_id' => (string) $shipment->id,
            'status' => $shipment->getRawOriginal('status'),
            'confirmed_by' => $shipment->confirmed_by === null ? null : (string) $shipment->confirmed_by,
            'confirmed_at' => $shipment->confirmed_at?->toISOString(),
            'revision' => ProcurementRevision::shipment($shipment),
            'movements' => $movements->map(fn ($movement) => [
                'id' => (string) $movement->id, 'shipment_allocation_id' => (string) $movement->shipment_allocation_id,
                'part_id' => (string) $movement->part_id, 'to_shelf_id' => (string) $movement->to_shelf_id,
                'quantity' => $movement->quantity, 'destination_quantity_before' => $movement->destination_quantity_before,
                'destination_quantity_after' => $movement->destination_quantity_after,
            ])->all(),
        ];
    }
}
