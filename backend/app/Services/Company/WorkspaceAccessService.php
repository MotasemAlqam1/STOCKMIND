<?php

namespace App\Services\Company;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\WarehouseAccessService;
use Illuminate\Support\Facades\DB;

class WorkspaceAccessService
{
    public function __construct(
        private readonly AccountStatusService $status,
        private readonly PermissionService $permissions,
        private readonly WarehouseAccessService $warehouses,
    ) {}

    public function data(User $identity): array
    {
        return DB::transaction(fn () => $this->snapshot($identity));
    }

    private function snapshot(User $identity): array
    {
        [$actor, $status, $subscription] = $this->status->snapshot($identity);
        $permissions = $this->permissions->permissionsFor($actor);
        sort($permissions, SORT_STRING);
        $allowed = $status['operations_allowed'];
        $snapshot = $allowed ? $subscription?->plan_snapshot : null;
        $scope = $allowed && in_array('company.warehouses.view', $permissions, true)
            ? $this->warehouses->accessibleWarehousesQuery($actor)->forTenant()->orderBy('id')
                ->get(['id', 'name', 'code'])->map(fn ($warehouse) => [
                    'id' => (string) $warehouse->id, 'name' => $warehouse->name, 'code' => $warehouse->code,
                ])->all()
            : null;

        return [
            ...$status,
            'subscription' => ! $actor->must_change_password && $actor->role === UserRole::CompanyAdmin ? $status['subscription'] : null,
            'user_id' => (string) $actor->id,
            'company_id' => (string) $actor->company_id,
            'role' => $actor->role->value,
            'permissions' => $permissions,
            'entitlements' => [
                'has_forecasting' => ($snapshot['has_forecasting'] ?? null) === true,
                'has_ai_chatbot' => ($snapshot['has_ai_chatbot'] ?? null) === true,
            ],
            'warehouses' => $scope,
        ];
    }
}
