<?php

namespace App\Services\Company\Operations;

use App\Models\{Company, User, Warehouse, WarehouseFloor};
use App\Services\Company\OperationalWrite;
use App\Services\WarehouseAccessService;
use App\Support\Platform\PlatformList;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class WarehouseFloorService
{
    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly WarehouseService $warehouses,
        private readonly WarehouseAccessService $access,
        private readonly LocationDependencies $dependencies,
    ) {}

    public function paginate(User $actor, Warehouse $warehouse, array $filters): LengthAwarePaginator
    {
        $query = WarehouseFloor::query()->forTenant()->where('warehouse_id', $warehouse->id);
        if (!$this->access->canSeeInactiveChildren($actor)) {
            $query->where('is_active', true);
        }
        PlatformList::filters($query, $filters, ['floor_number']);

        return LocationMetadata::paginate($query, $filters, ['name'], 'floor_number');
    }

    public function create(Request $request, Warehouse $warehouse, array $data): WarehouseFloor
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $data) {
                $currentWarehouse = $this->warehouses->lock($actor, $warehouse);
                LocationMetadata::requireActiveAncestors($currentWarehouse);
                $floor = (new WarehouseFloor)->forceFill(['company_id' => $company->id, 'warehouse_id' => $currentWarehouse->id]);
                LocationMetadata::save($floor, $data);

                return $floor;
            });
    }

    public function update(Request $request, Warehouse $warehouse, WarehouseFloor $floor, array $data): WarehouseFloor
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $floor, $data) {
                [, $current] = $this->lockHierarchy($actor, $warehouse, $floor);
                LocationMetadata::save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Warehouse $warehouse, WarehouseFloor $floor, bool $active): WarehouseFloor
    {
        return $this->writes->runForOperations($request, WarehouseService::MAINTAINERS, WarehouseService::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $floor, $active) {
                [$currentWarehouse, $current] = $this->lockHierarchy($actor, $warehouse, $floor);
                if ($active) {
                    LocationMetadata::requireActiveAncestors($currentWarehouse);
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

    /** @return array{Warehouse, WarehouseFloor} */
    public function lockHierarchy(User $actor, Warehouse $warehouse, WarehouseFloor $floor): array
    {
        $currentWarehouse = $this->warehouses->lock($actor, $warehouse);
        $currentFloor = WarehouseFloor::query()->forTenant()->where('warehouse_id', $currentWarehouse->id)
            ->lockForUpdate()->findOrFail($floor->id);

        return [$currentWarehouse, $currentFloor];
    }
}
