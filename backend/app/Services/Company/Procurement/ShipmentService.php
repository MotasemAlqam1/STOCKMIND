<?php

namespace App\Services\Company\Procurement;

use App\Enums\{PurchaseOrderStatus, ShipmentStatus, UserRole};
use App\Models\{Category, Company, Part, PurchaseOrder, Shelf, Shipment, ShipmentAllocation, ShipmentItem, StockMovement, Supplier, User, Warehouse, WarehouseFloor};
use App\Services\Company\OperationalWrite;
use App\Services\WarehouseAccessService;
use App\Support\Platform\Conflict;
use App\Support\UniqueKey;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ShipmentService
{
    public const VIEW = 'company.shipments.view';
    public const RECEIVE = 'company.shipments.receive';
    public const CONFIRM = 'company.shipments.confirm';

    public function __construct(
        private readonly OperationalWrite $writer,
        private readonly ShipmentReadService $reads,
        private readonly ReceivingQuantities $quantities,
        private readonly WarehouseAccessService $warehouses,
    ) {}

    public function create(Request $request, array $input): Shipment
    {
        try {
            return $this->writer->runForOperations($request, $this->roles(self::RECEIVE), [self::VIEW, self::RECEIVE],
                function (Company $company, User $actor) use ($input): Shipment {
                    $order = PurchaseOrder::query()->forTenant()->lockForUpdate()->findOrFail($input['purchase_order_id']);
                    $lines = $this->lockLines($order);
                    $shipments = $this->quantities->lockShipments($order);
                    $this->authorizeLocations($actor, $order);
                    $available = $this->available($order, $lines, $shipments);
                    $this->requireActiveSupply($actor, $order, $lines->pluck('part_id')->all());
                    if (!array_filter(array_column($available, 'available_to_receive_quantity'))) {
                        $this->receivingLimit();
                    }
                    if (Shipment::query()->forTenant()->whereRaw('UPPER(TRIM(shipment_number)) = ?', [$input['shipment_number']])
                        ->lockForUpdate()->first(['id'])) {
                        $this->duplicateNumber();
                    }
                    $shipment = (new Shipment)->forceFill([
                        ...Arr::only($input, ['shipment_number', 'notes']), 'company_id' => $company->id,
                        'purchase_order_id' => $order->id, 'received_by' => $actor->id, 'arrived_at' => now(),
                    ]);
                    $shipment->save();

                    return $this->reads->detail($shipment->refresh());
                });
        } catch (UniqueConstraintViolationException $error) {
            if (UniqueKey::matches($error, 'shipments_company_id_shipment_number_unique', 'shipments.company_id, shipments.shipment_number')) {
                $this->duplicateNumber();
            }
            throw $error;
        }
    }

    public function update(Request $request, int $id, array $input): Shipment
    {
        return $this->draft($request, $id, $input, fn (Shipment $shipment) => $this->saveHeader($shipment, ['notes' => $input['notes']]));
    }

    public function inspect(Request $request, int $id, array $input): Shipment
    {
        return $this->draft($request, $id, $input, function (Shipment $shipment, Collection $lines, array $available) use ($input): void {
            $items = $shipment->shipmentItems->keyBy('purchase_order_item_id');
            foreach ($input['items'] as $row) {
                $lineId = (int) $row['purchase_order_item_id'];
                abort_unless($lines->has($lineId), 404);
                if ($row['received_quantity'] > $available[$lineId]['available_to_receive_quantity']) {
                    $this->receivingLimit();
                }
                $item = $items->pull($lineId);
                $accepted = $row['received_quantity'] - $row['rejected_quantity'];
                if ($item && $item->shipmentAllocations->sum('quantity') > $accepted) {
                    $this->allocationMismatch();
                }
                $item ??= (new ShipmentItem)->forceFill([
                    'company_id' => $shipment->company_id, 'shipment_id' => $shipment->id, 'purchase_order_item_id' => $lineId,
                ]);
                $item->forceFill([
                    ...Arr::only($row, ['received_quantity', 'rejected_quantity']),
                    'rejection_reason' => $row['rejected_quantity'] > 0 ? $row['rejection_reason'] : null,
                ])->save();
            }
            foreach ($items as $removed) {
                if ($removed->shipmentAllocations->isNotEmpty()) {
                    $this->allocationMismatch();
                }
                $removed->delete();
            }
        });
    }

    public function allocate(Request $request, int $id, array $input): Shipment
    {
        $shelves = array_map('intval', array_column($input['allocations'], 'shelf_id'));

        return $this->draft($request, $id, $input, function (Shipment $shipment) use ($input): void {
            $items = $shipment->shipmentItems->keyBy('id');
            $existing = $this->allocations($shipment)->keyBy(fn ($allocation) => $allocation->shipment_item_id.':'.$allocation->shelf_id);
            $totals = [];
            foreach ($input['allocations'] as $row) {
                $item = $items->get((int) $row['shipment_item_id']);
                abort_unless($item, 404);
                $totals[$item->id] = ($totals[$item->id] ?? 0) + $row['quantity'];
                if ($totals[$item->id] > $item->received_quantity - $item->rejected_quantity) {
                    $this->allocationMismatch();
                }
                $allocation = $existing->pull($item->id.':'.$row['shelf_id']) ?? (new ShipmentAllocation)->forceFill([
                    'company_id' => $shipment->company_id, 'shipment_item_id' => $item->id, 'shelf_id' => $row['shelf_id'],
                ]);
                $allocation->forceFill(['quantity' => $row['quantity']])->save();
            }
            foreach ($existing as $removed) {
                $removed->delete();
            }
        }, $shelves);
    }

    public function cancel(Request $request, int $id, array $input): Shipment
    {
        return $this->draft($request, $id, $input, fn (Shipment $shipment) =>
            $this->saveHeader($shipment, ['status' => ShipmentStatus::Cancelled->value]), cancelling: true);
    }

    public function saveHeader(Shipment $shipment, array $changes): void
    {
        // Legacy MariaDB may auto-update the first TIMESTAMP unless it is assigned explicitly.
        Shipment::query()->forTenant()->whereKey($shipment->id)
            ->update([...$changes, 'arrived_at' => $shipment->getRawOriginal('arrived_at')]);
    }

    private function draft(Request $request, int $id, array $input, Closure $operation, array $shelves = [], bool $cancelling = false): Shipment
    {
        return $this->locked($request, $id, self::RECEIVE,
            function (Company $company, User $actor, PurchaseOrder $order, Collection $lines, Shipment $shipment, Collection $shipments) use ($input, $operation, $shelves, $cancelling): Shipment {
                $allocations = $this->allocations($shipment);
                $this->authorizeLocations($actor, $order, [...$allocations->pluck('shelf_id')->all(), ...$shelves]);
                $this->requireDraft($shipment);
                $this->requireRevision($shipment, $input['revision']);
                if (StockMovement::query()->forTenant()->whereIn('shipment_allocation_id', $allocations->pluck('id'))->exists()) {
                    throw new Conflict('procurement_integrity_conflict', 'A draft shipment already has inventory history.');
                }
                $available = $cancelling ? [] : $this->available($order, $lines, $shipments, $shipment->id);
                if (!$cancelling) {
                    $this->requireActiveSupply($actor, $order, $lines->pluck('part_id')->all());
                }
                $operation($shipment, $lines, $available);

                return $this->reads->detail($shipment->refresh());
            });
    }

    public function locked(Request $request, int $id, string $permission, Closure $operation): mixed
    {
        return $this->writer->runForOperations($request, $this->roles($permission), [self::VIEW, $permission],
            function (Company $company, User $actor) use ($id, $operation): mixed {
                $identity = $this->reads->visibleShipments($actor)->findOrFail($id, ['id', 'purchase_order_id']);
                $order = PurchaseOrder::query()->forTenant()->lockForUpdate()->findOrFail($identity->purchase_order_id);
                $lines = $this->lockLines($order);
                $shipments = $this->quantities->lockShipments($order);
                $shipment = $shipments->find($id);
                abort_unless($shipment, 404);
                $items = $shipment->shipmentItems()->forTenant()->orderBy('id')->lockForUpdate()->get();
                $allocations = ShipmentAllocation::query()->forTenant()->whereIn('shipment_item_id', $items->modelKeys())
                    ->orderBy('id')->lockForUpdate()->get()->groupBy('shipment_item_id');
                foreach ($items as $item) {
                    if (!$lines->has($item->purchase_order_item_id)) {
                        throw new Conflict('procurement_integrity_conflict', 'A shipment item belongs to a different order.');
                    }
                    $item->setRelation('shipmentAllocations', $allocations->get($item->id, new Collection));
                }
                $shipment->setRelation('shipmentItems', $items);

                return $operation($company, $actor, $order, $lines, $shipment, $shipments);
            });
    }

    public function allocations(Shipment $shipment): Collection
    {
        return new Collection($shipment->shipmentItems->flatMap(fn (ShipmentItem $item) => $item->shipmentAllocations)->all());
    }

    public function available(PurchaseOrder $order, Collection $lines, Collection $shipments, ?int $exceptShipment = null): array
    {
        if (PurchaseOrderStatus::tryFrom($order->getRawOriginal('status')) === null) {
            throw new Conflict('procurement_integrity_conflict', 'Stored purchase order status is invalid.');
        }
        if (!in_array($order->getRawOriginal('status'), ReceivingQuantities::receivableStates(), true)) {
            throw new Conflict('purchase_order_status_conflict', 'The purchase order is unavailable for receiving.');
        }
        if ($lines->isEmpty() || $shipments->contains(fn ($shipment) => ShipmentStatus::tryFrom($shipment->getRawOriginal('status')) === null)) {
            throw new Conflict('procurement_integrity_conflict', 'Stored receiving history is inconsistent.');
        }
        $this->quantities->assertCounters($order, $lines);

        return $this->quantities->summaries($order, $lines, true, $exceptShipment);
    }

    public function authorizeLocations(User $actor, PurchaseOrder $order, array $ids = []): void
    {
        $ids = array_unique($ids);
        $locations = Shelf::query()->forTenant()->whereKey(array_values($ids))->with('warehouseFloor')->get();
        abort_unless($locations->count() === count($ids), 404);
        $warehouses = Warehouse::query()->forTenant()->whereKey($locations->pluck('warehouseFloor.warehouse_id')
            ->push($order->warehouse_id)->unique()->values()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $floors = WarehouseFloor::query()->forTenant()->whereKey($locations->pluck('warehouse_floor_id')->unique()->values()->all())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $shelves = Shelf::query()->forTenant()->whereKey(array_values($ids))->orderBy('id')->lockForUpdate()->get();
        $anchor = $warehouses->get($order->warehouse_id);
        abort_unless($anchor && $shelves->count() === count($ids), 404);
        $this->warehouses->authorizeAccess($actor, $anchor);
        foreach ($shelves as $shelf) {
            $floor = $floors->get($shelf->warehouse_floor_id);
            $warehouse = $floor ? $warehouses->get($floor->warehouse_id) : null;
            abort_unless($floor && $warehouse, 404);
            $this->warehouses->authorizeResource($actor, $shelf, $warehouse, $floor);
        }
    }

    public function requireActiveSupply(User $actor, PurchaseOrder $order, array $partIds): void
    {
        $parts = Part::query()->forTenant()->whereKey($partIds);
        $categories = Category::query()->forTenant()->whereIn('id', (clone $parts)->select('category_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $parts = $parts->orderBy('id')->lockForUpdate()->get();
        abort_unless($parts->count() === count($partIds), 404);
        foreach ($parts as $part) {
            $category = $categories->get($part->category_id);
            abort_unless($category, 404);
            abort_if($actor->role !== UserRole::CompanyAdmin && (!$category->is_active || !$part->is_active), 404);
            if (!$category->is_active) {
                throw new Conflict('category_inactive', 'An active part category is required.');
            }
            if (!$part->is_active) {
                throw new Conflict('part_inactive', 'An active part is required.');
            }
        }
        if (!Supplier::query()->forTenant()->lockForUpdate()->findOrFail($order->supplier_id)->is_active) {
            throw new Conflict('supplier_inactive', 'An active supplier is required.');
        }
    }

    public function requireDraft(Shipment $shipment): void
    {
        $status = ShipmentStatus::tryFrom($shipment->getRawOriginal('status'));
        if ($status === null) {
            throw new Conflict('procurement_integrity_conflict', 'Stored shipment status is invalid.');
        }
        if ($status !== ShipmentStatus::Draft) {
            throw new Conflict('shipment_status_conflict', 'The shipment is no longer a draft.');
        }
        if ($shipment->confirmed_by !== null || $shipment->confirmed_at !== null) {
            throw new Conflict('procurement_integrity_conflict', 'A draft shipment already has confirmation metadata.');
        }
    }

    public function requireRevision(Shipment $shipment, string $revision): void
    {
        if (!hash_equals(ProcurementRevision::shipment($shipment), $revision)) {
            throw new Conflict('procurement_revision_conflict', 'Review the current shipment worksheet before retrying.');
        }
    }

    public function receivingLimit(): never
    {
        throw new Conflict('shipment_receiving_limit_exceeded', 'The quantities exceed available receiving capacity.');
    }

    public function allocationMismatch(): never
    {
        throw new Conflict('shipment_allocation_mismatch', 'The allocations do not agree with the accepted quantities.');
    }

    private function lockLines(PurchaseOrder $order): Collection
    {
        return $order->purchaseOrderItems()->forTenant()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function roles(string $permission): array
    {
        return $permission === self::CONFIRM ? [UserRole::CompanyAdmin, UserRole::WarehouseManager]
            : [UserRole::CompanyAdmin, UserRole::WarehouseManager, UserRole::WarehouseEmployee];
    }

    private function duplicateNumber(): never
    {
        throw new Conflict('shipment_number_exists', 'This shipment number already exists.');
    }
}
