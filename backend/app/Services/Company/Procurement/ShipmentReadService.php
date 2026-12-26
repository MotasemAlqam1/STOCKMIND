<?php

namespace App\Services\Company\Procurement;

use App\Enums\ShipmentStatus;
use App\Enums\UserRole;
use App\Models\Shelf;
use App\Models\Shipment;
use App\Models\User;
use App\Services\WarehouseAccessService;
use App\Support\Platform\Conflict;
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ShipmentReadService
{
    public function __construct(
        private readonly ProcurementReadService $orders,
        private readonly WarehouseAccessService $warehouses,
        private readonly ReceivingQuantities $quantities,
    ) {}

    public function visibleShipments(User $actor, bool $activeLocationsOnly = false): Builder
    {
        $orders = $this->orders->visibleOrders($actor);
        $warehouses = $this->warehouses->metadataWarehousesQuery($actor)->where('is_active', true)->select('warehouses.id');
        if ($activeLocationsOnly) {
            $orders->whereIn('warehouse_id', clone $warehouses);
        }

        $query = Shipment::query()->forTenant()
            ->whereIn('purchase_order_id', $orders->select('purchase_orders.id'));
        if ($activeLocationsOnly || $actor->role !== UserRole::CompanyAdmin) {
            $shelves = Shelf::query()->forTenant()->where('is_active', true)
                ->whereHas('warehouseFloor', fn (Builder $floors) => $floors->forTenant()->where('is_active', true)->whereIn('warehouse_id', $warehouses));
            $query->whereDoesntHave('shipmentItems.shipmentAllocations',
                fn (Builder $allocations) => $allocations->forTenant()->whereNotIn('shelf_id', $shelves->select('shelves.id')));
            $query->whereDoesntHave('shipmentItems', fn (Builder $items) => $items->forTenant()->whereDoesntHave('purchaseOrderItem',
                fn (Builder $line) => $line->forTenant()->whereColumn('purchase_order_items.purchase_order_id', 'shipments.purchase_order_id')));
        }

        return $query;
    }

    public function shipments(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->visibleShipments($actor)->with('purchaseOrder.warehouse');
        if (isset($filters['purchase_order_id'])) {
            $query->where('purchase_order_id', $this->orders->visibleOrders($actor)->findOrFail($filters['purchase_order_id'])->id);
        }
        if (isset($filters['status'])) {
            $query->where(ReceivingQuantities::exactStatus('shipments.status'), $filters['status']);
        }
        if (isset($filters['shipment_number'])) {
            $query->whereRaw('UPPER(TRIM(shipment_number)) = ?', [$filters['shipment_number']]);
        }
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['UPPER(TRIM(shipment_number))']);
        }

        return PlatformList::paginate($query, $filters + ['sort' => 'id', 'per_page' => 20]);
    }

    public function receivableOrders(User $actor, array $filters): LengthAwarePaginator
    {
        $lines = function ($relation): void {
            $this->quantities->withAvailableQuantity($relation instanceof Builder ? $relation : $relation->getQuery());
            $relation->whereHas('part', fn (Builder $parts) => $parts->forTenant()->where('is_active', true)
                ->whereHas('category', fn (Builder $categories) => $categories->forTenant()->where('is_active', true)));
        };
        $query = $this->orders->visibleOrders($actor)
            ->whereHas('warehouse', fn (Builder $warehouses) => $warehouses->forTenant()->where('is_active', true))
            ->whereHas('supplier', fn (Builder $suppliers) => $suppliers->forTenant()->where('is_active', true))
            ->whereIn(ReceivingQuantities::exactStatus('purchase_orders.status'), ReceivingQuantities::receivableStates())
            ->whereHas('purchaseOrderItems', $lines)->with('warehouse');
        if (isset($filters['purchase_order_id'])) {
            $query->whereKey($filters['purchase_order_id'])
                ->with(['purchaseOrderItems' => $lines, 'purchaseOrderItems.part']);
        }

        return PlatformList::paginate($query, $filters + ['sort' => 'id', 'per_page' => 20]);
    }

    public function shipment(User $actor, int $id): Shipment
    {
        return $this->detail($this->visibleShipments($actor)->findOrFail($id));
    }

    public function worksheet(User $actor, int $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $shipment = $this->visibleShipments($actor, activeLocationsOnly: true)->findOrFail($id);
            if ($shipment->getRawOriginal('status') !== ShipmentStatus::Draft->value) {
                throw new Conflict('shipment_status_conflict', 'The shipment is no longer a draft.');
            }

            $this->detail($shipment);
            $order = $shipment->purchaseOrder;
            if (! in_array($order->getRawOriginal('status'), ReceivingQuantities::receivableStates(), true)) {
                throw new Conflict('purchase_order_status_conflict', 'The purchase order is unavailable for receiving.');
            }
            if (! $order->supplier()->forTenant()->findOrFail($order->supplier_id, ['id', 'is_active'])->is_active) {
                throw new Conflict('supplier_inactive', 'An active supplier is required.');
            }

            $lines = $order->purchaseOrderItems()->forTenant()->orderBy('id')
                ->with(['part' => fn ($part) => $part->forTenant()->where('is_active', true)
                    ->whereHas('category', fn ($category) => $category->forTenant()->where('is_active', true))
                    ->select(['id', 'name', 'name_ar'])])
                ->get(['id', 'part_id', 'ordered_quantity', 'received_quantity']);
            abort_if($lines->isEmpty() || $lines->contains(fn ($line) => $line->part === null), 404);
            $this->quantities->assertCounters($order, $lines);

            return [
                'shipment' => $shipment,
                'lines' => $lines,
                'quantities' => $this->quantities->summaries($order, $lines, true, $shipment->id),
            ];
        });
    }

    public function detail(Shipment $shipment): Shipment
    {
        $shipment->load([
            'purchaseOrder.warehouse',
            'shipmentItems' => fn ($items) => $items->forTenant()->orderBy('id'),
            'shipmentItems.purchaseOrderItem.part' => fn ($parts) => $parts->forTenant()->select(['id', 'name', 'name_ar', 'sku']),
            'shipmentItems.shipmentAllocations' => fn ($allocations) => $allocations->forTenant()->orderBy('id'),
            'shipmentItems.shipmentAllocations.shelf.warehouseFloor.warehouse',
            ...($shipment->getRawOriginal('status') === ShipmentStatus::Confirmed->value
                ? ['shipmentItems.shipmentAllocations.stockMovement'] : []),
        ]);
        if ($shipment->shipmentItems->contains(fn ($item) => $item->purchaseOrderItem?->purchase_order_id !== $shipment->purchase_order_id)) {
            throw new Conflict('procurement_integrity_conflict', 'A stored shipment item belongs to a different order.');
        }

        return $shipment;
    }
}
