<?php

namespace App\Http\Resources\Company;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceivingOrderOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'order_number' => $this->order_number,
            'warehouse' => ['id' => (string) $this->warehouse_id, ...$this->warehouse->only(['name', 'code'])],
            'items' => $this->whenLoaded('purchaseOrderItems', fn () => $this->purchaseOrderItems->map(fn ($line) => [
                'id' => (string) $line->id, 'part_id' => (string) $line->part_id,
                'part' => InventoryResource::part($line->part),
                'ordered_quantity' => $line->ordered_quantity, 'accepted_quantity' => $line->received_quantity,
                'outstanding_quantity' => $line->ordered_quantity - $line->received_quantity,
            ])->all()),
        ];
    }
}
