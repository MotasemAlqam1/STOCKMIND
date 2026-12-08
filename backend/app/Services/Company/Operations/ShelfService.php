<?php

namespace App\Services\Company\Operations;

use App\Models\{Company, Shelf, User, Warehouse, WarehouseFloor};
use App\Services\Company\OperationalWrite;
use App\Services\WarehouseAccessService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ShelfService
{
    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly WarehouseFloorService $floors,
        private readonly WarehouseAccessService $access,
        private readonly LocationDependencies $dependencies,
    ) {}

    public function paginate(User $actor, WarehouseFloor $floor, array $filters): LengthAwarePaginator
    {
        $query = Shelf::query()->forTenant()->where('warehouse_floor_id', $floor->id);
        if (!$this->access->canSeeInactiveChildren($actor)) {
            $query->where('is_active', true);
        }

        return LocationMetadata::paginate($query, $filters, ['code'], 'code');
    }

    public function create(Request $request, Warehouse $warehouse, WarehouseFloor $floor, array $data): Shelf
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $floor, $data) {
                [$currentWarehouse, $currentFloor] = $this->floors->lockHierarchy($actor, $warehouse, $floor);
                LocationMetadata::requireActiveAncestors($currentWarehouse, $currentFloor);
                $shelf = (new Shelf)->forceFill(['company_id' => $company->id, 'warehouse_floor_id' => $currentFloor->id]);
                LocationMetadata::save($shelf, $data);

                return $shelf;
            });
    }

    public function update(Request $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf, array $data): Shelf
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $floor, $shelf, $data) {
                [, , $current] = $this->lockHierarchy($actor, $warehouse, $floor, $shelf);
                LocationMetadata::save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf, bool $active): Shelf
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $floor, $shelf, $active) {
                [$currentWarehouse, $currentFloor, $current] = $this->lockHierarchy($actor, $warehouse, $floor, $shelf);
                if ($active) {
                    LocationMetadata::requireActiveAncestors($currentWarehouse, $currentFloor);
                }
                if ($current->is_active === $active) {
                    return $current;
                }
                if (!$active) {
                    $this->dependencies->requireDeactivatable($current);
                }
                $current->forceFill(['is_active' => $active])->save();

                return $current;
            });
    }

    /** @return array{Warehouse, WarehouseFloor, Shelf} */
    private function lockHierarchy(User $actor, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf): array
    {
        [$currentWarehouse, $currentFloor] = $this->floors->lockHierarchy($actor, $warehouse, $floor);
        $currentShelf = Shelf::query()->forTenant()->where('warehouse_floor_id', $currentFloor->id)
            ->lockForUpdate()->findOrFail($shelf->id);

        return [$currentWarehouse, $currentFloor, $currentShelf];
    }
}
