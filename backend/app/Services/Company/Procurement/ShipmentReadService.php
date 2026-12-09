<?php

namespace App\Services\Company\Procurement;

use App\Enums\{ShipmentStatus, UserRole};
use App\Models\{PurchaseOrder, Shelf, Shipment, User};
use App\Services\WarehouseAccessService;
use App\Support\Platform\Conflict;
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ShipmentReadService
{
    public function __construct(
        private readonly ProcurementReadService $orders,
        private readonly WarehouseAccessService $warehouses,
        private readonly ReceivingQuantities $quantities,
    ) {}

    public function visibleShipments(User $actor): Builder
    {
        $query = Shipment::query()->forTenant()
            ->whereIn('purchase_order_id', $this->orders->visibleOrders($actor)->select('purchase_orders.id'));
        if ($actor->role !== UserRole::CompanyAdmin) {
            $warehouses = $this->warehouses->metadataWarehousesQuery($actor)->select('warehouses.id');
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

    public function detail(Shipment $shipment): Shipment
    {
        $shipment->load([
            'purchaseOrder.warehouse',
            'shipmentItems' => fn ($items) => $items->forTenant()->orderBy('id'),
            'shipmentItems.purchaseOrderItem',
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
