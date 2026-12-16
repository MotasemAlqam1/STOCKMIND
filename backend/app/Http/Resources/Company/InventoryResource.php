<?php

namespace App\Http\Resources\Company;

use App\Models\{Part, Shelf};
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'part_id' => (string) $this->part_id,
            'shelf_id' => (string) $this->shelf_id,
            'quantity' => $this->quantity,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'part' => self::part($this->part),
            'shelf' => self::location($this->shelf),
        ];
    }

    public static function part(Part $part): array
    {
        return ['id' => (string) $part->id, ...$part->only(['name', 'name_ar', 'sku', 'is_active'])];
    }

    public static function location(Shelf $shelf): array
    {
        $floor = $shelf->warehouseFloor;
        $warehouse = $floor->warehouse;

        return [
            'id' => (string) $shelf->id,
            ...$shelf->only(['code', 'is_active']),
            'floor' => ['id' => (string) $floor->id, ...$floor->only(['name', 'floor_number', 'is_active'])],
            'warehouse' => ['id' => (string) $warehouse->id, ...$warehouse->only(['name', 'code', 'is_active'])],
        ];
    }
}
