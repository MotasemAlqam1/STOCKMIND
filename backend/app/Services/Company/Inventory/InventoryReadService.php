<?php

namespace App\Services\Company\Inventory;

use App\Enums\UserRole;
use App\Models\{Inventory, Part, Shelf, StockMovement, User, Warehouse};
use App\Services\Company\Operations\PartService;
use App\Services\WarehouseAccessService;
use App\Support\Platform\PlatformList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class InventoryReadService
{
    public function __construct(
        private readonly WarehouseAccessService $warehouses,
        private readonly PartService $parts,
    ) {}

    public function balances(User $actor, array $filters): LengthAwarePaginator
    {
        return PlatformList::paginate(
            $this->balanceList($actor, $filters)->with(['part', 'shelf.warehouseFloor.warehouse']),
            $filters + ['sort' => 'id', 'direction' => 'asc'],
        );
    }

    public function summary(User $actor, array $filters): array
    {
        $totals = $this->balanceList($actor, $filters)->toBase()->selectRaw(
            'COALESCE(SUM(quantity), 0) AS units_on_hand, COUNT(*) AS balance_count, '
            .'COUNT(CASE WHEN quantity > 0 THEN 1 END) AS positive_balance_count, COUNT(DISTINCT part_id) AS distinct_part_count',
        )->first();

        return array_map(strval(...), (array) $totals);
    }

    public function balance(User $actor, int $id): Inventory
    {
        return $this->visibleBalances($actor)->with(['part', 'shelf.warehouseFloor.warehouse'])->findOrFail($id);
    }

    public function movements(User $actor, array $filters): LengthAwarePaginator
    {
        $this->validateScope($actor, $filters);
        $query = $this->visibleMovements($actor)->with(['part', 'fromShelf.warehouseFloor.warehouse', 'toShelf.warehouseFloor.warehouse']);
        if (isset($filters['warehouse_id']) || isset($filters['shelf_id'])) {
            $shelves = $this->shelves($actor, $filters)->select('shelves.id');
            $query->where(fn (Builder $movement) => $movement
                ->whereIn('from_shelf_id', clone $shelves)->orWhereIn('to_shelf_id', clone $shelves));
        }

        PlatformList::filters($query, $filters, ['movement_type']);
        if (isset($filters['part_id'])) {
            $query->where('part_id', (int) $filters['part_id']);
        }
        foreach (['since' => '>=', 'until' => '<'] as $boundary => $operator) {
            if (isset($filters[$boundary])) {
                $query->where('occurred_at', $operator, str_replace('T', ' ', substr($filters[$boundary], 0, -1)));
            }
        }

        return PlatformList::paginate($query, $filters + ['sort' => 'occurred_at', 'direction' => 'desc']);
    }

    public function movement(User $actor, int $id): StockMovement
    {
        return $this->visibleMovements($actor)
            ->with(['part', 'fromShelf.warehouseFloor.warehouse', 'toShelf.warehouseFloor.warehouse'])->findOrFail($id);
    }

    public function canSeeMovement(User $actor, StockMovement $movement): bool
    {
        return $this->visibleMovements($actor)->whereKey($movement->id)->exists();
    }

    private function balanceList(User $actor, array $filters): Builder
    {
        $this->validateScope($actor, $filters);

        return $this->visibleBalances($actor, $filters)
            ->when(isset($filters['part_id']), fn (Builder $query) => $query->where('part_id', (int) $filters['part_id']))
            ->when((int) ($filters['include_zero'] ?? 0) === 0, fn (Builder $query) => $query->where('quantity', '>', 0));
    }

    private function visibleBalances(User $actor, array $location = []): Builder
    {
        return Inventory::query()->forTenant()->whereIn('shelf_id', $this->shelves($actor, $location)->select('shelves.id'))
            ->whereHas('part', fn (Builder $parts) => $this->parts->visibleTo($actor, $parts));
    }

    private function visibleMovements(User $actor): Builder
    {
        $query = StockMovement::query()->forTenant()
            ->whereHas('part', fn (Builder $parts) => $this->parts->visibleTo($actor, $parts));
        if ($actor->role !== UserRole::CompanyAdmin) {
            $shelves = $this->shelves($actor)->select('shelves.id');
            foreach (['from_shelf_id', 'to_shelf_id'] as $side) {
                $query->where(fn (Builder $endpoint) => $endpoint->whereNull($side)->orWhereIn($side, clone $shelves));
            }
            $query->where(fn (Builder $movement) => $movement->whereNotNull('from_shelf_id')->orWhereNotNull('to_shelf_id'));
        }

        return $query;
    }

    private function shelves(User $actor, array $filters = []): Builder
    {
        $employee = $actor->role !== UserRole::CompanyAdmin;
        $warehouses = $this->warehouses->metadataWarehousesQuery($actor)->select('warehouses.id');
        if (isset($filters['warehouse_id'])) {
            $warehouses->whereKey((int) $filters['warehouse_id']);
        }

        return Shelf::query()->forTenant()
            ->when(isset($filters['shelf_id']), fn (Builder $shelves) => $shelves->whereKey((int) $filters['shelf_id']))
            ->when($employee, fn (Builder $shelves) => $shelves->where('is_active', true))
            ->whereHas('warehouseFloor', fn (Builder $floors) => $floors->forTenant()
                ->when($employee, fn (Builder $floors) => $floors->where('is_active', true))
                ->whereIn('warehouse_id', $warehouses));
    }

    private function validateScope(User $actor, array $filters): void
    {
        if (isset($filters['part_id'])) {
            $this->parts->visibleTo($actor, Part::query())->findOrFail((int) $filters['part_id'], ['id']);
        }
        $warehouse = isset($filters['warehouse_id'])
            ? Warehouse::query()->forTenant()->findOrFail((int) $filters['warehouse_id'], ['id']) : null;
        $shelf = isset($filters['shelf_id'])
            ? Shelf::query()->forTenant()->with('warehouseFloor')->findOrFail((int) $filters['shelf_id']) : null;
        abort_if($warehouse && $shelf && $shelf->warehouseFloor->warehouse_id !== $warehouse->id, 404);
        if ($warehouse) {
            abort_unless($this->warehouses->metadataWarehousesQuery($actor)->whereKey($warehouse->id)->exists(), 403);
        }
        if ($shelf) {
            abort_unless($this->shelves($actor)->whereKey($shelf->id)->exists(), 403);
        }
    }
}
