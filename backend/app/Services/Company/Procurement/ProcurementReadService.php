<?php

namespace App\Services\Company\Procurement;

use App\Enums\UserRole;
use App\Models\{PurchaseOrder, Supplier, User, Warehouse};
use App\Services\Company\Operations\PartService;
use App\Services\WarehouseAccessService;
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ProcurementReadService
{
    public function __construct(
        private readonly WarehouseAccessService $warehouses,
        private readonly PartService $parts,
        private readonly ReceivingQuantities $receiving,
    ) {}

    public function visibleOrders(User $actor): Builder
    {
        return PurchaseOrder::query()->forTenant()
            ->whereIn('warehouse_id', $this->warehouses->metadataWarehousesQuery($actor)->select('warehouses.id'));
    }

    public function orders(User $actor, array $filters): LengthAwarePaginator
    {
        if (isset($filters['warehouse_id'])) {
            $warehouse = Warehouse::query()->forTenant()->findOrFail($filters['warehouse_id']);
            $this->warehouses->authorizeMetadata($actor, $warehouse);
        }
        if (isset($filters['supplier_id'])) {
            Supplier::query()->forTenant()->findOrFail($filters['supplier_id']);
        }

        $query = $this->visibleOrders($actor)->with($this->relations());
        PlatformList::filters($query, $filters, ['warehouse_id', 'supplier_id']);
        if (isset($filters['status'])) {
            $query->where(ReceivingQuantities::exactStatus('purchase_orders.status'), $filters['status']);
        }
        if (isset($filters['order_number'])) {
            $query->whereRaw('UPPER(TRIM(order_number)) = ?', [$filters['order_number']]);
        }
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['UPPER(TRIM(order_number))']);
        }

        return PlatformList::paginate($query, $filters + ['sort' => 'id', 'per_page' => 20]);
    }

    public function order(User $actor, int $id): PurchaseOrder
    {
        return $this->detail($actor, $this->visibleOrders($actor)->findOrFail($id));
    }

    public function detail(User $actor, PurchaseOrder $order): PurchaseOrder
    {
        $order->load([
            ...$this->relations(),
            'purchaseOrderItems.part' => fn ($relation) => $this->parts->visibleTo($actor, $relation->getQuery()),
        ]);
        $items = $order->purchaseOrderItems;
        $order->setRelation('receivingQuantities', $this->receiving->summaries($order, $items, $actor->role === UserRole::CompanyAdmin));

        return $order;
    }

    private function relations(): array
    {
        return [
            'warehouse' => fn ($query) => $query->forTenant()->select('id', 'name', 'code', 'is_active'),
            'supplier' => fn ($query) => $query->forTenant()->select('id', 'name', 'code', 'is_active'),
            'purchaseOrderItems' => fn ($query) => $query->forTenant()->orderBy('id'),
        ];
    }
}
