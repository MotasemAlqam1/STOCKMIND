<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\{Company, Supplier};
use App\Services\Company\OperationalWrite;
use App\Support\Platform\{Conflict, PlatformList};
use App\Support\UniqueKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class SupplierService
{
    public const MANAGERS = [UserRole::CompanyAdmin, UserRole::PurchasingOfficer];
    public const MANAGE = 'company.suppliers.manage';

    public function __construct(private readonly OperationalWrite $writes, private readonly LocationDependencies $dependencies) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Supplier::query()->forTenant();
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'code', 'contact_person']);
        }
        PlatformList::filters($query, $filters, ['is_active']);

        return PlatformList::paginate($query, $filters + ['sort' => 'name', 'direction' => 'asc']);
    }

    public function create(Request $request, array $data): Supplier
    {
        return $this->writes->runForOperations($request, self::MANAGERS, self::MANAGE,
            function (Company $company) use ($data) {
                $supplier = (new Supplier)->forceFill(['company_id' => $company->id]);
                $this->save($supplier, $data);

                return $supplier;
            });
    }

    public function update(Request $request, Supplier $supplier, array $data): Supplier
    {
        return $this->writes->runForOperations($request, self::MANAGERS, self::MANAGE,
            function () use ($supplier, $data) {
                $current = Supplier::query()->forTenant()->lockForUpdate()->findOrFail($supplier->id);
                $this->save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Supplier $supplier, bool $active): Supplier
    {
        return $this->writes->runForOperations($request, self::MANAGERS, self::MANAGE,
            function () use ($supplier, $active) {
                $current = Supplier::query()->forTenant()->lockForUpdate()->findOrFail($supplier->id);
                if ($current->is_active === $active) {
                    return $current;
                }
                if (!$active) {
                    $this->dependencies->requireSupplierDeactivatable($current);
                }
                $current->forceFill(['is_active' => $active])->save();

                return $current;
            });
    }

    private function save(Supplier $supplier, array $data): void
    {
        try {
            $supplier->fill($data)->save();
        } catch (UniqueConstraintViolationException $error) {
            if (UniqueKey::matches($error, 'suppliers_company_id_code_unique', 'suppliers.company_id, suppliers.code')) {
                throw new Conflict('supplier_code_taken', 'This supplier code is already in use.');
            }

            throw $error;
        }
    }
}
