<?php

namespace App\Http\Resources\Company;

use App\Models\PurchaseOrderItem;
use App\Services\Company\Procurement\{ProcurementRevision, PurchaseOrderAmounts};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->resource;
        $items = $order->purchaseOrderItems;
        $summary = [
            'id' => (string) $order->id,
            'order_number' => $order->order_number,
            'supplier_id' => (string) $order->supplier_id,
            'warehouse_id' => (string) $order->warehouse_id,
            'supplier' => $this->label($order->supplier),
            'warehouse' => $this->label($order->warehouse),
            'status' => $order->getRawOriginal('status'),
            'currency' => $order->currency,
            'total' => PurchaseOrderAmounts::total($items),
            'expected_delivery_date' => $order->expected_delivery_date?->toDateString(),
            'created_at' => $order->created_at?->toISOString(),
            'updated_at' => $order->updated_at?->toISOString(),
        ];
        if (!$order->relationLoaded('receivingQuantities')) {
            return $summary;
        }

        $quantities = $order->getRelation('receivingQuantities');

        return [
            ...$summary,
            'notes' => $order->notes,
            'created_by' => (string) $order->created_by,
            'approved_by' => $order->approved_by === null ? null : (string) $order->approved_by,
            'approved_at' => $order->approved_at?->toISOString(),
            'ordered_at' => $order->ordered_at?->toISOString(),
            'rejection_reason' => $order->rejection_reason,
            'cancellation_reason' => $order->cancellation_reason,
            'revision' => ProcurementRevision::order($order, $items),
            'items' => $items->map(fn (PurchaseOrderItem $item) => [
                'id' => (string) $item->id,
                'part_id' => (string) $item->part_id,
                'part' => $item->part ? InventoryResource::part($item->part) : null,
                'unit_cost' => PurchaseOrderAmounts::unitCost($item->getRawOriginal('unit_cost')),
                'line_total' => (string) PurchaseOrderAmounts::line($item),
                'ordered_quantity' => $item->ordered_quantity,
                'accepted_quantity' => $item->received_quantity,
                ...$quantities[$item->id],
            ])->all(),
        ];
    }

    private function label(?Model $record): ?array
    {
        return $record ? ['id' => (string) $record->id, ...$record->only(['name', 'code', 'is_active'])] : null;
    }
}
