<?php

namespace App\Services\Company\Procurement;

use App\Enums\{MovementType, PurchaseOrderStatus, ShipmentStatus};
use App\Models\{Company, PurchaseOrder, Shipment, StockMovement, User};
use App\Services\Company\Inventory\{InventoryBalanceWriter, InventoryCommand};
use App\Support\Platform\Conflict;
use App\Support\UniqueKey;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class ShipmentConfirmationService
{
    public function __construct(
        private readonly ShipmentService $shipments,
        private readonly ShipmentReadService $reads,
        private readonly InventoryBalanceWriter $balances,
    ) {}

    /** @return array{Shipment, bool} */
    public function confirm(Request $request, int $id, string $revision): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->shipments->locked($request, $id, ShipmentService::CONFIRM,
                    fn (Company $company, User $actor, PurchaseOrder $order, Collection $lines, Shipment $shipment, Collection $siblings)
                        => $this->commit($company, $actor, $order, $lines, $shipment, $siblings, $revision));
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt >= 2 || !UniqueKey::matches($error, 'inventory_company_id_part_id_shelf_id_unique',
                    'inventory.company_id, inventory.part_id, inventory.shelf_id')) {
                    throw $error;
                }
            }
        }
    }

    private function commit(Company $company, User $actor, PurchaseOrder $order, Collection $lines, Shipment $shipment,
        Collection $siblings, string $revision): array
    {
        $allocations = $this->shipments->allocations($shipment);
        $keys = $allocations->mapWithKeys(fn ($allocation) => [
            $allocation->id => Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:stockmind:shipment-allocation:v1:'.$company->id.':'.$allocation->id)->toString(),
        ]);
        $movements = StockMovement::query()->forTenant()->where(fn ($query) =>
            $query->whereIn('idempotency_key', $keys->values())->orWhereIn('shipment_allocation_id', $keys->keys()))
            ->orderBy('idempotency_key')->lockForUpdate()->get();
        $this->shipments->authorizeLocations($actor, $order, $allocations->pluck('shelf_id')->all());
        if ($shipment->getRawOriginal('status') === ShipmentStatus::Confirmed->value) {
            if ($shipment->confirmed_by !== $actor->id || !hash_equals(ProcurementRevision::shipment($shipment), $revision)) {
                throw new Conflict('shipment_confirmation_conflict', 'This shipment was confirmed using a different command.');
            }
            $this->verifyReplay($shipment, $lines, $keys, $movements);

            return [$this->reads->detail($shipment), true];
        }

        $this->shipments->requireDraft($shipment);
        $this->shipments->requireRevision($shipment, $revision);
        if ($movements->isNotEmpty()) {
            $this->integrityConflict();
        }
        if ($shipment->shipmentItems->isEmpty()) {
            throw new Conflict('shipment_inspection_required', 'Record an inspection before confirming this shipment.');
        }
        $available = $this->shipments->available($order, $lines, $siblings, $shipment->id);
        $partIds = $shipment->shipmentItems->map(fn ($item) => $lines->get($item->purchase_order_item_id)->part_id)->unique()->values()->all();
        $this->shipments->requireActiveSupply($actor, $order, $partIds);
        $commands = [];
        $acceptedByLine = [];
        foreach ($shipment->shipmentItems as $item) {
            $line = $lines->get($item->purchase_order_item_id);
            $accepted = $item->received_quantity - $item->rejected_quantity;
            if ($item->received_quantity < 1 || $item->received_quantity > InventoryCommand::MAX_QUANTITY
                || $item->rejected_quantity < 0 || $accepted < 0
                || ($item->rejected_quantity > 0 && trim((string) $item->rejection_reason) === '')) {
                $this->integrityConflict();
            }
            if ($item->received_quantity > $available[$line->id]['available_to_receive_quantity']) {
                $this->shipments->receivingLimit();
            }
            if ($item->shipmentAllocations->sum('quantity') !== $accepted) {
                $this->shipments->allocationMismatch();
            }
            $acceptedByLine[$line->id] = $accepted;
            foreach ($item->shipmentAllocations as $allocation) {
                if ($allocation->quantity < 1 || $allocation->quantity > InventoryCommand::MAX_QUANTITY) {
                    $this->integrityConflict();
                }
                $commands[$allocation->id] = new InventoryCommand($keys->get($allocation->id), MovementType::Receipt, $line->part_id,
                    null, $allocation->shelf_id, $allocation->quantity);
            }
        }
        uasort($commands, fn (InventoryCommand $a, InventoryCommand $b) => [$a->partId, $a->toShelfId] <=> [$b->partId, $b->toShelfId]);
        $writes = [];
        foreach ($commands as $allocationId => $command) {
            $locked = $this->balances->lock($command);
            $writes[$allocationId] = [$locked, $this->balances->snapshots($command, $locked)];
        }
        $at = now();
        foreach ($commands as $allocationId => $command) {
            [$locked, $snapshots] = $writes[$allocationId];
            $this->balances->post($company, $actor, $command, $locked, $snapshots, $at, $allocationId);
        }
        foreach ($lines as $line) {
            if ($acceptedByLine[$line->id] ?? 0) {
                $line->forceFill(['received_quantity' => $line->received_quantity + $acceptedByLine[$line->id]])->save();
            }
        }
        $status = match (true) {
            $lines->every(fn ($line) => $line->received_quantity === $line->ordered_quantity) => PurchaseOrderStatus::Received,
            $lines->contains(fn ($line) => $line->received_quantity > 0) => PurchaseOrderStatus::PartiallyReceived,
            default => PurchaseOrderStatus::Ordered,
        };
        $order->forceFill(['status' => $status])->save();
        $this->shipments->saveHeader($shipment, [
            'status' => ShipmentStatus::Confirmed->value, 'confirmed_by' => $actor->id, 'confirmed_at' => $at,
        ]);

        return [$this->reads->detail($shipment->refresh()), false];
    }

    private function verifyReplay(Shipment $shipment, Collection $lines, \Illuminate\Support\Collection $keys, Collection $movements): void
    {
        if ($shipment->confirmed_at === null || $shipment->shipmentItems->isEmpty() || $keys->count() !== $movements->count()) {
            $this->integrityConflict();
        }
        $byAllocation = $movements->keyBy('shipment_allocation_id');
        foreach ($shipment->shipmentItems as $item) {
            $accepted = $item->received_quantity - $item->rejected_quantity;
            if ($item->received_quantity < 1 || $item->rejected_quantity < 0 || $accepted < 0
                || $item->shipmentAllocations->sum('quantity') !== $accepted) {
                $this->integrityConflict();
            }
            foreach ($item->shipmentAllocations as $allocation) {
                $movement = $byAllocation->get($allocation->id);
                if (!$movement || $movement->idempotency_key !== $keys->get($allocation->id)
                    || $movement->performed_by !== $shipment->confirmed_by || $movement->getRawOriginal('movement_type') !== MovementType::Receipt->value
                    || $movement->part_id !== $lines->get($item->purchase_order_item_id)->part_id
                    || $movement->to_shelf_id !== $allocation->shelf_id || $movement->from_shelf_id !== null
                    || $movement->quantity !== $allocation->quantity || $movement->reversed_movement_id !== null
                    || !$movement->occurred_at?->equalTo($shipment->confirmed_at)
                    || $movement->getRawOriginal('issue_reason') !== null || $movement->source_quantity_before !== null
                    || $movement->source_quantity_after !== null || $movement->destination_quantity_before === null
                    || $movement->destination_quantity_after !== $movement->destination_quantity_before + $movement->quantity) {
                    $this->integrityConflict();
                }
            }
        }
    }

    private function integrityConflict(): never
    {
        throw new Conflict('procurement_integrity_conflict', 'Stored shipment confirmation history is inconsistent.');
    }
}
