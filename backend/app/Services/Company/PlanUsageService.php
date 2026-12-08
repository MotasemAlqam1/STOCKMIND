<?php

namespace App\Services\Company;

use App\Models\{Part, Subscription, User, Warehouse};
use App\Services\EmployeeCapacity;

class PlanUsageService
{
    public function employeeCounts(): array
    {
        $byRole = array_fill_keys(EmployeeCapacity::roles(), ['active' => 0, 'inactive' => 0]);
        $rows = EmployeeCapacity::employees(User::query()->forTenant())
            ->selectRaw('role, is_active, COUNT(*) AS total')->groupBy('role', 'is_active')->get();
        foreach ($rows as $row) {
            $byRole[$row->getRawOriginal('role')][$row->is_active ? 'active' : 'inactive'] = (int) $row->total;
        }

        return [
            'active' => array_sum(array_column($byRole, 'active')),
            'inactive' => array_sum(array_column($byRole, 'inactive')),
            'by_role' => $byRole,
        ];
    }

    public function data(?Subscription $subscription, ?int $activeEmployees = null): array
    {
        $snapshot = $subscription?->plan_snapshot ?? [];

        return [
            'subscription_id' => $subscription?->id,
            'employees' => $this->category($snapshot, 'employee_limit', $activeEmployees ?? $this->employeeCounts()['active']),
            'warehouses' => $this->category($snapshot, 'warehouse_limit', Warehouse::query()->forTenant()->count()),
            'parts' => $this->category($snapshot, 'part_limit', Part::query()->forTenant()->count()),
        ];
    }

    private function category(array $snapshot, string $key, int $used): array
    {
        [$state, $limit] = EmployeeCapacity::limit($snapshot, $key);

        return [
            'used' => $used, 'limit_state' => $state, 'limit' => $limit,
            'available' => $limit === null ? null : max(0, $limit - $used),
            'over_limit' => $state === 'unknown' ? null : ($limit !== null && $used > $limit),
        ];
    }
}
