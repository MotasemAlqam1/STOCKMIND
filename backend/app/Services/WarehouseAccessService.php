<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseFloor;
use Illuminate\Database\Eloquent\Builder;

class WarehouseAccessService
{
    public function __construct(
        private readonly AccountAccess $accounts,
        private readonly CompanyAccess $companies,
        private readonly PermissionService $permissions,
    ) {}

    public function accessibleWarehousesQuery(User $user): Builder
    {
        $account = $this->accounts->current($user);

        if ($account?->company_id === null || !$this->companies->allowsOperations($account->company_id)) {
            return Warehouse::query()->whereRaw('1 = 0');
        }

        return $this->assignedWarehousesQuery($account);
    }

    public function canAccess(User $user, Warehouse $warehouse): bool
    {
        return $this->accessibleWarehousesQuery($user)->whereKey($warehouse->getRawOriginal('id'))->exists();
    }

    public function authorizeAccess(User $user, Warehouse $warehouse): void
    {
        $this->authorizeResource($user, $warehouse);
    }

    public function authorizeOperation(
        User $user,
        Warehouse|WarehouseFloor|Shelf $resource,
        string $permission,
        ?Warehouse $expectedWarehouse = null,
        ?WarehouseFloor $expectedFloor = null,
    ): void {
        abort_unless(
            str_starts_with($permission, 'company.') && $this->permissions->allowsOperation($user, $permission),
            403,
            'The warehouse operation is not allowed.',
        );
        $this->authorizeResource($user, $resource, $expectedWarehouse, $expectedFloor);
    }

    public function authorizeResource(
        User $user,
        Warehouse|WarehouseFloor|Shelf $resource,
        ?Warehouse $expectedWarehouse = null,
        ?WarehouseFloor $expectedFloor = null,
    ): void {
        $account = $this->accounts->current($user);
        abort_if($account?->company_id === null, 403, 'Tenant access is required.');

        $companyId = $account->company_id;
        $resourceId = $resource->getRawOriginal('id');
        $shelf = $resource instanceof Shelf
            ? Shelf::query()->where('company_id', $companyId)->findOrFail($resourceId)
            : null;

        $floor = $resource instanceof WarehouseFloor || $shelf
            ? WarehouseFloor::query()->where('company_id', $companyId)->findOrFail($shelf?->warehouse_floor_id ?? $resourceId)
            : null;

        $warehouse = Warehouse::query()->where('company_id', $companyId)
            ->findOrFail($floor?->warehouse_id ?? $resourceId);

        abort_if($expectedWarehouse && (int) $expectedWarehouse->getRawOriginal('id') !== $warehouse->id, 404);
        abort_if($expectedFloor && (int) $expectedFloor->getRawOriginal('id') !== $floor?->id, 404);

        abort_unless(
            ($shelf?->is_active ?? true) && ($floor?->is_active ?? true)
                && $this->companies->allowsOperations($companyId)
                && $this->assignedWarehousesQuery($account)->whereKey($warehouse->id)->exists(),
            403,
            'Warehouse access is denied.',
        );
    }

    public function authorizeTransfer(
        User $user,
        Warehouse|WarehouseFloor|Shelf $source,
        Warehouse|WarehouseFloor|Shelf $destination,
    ): void {
        $this->authorizeOperation($user, $source, 'company.inventory.transfer');
        $this->authorizeResource($user, $destination);
    }

    public function metadataWarehousesQuery(User $account): Builder
    {
        if ($account->role === UserRole::CompanyAdmin) {
            return Warehouse::query()->where('company_id', $account->company_id);
        }

        return $this->assignedWarehousesQuery($account);
    }

    public function canSeeInactiveChildren(User $account): bool
    {
        return $account->role === UserRole::CompanyAdmin
            || ($account->role === UserRole::WarehouseManager
                && $this->permissions->hasPermission($account, 'company.warehouses.manage'));
    }

    public function authorizeMetadata(User $user, Warehouse $warehouse, ?WarehouseFloor $floor = null, ?Shelf $shelf = null): void
    {
        $account = $this->accounts->current($user);
        abort_if($account?->company_id === null, 403, 'Tenant access is required.');
        $companyId = $account->company_id;

        abort_unless($warehouse->company_id === $companyId, 404);
        abort_if($floor && ($floor->company_id !== $companyId || $floor->warehouse_id !== $warehouse->id), 404);
        abort_if($shelf && (!$floor || $shelf->company_id !== $companyId || $shelf->warehouse_floor_id !== $floor->id), 404);

        $inactiveChild = ($floor && !$floor->is_active) || ($shelf && !$shelf->is_active);
        abort_unless($this->metadataWarehousesQuery($account)->whereKey($warehouse->id)->exists()
            && (!$inactiveChild || $this->canSeeInactiveChildren($account)), 403, 'Warehouse access is denied.');
    }

    private function assignedWarehousesQuery(User $account): Builder
    {
        $query = Warehouse::query()->where('company_id', $account->company_id)->where('is_active', true);

        if ($account->role !== UserRole::CompanyAdmin) {
            $query->whereHas('warehouseAssignments', fn (Builder $assignments) => $assignments
                ->where('company_id', $account->company_id)
                ->where('user_id', $account->id));
        }

        return $query;
    }
}
