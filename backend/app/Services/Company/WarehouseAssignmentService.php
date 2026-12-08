<?php

namespace App\Services\Company;

use App\Models\{Company, User, Warehouse, WarehouseUser};
use App\Services\WarehouseAccessService;
use App\Support\Platform\{Conflict, PlatformList};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class WarehouseAssignmentService
{
    public function __construct(
        private readonly EmployeeService $employees,
        private readonly WarehouseAccessService $access,
        private readonly OperationalWrite $writes,
    ) {}

    public function options(User $actor, array $filters): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', Warehouse::class);
        $query = $this->access->accessibleWarehousesQuery($actor)->forTenant();
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'code']);
        }

        return PlatformList::paginate($query, $filters + ['sort' => 'name', 'direction' => 'asc']);
    }

    public function show(User $actor, string $id): array
    {
        $employee = $this->employees->find($id);
        Gate::forUser($actor)->authorize('view', $employee);

        return [
            'employee_id' => $employee->id,
            'warehouses' => Warehouse::query()->forTenant()->whereHas('warehouseAssignments',
                fn ($query) => $query->forTenant()->where('user_id', $employee->id))->orderBy('id')->get(),
        ];
    }

    public function replace(Request $request, string $id, array $ids): array
    {
        $ids = array_map('intval', $ids);
        sort($ids, SORT_NUMERIC);

        return $this->writes->run($request, function (Company $company, User $actor, User $employee) use ($ids) {
            Gate::forUser($actor)->authorize('update', $employee);
            Gate::forUser($actor)->authorize('viewAny', Warehouse::class);
            $query = WarehouseUser::query()->forTenant()->where('user_id', $employee->id);
            $existing = (clone $query)->orderBy('warehouse_id')->lockForUpdate()->pluck('warehouse_id')->all();

            $warehouses = new Collection;
            foreach (array_chunk($ids, 500) as $chunk) {
                $warehouses = $warehouses->merge(Warehouse::query()->forTenant()->whereKey($chunk)
                    ->orderBy('id')->lockForUpdate()->get());
            }
            abort_unless($warehouses->count() === count($ids), 404);

            $additions = array_diff($ids, $existing);
            $added = $warehouses->whereIn('id', $additions);
            if ($added->contains(fn (Warehouse $warehouse) => !$warehouse->is_active)) {
                throw new Conflict('warehouse_inactive', 'A new warehouse assignment requires an active warehouse.');
            }
            foreach (array_chunk($additions, 500) as $chunk) {
                $accessible = $this->access->accessibleWarehousesQuery($actor)->forTenant()->whereKey($chunk)
                    ->orderBy('id')->lockForUpdate()->get(['id'])->count();
                abort_unless($accessible === count($chunk), 403, 'Warehouse access is denied.');
            }

            foreach (array_chunk(array_diff($existing, $ids), 500) as $chunk) {
                (clone $query)->whereIn('warehouse_id', $chunk)->delete();
            }

            $now = now();
            foreach ($added->chunk(100) as $chunk) {
                WarehouseUser::query()->insert($chunk->map(fn (Warehouse $warehouse) => [
                    'company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'user_id' => $employee->id,
                    'assigned_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
                ])->values()->all());
            }

            return ['employee_id' => $employee->id, 'warehouses' => $warehouses];
        }, $id);
    }
}
