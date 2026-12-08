<?php

namespace App\Http\Resources\Company;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'part_id' => (string) $this->part_id,
            'movement_type' => $this->movement_type->value,
            'quantity' => $this->quantity,
            'from_shelf_id' => $this->from_shelf_id === null ? null : (string) $this->from_shelf_id,
            'to_shelf_id' => $this->to_shelf_id === null ? null : (string) $this->to_shelf_id,
            ...$this->only(['source_quantity_before', 'source_quantity_after', 'destination_quantity_before', 'destination_quantity_after']),
            'issue_reason' => $this->issue_reason?->value,
            'notes' => $this->notes,
            'performed_by' => (string) $this->performed_by,
            'occurred_at' => $this->occurred_at->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'part' => $this->whenLoaded('part', InventoryResource::part(...)),
            'from_shelf' => $this->whenLoaded('fromShelf', InventoryResource::location(...)),
            'to_shelf' => $this->whenLoaded('toShelf', InventoryResource::location(...)),
        ];
    }
}
