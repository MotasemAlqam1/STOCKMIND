<?php

namespace App\Services\Company\Intelligence;

use App\Models\{Part, Shelf, User, Warehouse};
use App\Services\WarehouseAccessService;
use Illuminate\Database\Eloquent\Builder;

class IntelligenceScope
{
    public function __construct(private readonly WarehouseAccessService $access) {}

    public function warehouse(User $actor, int $id): Warehouse
    {
        $warehouse = Warehouse::query()->forTenant()->findOrFail($id);
        $this->access->authorizeAccess($actor, $warehouse);

        return $warehouse;
    }

    public function parts(): Builder
    {
        return Part::query()->forTenant()->where('is_active', true)
            ->whereHas('category', fn (Builder $query) => $query->forTenant()->where('is_active', true));
    }

    public function shelves(User $actor, ?Warehouse $warehouse, bool $activeOnly): Builder
    {
        $warehouseIds = $warehouse?->id ?? $this->access->metadataWarehousesQuery($actor)->select('warehouses.id');

        return Shelf::query()->forTenant()->select('shelves.id')
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('warehouseFloor', fn (Builder $query) => $query->forTenant()
                ->when($activeOnly, fn (Builder $floor) => $floor->where('is_active', true))
                ->whereIn('warehouse_id', is_int($warehouseIds) ? [$warehouseIds] : $warehouseIds));
    }
}
