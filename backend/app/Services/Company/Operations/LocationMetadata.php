<?php

namespace App\Services\Company\Operations;

use App\Models\{Shelf, Warehouse, WarehouseFloor};
use App\Support\Platform\{Conflict, PlatformList};
use App\Support\UniqueKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;

class LocationMetadata
{
    public static function requireActiveAncestors(Warehouse $warehouse, ?WarehouseFloor $floor = null): void
    {
        if (!$warehouse->is_active) {
            throw new Conflict('warehouse_inactive', 'An active warehouse is required.');
        }
        if ($floor && !$floor->is_active) {
            throw new Conflict('floor_inactive', 'An active floor is required.');
        }
    }

    public static function paginate(Builder $query, array $filters, array $searchColumns, string $defaultSort): LengthAwarePaginator
    {
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], $searchColumns);
        }
        PlatformList::filters($query, $filters, ['is_active']);

        return PlatformList::paginate($query, $filters + ['sort' => $defaultSort, 'direction' => 'asc']);
    }

    public static function save(Warehouse|WarehouseFloor|Shelf $location, array $data): void
    {
        try {
            $location->fill($data)->save();
        } catch (UniqueConstraintViolationException $error) {
            [$index, $columns, $code, $message] = match (true) {
                $location instanceof Warehouse => ['warehouses_company_id_code_unique', 'warehouses.company_id, warehouses.code',
                    'warehouse_code_taken', 'This warehouse code is already in use.'],
                $location instanceof WarehouseFloor => ['floors_company_warehouse_number_unique', 'warehouse_floors.company_id, warehouse_floors.warehouse_id, warehouse_floors.floor_number',
                    'floor_number_taken', 'This floor number is already in use in the warehouse.'],
                default => ['shelves_company_floor_code_unique', 'shelves.company_id, shelves.warehouse_floor_id, shelves.code',
                    'shelf_code_taken', 'This shelf code is already in use on the floor.'],
            };
            if (UniqueKey::matches($error, $index, $columns)) {
                throw new Conflict($code, $message);
            }

            throw $error;
        }
    }
}
