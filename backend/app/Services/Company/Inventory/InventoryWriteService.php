<?php

namespace App\Services\Company\Inventory;

use App\Enums\{IssueReason, MovementType, UserRole};
use App\Models\{Company, Inventory, Part, Shelf, StockMovement, User, Warehouse, WarehouseFloor};
use App\Services\Company\OperationalWrite;
use App\Services\Company\Operations\PartService;
use App\Services\WarehouseAccessService;
use App\Support\Platform\Conflict;
use App\Support\UniqueKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class InventoryWriteService
{
    private const UNIQUE_ATTEMPTS = 2;

    public function __construct(
        private readonly OperationalWrite $writer,
        private readonly WarehouseAccessService $warehouses,
        private readonly PartService $parts,
    ) {}

    /** @return array{StockMovement, bool} The movement and whether it was replayed. */
    public function openingStock(Request $request, array $data): array
    {
        return $this->execute($request, new InventoryCommand(
            $data['idempotency_key'], MovementType::OpeningBalance, $data['part_id'],
            null, $data['shelf_id'], $data['quantity'], notes: $data['notes'] ?? null,
        ));
    }

    public function receipt(Request $request, array $data): array
    {
        return $this->execute($request, new InventoryCommand(
            $data['idempotency_key'], MovementType::Receipt, $data['part_id'],
            null, $data['shelf_id'], $data['quantity'], notes: $data['notes'],
        ));
    }

    public function issue(Request $request, array $data): array
    {
        return $this->execute($request, new InventoryCommand(
            $data['idempotency_key'], MovementType::Issue, $data['part_id'],
            $data['shelf_id'], null, $data['quantity'], IssueReason::from($data['issue_reason']), $data['notes'] ?? null,
        ));
    }

    public function transfer(Request $request, array $data): array
    {
        return $this->execute($request, new InventoryCommand(
            $data['idempotency_key'], MovementType::Transfer, $data['part_id'],
            $data['from_shelf_id'], $data['to_shelf_id'], $data['quantity'], notes: $data['notes'] ?? null,
        ));
    }

    public function adjust(Request $request, array $data): array
    {
        $type = match ($data['direction']) {
            'in' => MovementType::AdjustmentIn,
            'out' => MovementType::AdjustmentOut,
        };

        return $this->execute($request, new InventoryCommand(
            $data['idempotency_key'], $type, $data['part_id'],
            $type === MovementType::AdjustmentOut ? $data['shelf_id'] : null,
            $type === MovementType::AdjustmentIn ? $data['shelf_id'] : null,
            $data['quantity'], notes: $data['notes'],
        ));
    }

    /**
     * @return array{StockMovement, bool}
     */
    private function execute(Request $request, InventoryCommand $command): array
    {
        $permission = match ($command->type) {
            MovementType::Receipt => 'company.inventory.receive',
            MovementType::Issue => 'company.inventory.issue',
            MovementType::Transfer => 'company.inventory.transfer',
            default => 'company.inventory.adjust',
        };
        $roles = [UserRole::CompanyAdmin, UserRole::WarehouseManager];
        if (in_array($command->type, [MovementType::Receipt, MovementType::Issue], true)) {
            $roles[] = UserRole::WarehouseEmployee;
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->writer->runForOperations($request, $roles, $permission,
                    function (Company $company, User $actor) use ($command): array {
                        $existing = StockMovement::query()->forTenant()->where('idempotency_key', $command->key)
                            ->lockForUpdate()->first();

                        $this->lockLocations($actor, $command);
                        [$category, $part] = $this->parts->lockWithCategory($command->partId);
                        $this->ensurePartVisible($actor, $part->is_active && $category->is_active);
                        $attributes = $command->attributes($actor->id);

                        if ($existing) {
                            $this->resolveReplay($actor, $existing, $attributes);
                            return [$existing, true];
                        }

                        if (!$part->is_active || !$category->is_active) {
                            throw new Conflict('inventory_part_inactive', 'An active part in an active category is required.');
                        }

                        $movement = (new StockMovement)->forceFill([
                            ...$this->applyBalances($company, $command), ...$attributes, 'company_id' => $company->id, 'occurred_at' => now(),
                        ]);
                        $movement->save();

                        return [$movement->refresh(), false];
                    });
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt >= self::UNIQUE_ATTEMPTS || !$this->isInventoryCollision($error)) {
                    throw $error;
                }
            }
        }
    }

    private function applyBalances(Company $company, InventoryCommand $command): array
    {
        // One part per command. Acquire exact keys in shelf order, including on opposing transfers.
        $balances = [];
        foreach ($command->shelfIds() as $id) {
            $balances[$id] = Inventory::query()->forTenant()->where('part_id', $command->partId)
                ->where('shelf_id', $id)->lockForUpdate()->first();
        }

        $source = $command->fromShelfId;
        $destination = $command->toShelfId;
        if ($command->type === MovementType::OpeningBalance) {
            $this->ensureOpeningAllowed($command, $balances[$destination] !== null);
        }

        $sourceBefore = $source === null ? null : ($balances[$source]?->quantity ?? 0);
        $destinationBefore = $destination === null ? null : ($balances[$destination]?->quantity ?? 0);
        $sourceAfter = $sourceBefore === null ? null : $sourceBefore - $command->quantity;
        $destinationAfter = $destinationBefore === null ? null : $destinationBefore + $command->quantity;

        if ($sourceAfter !== null && $sourceAfter < 0) {
            throw new Conflict('inventory_insufficient_stock', 'The source location has insufficient stock.');
        }
        if ($destinationAfter !== null && $destinationAfter > InventoryCommand::MAX_QUANTITY) {
            throw new Conflict('inventory_quantity_limit_exceeded', 'The destination balance would exceed the stock quantity limit.');
        }

        foreach ($balances as $id => $balance) {
            $balance ??= (new Inventory)->forceFill([
                'company_id' => $company->id, 'part_id' => $command->partId, 'shelf_id' => $id,
            ]);
            $balance->forceFill(['quantity' => $id === $source ? $sourceAfter : $destinationAfter])->save();
        }

        return [
            'source_quantity_before' => $sourceBefore, 'source_quantity_after' => $sourceAfter,
            'destination_quantity_before' => $destinationBefore, 'destination_quantity_after' => $destinationAfter,
        ];
    }

    private function ensureOpeningAllowed(InventoryCommand $command, bool $hasBalance): void
    {
        $history = StockMovement::query()->forTenant()->where('part_id', $command->partId)
            ->where(fn ($movements) => $movements
                ->where('movement_type', '<>', MovementType::OpeningBalance->value)
                ->orWhere('from_shelf_id', $command->toShelfId)
                ->orWhere('to_shelf_id', $command->toShelfId));
        if ($hasBalance || $history->lockForUpdate()->first(['id'])) {
            throw new Conflict('inventory_opening_not_allowed', 'Opening stock is unavailable for this part and location.');
        }
    }

    private function lockLocations(User $actor, InventoryCommand $command): void
    {
        $ids = $command->shelfIds();
        $locations = Shelf::query()->forTenant()->with('warehouseFloor')->whereKey($ids)->get();
        abort_if($locations->count() !== count($ids), 404);

        $warehouses = Warehouse::query()->forTenant()->whereKey($locations->pluck('warehouseFloor.warehouse_id')->unique()->all())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $floors = WarehouseFloor::query()->forTenant()->whereKey($locations->pluck('warehouse_floor_id')->unique()->all())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $shelves = Shelf::query()->forTenant()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        abort_if($shelves->count() !== count($ids), 404);

        foreach ($shelves as $shelf) {
            $floor = $floors->get($shelf->warehouse_floor_id);
            $warehouse = $floor ? $warehouses->get($floor->warehouse_id) : null;
            abort_unless($floor && $warehouse, 404);
            $this->warehouses->authorizeResource($actor, $shelf, $warehouse, $floor);
        }
    }

    private function resolveReplay(User $actor, StockMovement $existing, array $attributes): void
    {
        $matches = $existing->only(array_keys($attributes)) === $attributes;
        if ($existing->performed_by === $actor->id && !$matches) {
            $this->parts->visibleTo($actor, Part::query())->findOrFail($existing->part_id);
            foreach ([$existing->from_shelf_id, $existing->to_shelf_id] as $id) {
                if ($id !== null) {
                    $this->warehouses->authorizeResource($actor, Shelf::query()->forTenant()->findOrFail($id));
                }
            }
        }
        if (!$matches || $existing->shipment_allocation_id !== null || $existing->reversed_movement_id !== null) {
            throw new Conflict('inventory_idempotency_conflict', 'This request key was already used for a different inventory command.');
        }
    }

    private function ensurePartVisible(User $actor, bool $active): void
    {
        abort_if(!$active && $actor->role !== UserRole::CompanyAdmin, 404);
    }

    private function isInventoryCollision(UniqueConstraintViolationException $error): bool
    {
        return UniqueKey::matches($error, 'inventory_company_id_part_id_shelf_id_unique',
            'inventory.company_id, inventory.part_id, inventory.shelf_id')
            || UniqueKey::matches($error, 'stock_movements_company_id_idempotency_key_unique',
                'stock_movements.company_id, stock_movements.idempotency_key');
    }
}
