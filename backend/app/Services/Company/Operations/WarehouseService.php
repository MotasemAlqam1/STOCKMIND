<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\{Company, Subscription, User, Warehouse};
use App\Services\{SubscriptionCapacity, WarehouseAccessService};
use App\Services\Company\OperationalWrite;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class WarehouseService
{
    public const MANAGE = 'company.warehouses.manage';
    public const ADMINISTRATORS = [UserRole::CompanyAdmin];
    public const MAINTAINERS = [UserRole::CompanyAdmin, UserRole::WarehouseManager];

    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly WarehouseAccessService $access,
        private readonly SubscriptionCapacity $capacity,
        private readonly LocationDependencies $dependencies,
    ) {}

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->access->metadataWarehousesQuery($actor)->forTenant();

        return LocationMetadata::paginate($query, $filters, ['name', 'code', 'address'], 'name');
    }

    public function create(Request $request, array $data): Warehouse
    {
        return $this->writes->runForOperations($request, self::ADMINISTRATORS, self::MANAGE,
            function (Company $company, User $actor, Subscription $subscription) use ($data) {
                Gate::forUser($actor)->authorize('create', Warehouse::class);
                $this->capacity->requireWarehouseSeat($subscription);
                $warehouse = (new Warehouse)->forceFill(['company_id' => $company->id]);
                LocationMetadata::save($warehouse, $data);

                return $warehouse;
            });
    }

    public function update(Request $request, Warehouse $warehouse, array $data): Warehouse
    {
        return $this->writes->runForOperations($request, self::MAINTAINERS, self::MANAGE,
            function (Company $company, User $actor) use ($warehouse, $data) {
                $current = $this->lock($actor, $warehouse);
                LocationMetadata::save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Warehouse $warehouse, bool $active): Warehouse
    {
        return $this->writes->runForOperations($request, self::ADMINISTRATORS, self::MANAGE,
            function (Company $company, User $actor, Subscription $subscription) use ($warehouse, $active) {
                $current = $this->lock($actor, $warehouse);
                if ($current->is_active === $active) {
                    return $current;
                }

                if ($active) {
                    $this->capacity->requireWarehouseSeat($subscription);
                } else {
                    $this->dependencies->requireDeactivatable($current);
                }
                $current->forceFill(['is_active' => $active])->save();

                return $current;
            });
    }

    public function lock(User $actor, Warehouse $warehouse): Warehouse
    {
        $current = Warehouse::query()->forTenant()->lockForUpdate()->findOrFail($warehouse->id);
        $this->access->authorizeMetadata($actor, $current);

        return $current;
    }
}
