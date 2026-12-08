<?php

namespace App\Services\Company\Operations;

use App\Enums\{PurchaseOrderStatus, ShipmentStatus};
use App\Models\{Inventory, Part, PurchaseOrder, PurchaseOrderItem, Shelf, Shipment, ShipmentAllocation, ShipmentItem, Supplier, Warehouse, WarehouseFloor};
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

class LocationDependencies
{
    // Check inside the company-locked writer. Future inventory and receiving writers share that lock.
    public function requireDeactivatable(Warehouse|WarehouseFloor|Shelf $location): void
    {
        $shelves = $this->shelves($location);
        if (($location instanceof Warehouse && $location->warehouseFloors()->forTenant()->where('is_active', true)->exists())
            || (!($location instanceof Shelf) && (clone $shelves)->where('is_active', true)->exists())) {
            throw new Conflict('location_has_active_children', 'Deactivate the active storage locations below this location first.');
        }

        if (Inventory::query()->forTenant()->whereIn('shelf_id', (clone $shelves)->select('id'))->where('quantity', '>', 0)->exists()) {
            throw new Conflict('location_has_stock', 'This location contains stock. Resolve the stock before deactivating it.');
        }

        if ($location instanceof Warehouse) {
            $orders = PurchaseOrder::query()->forTenant()->where('warehouse_id', $location->id);
            if ($this->openOrders(clone $orders)->exists()) {
                throw new Conflict('location_has_open_purchase_orders', 'This warehouse is required by an unfinished purchase order.');
            }

            $shipments = Shipment::query()->forTenant()->whereIn('purchase_order_id', $orders->select('id'));
            if ($this->openShipments($shipments)->exists()) {
                $this->denyDraftShipment();
            }
        }

        $allocations = ShipmentAllocation::query()->forTenant()->whereIn('shelf_id', $shelves->select('id'))
            ->whereHas('shipmentItem', fn (Builder $items) => $items->forTenant()->whereHas('shipment',
                fn (Builder $shipments) => $this->openShipments($shipments->forTenant())));
        if ($allocations->exists()) {
            $this->denyDraftShipment();
        }
    }

    public function requirePartDeactivatable(Part $part): void
    {
        if (Inventory::query()->forTenant()->where('part_id', $part->id)->where('quantity', '>', 0)->exists()) {
            throw new Conflict('part_has_stock', 'This part has stock. Resolve the stock before deactivating it.');
        }

        $items = PurchaseOrderItem::query()->forTenant()->where('part_id', $part->id);
        if ((clone $items)->whereHas('purchaseOrder', fn (Builder $orders) => $this->openOrders($orders->forTenant()))->exists()) {
            throw new Conflict('part_has_open_purchase_orders', 'This part is required by an unfinished purchase order.');
        }

        if (ShipmentItem::query()->forTenant()->whereIn('purchase_order_item_id', $items->select('id'))
            ->whereHas('shipment', fn (Builder $shipments) => $this->openShipments($shipments->forTenant()))->exists()) {
            throw new Conflict('part_has_draft_shipments', 'This part is required by an unfinished shipment.');
        }
    }

    public function requireSupplierDeactivatable(Supplier $supplier): void
    {
        $orders = PurchaseOrder::query()->forTenant()->where('supplier_id', $supplier->id);
        if ($this->openOrders(clone $orders)->exists()) {
            throw new Conflict('supplier_has_open_purchase_orders', 'This supplier is required by an unfinished purchase order.');
        }

        $shipments = Shipment::query()->forTenant()->whereIn('purchase_order_id', $orders->select('id'));
        if ($this->openShipments($shipments)->exists()) {
            throw new Conflict('supplier_has_draft_shipments', 'This supplier is required by an unfinished shipment.');
        }
    }

    private function shelves(Warehouse|WarehouseFloor|Shelf $location): Builder
    {
        $query = Shelf::query()->forTenant();

        return match (true) {
            $location instanceof Warehouse => $query->whereIn('warehouse_floor_id', $location->warehouseFloors()->forTenant()->select('id')),
            $location instanceof WarehouseFloor => $query->where('warehouse_floor_id', $location->id),
            default => $query->whereKey($location->id),
        };
    }

    private function unfinished(Builder $query, PurchaseOrderStatus|ShipmentStatus ...$terminal): Builder
    {
        // A malformed legacy value is unfinished until reviewed, including case variants under MariaDB collations.
        $status = $query->qualifyColumn('status');
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $status = new Expression('BINARY '.$status);
        }

        return $query->whereNotIn($status, array_map(fn ($state) => $state->value, $terminal));
    }

    private function openOrders(Builder $query): Builder
    {
        return $this->unfinished($query, PurchaseOrderStatus::Received, PurchaseOrderStatus::Rejected, PurchaseOrderStatus::Cancelled);
    }

    private function openShipments(Builder $query): Builder
    {
        return $this->unfinished($query, ShipmentStatus::Confirmed, ShipmentStatus::Cancelled);
    }

    private function denyDraftShipment(): never
    {
        throw new Conflict('location_has_draft_shipments', 'This location is required by an unfinished shipment.');
    }
}
