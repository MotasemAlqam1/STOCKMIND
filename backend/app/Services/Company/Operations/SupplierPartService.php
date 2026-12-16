<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\{Category, Company, Part, Supplier, SupplierPart, User};
use App\Services\Company\OperationalWrite;
use App\Support\Platform\{Conflict, PlatformList};
use App\Support\UniqueKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

class SupplierPartService
{
    private const PERMISSIONS = [SupplierService::MANAGE, 'company.parts.view'];

    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly PartService $parts,
        private readonly CategoryService $categories,
    ) {}

    public function paginate(User $actor, Supplier $supplier, array $filters): LengthAwarePaginator
    {
        $query = SupplierPart::query()->forTenant()->where('supplier_id', $supplier->id);
        if (isset($filters['search'])) {
            $query->whereHas('part', fn (Builder $parts) =>
                PlatformList::search($this->parts->visibleTo($actor, $parts), $filters['search'], ['name', 'name_ar', 'sku']));
        }

        return $this->page($query, $filters);
    }

    public function paginateForPart(User $actor, Part $part, array $filters): LengthAwarePaginator
    {
        $part = $this->parts->get($actor, $part);
        $query = SupplierPart::query()->forTenant()->where('part_id', $part->id);
        if (isset($filters['search'])) {
            $query->whereHas('supplier', fn (Builder $suppliers) =>
                PlatformList::search($suppliers->forTenant(), $filters['search'], ['name', 'code']));
        }

        return $this->page($query, $filters);
    }

    public function get(Supplier $supplier, Part $part): SupplierPart
    {
        return $this->pair($supplier, $part)->with($this->relations())->firstOrFail();
    }

    public function create(Request $request, Supplier $supplier, array $data): SupplierPart
    {
        return $this->writes->runForOperations($request, SupplierService::MANAGERS, self::PERMISSIONS,
            function (Company $company, User $actor) use ($supplier, $data) {
                [$category, $part, $currentSupplier] = $this->lockParents($supplier, $data['part_id']);
                if ($actor->role !== UserRole::CompanyAdmin) {
                    abort_unless($part->is_active && $category->is_active, 404);
                }
                $this->requireActiveParents($currentSupplier, $part, $category);
                $link = (new SupplierPart)->forceFill([
                    'company_id' => $company->id, 'supplier_id' => $currentSupplier->id, 'part_id' => $part->id,
                    ...Arr::only($data, ['unit_cost', 'lead_time_days', 'minimum_order_quantity']),
                ]);
                try {
                    $link->save();
                } catch (UniqueConstraintViolationException $error) {
                    if (UniqueKey::matches($error, 'supplier_parts_company_id_supplier_id_part_id_unique',
                        'supplier_parts.company_id, supplier_parts.supplier_id, supplier_parts.part_id')) {
                        throw new Conflict('supplier_part_exists', 'This supplier-part relationship already exists.');
                    }

                    throw $error;
                }

                return $link->load($this->relations());
            });
    }

    public function update(Request $request, Supplier $supplier, Part $part, array $data): SupplierPart
    {
        return $this->writes->runForOperations($request, SupplierService::MANAGERS, self::PERMISSIONS,
            function () use ($supplier, $part, $data) {
                [, $currentPart, $currentSupplier] = $this->lockParents($supplier, $part->id);
                $link = $this->pair($currentSupplier, $currentPart)->lockForUpdate()->firstOrFail();
                $link->forceFill(Arr::only($data, ['unit_cost', 'lead_time_days', 'minimum_order_quantity']))->save();

                return $link->load($this->relations());
            });
    }

    public function setActive(Request $request, Supplier $supplier, Part $part, bool $active): SupplierPart
    {
        return $this->writes->runForOperations($request, SupplierService::MANAGERS, self::PERMISSIONS,
            function () use ($supplier, $part, $active) {
                [$category, $currentPart, $currentSupplier] = $this->lockParents($supplier, $part->id);
                $link = $this->pair($currentSupplier, $currentPart)->lockForUpdate()->firstOrFail();
                if ($active) {
                    $this->requireActiveParents($currentSupplier, $currentPart, $category);
                }
                if ($link->is_active !== $active) {
                    $link->forceFill(['is_active' => $active])->save();
                }

                return $link->load($this->relations());
            });
    }

    /** @return array{Category, Part, Supplier} */
    private function lockParents(Supplier $supplier, int $partId): array
    {
        [$category, $part] = $this->parts->lockWithCategory($partId);
        $currentSupplier = Supplier::query()->forTenant()->lockForUpdate()->findOrFail($supplier->id);

        return [$category, $part, $currentSupplier];
    }

    private function requireActiveParents(Supplier $supplier, Part $part, Category $category): void
    {
        if (!$supplier->is_active) {
            throw new Conflict('supplier_inactive', 'An active supplier is required.');
        }
        if (!$part->is_active) {
            throw new Conflict('part_inactive', 'An active part is required.');
        }
        $this->categories->requireActive($category);
    }

    private function pair(Supplier $supplier, Part $part): Builder
    {
        return SupplierPart::query()->forTenant()->where('supplier_id', $supplier->id)->where('part_id', $part->id);
    }

    private function page(Builder $query, array $filters): LengthAwarePaginator
    {
        PlatformList::filters($query, $filters, ['is_active']);

        return PlatformList::paginate($query->with($this->relations()), $filters + ['sort' => 'id', 'direction' => 'asc']);
    }

    private function relations(): array
    {
        return [
            'company:id,currency',
            'supplier' => fn ($suppliers) => $suppliers->forTenant()->select('id', 'name', 'code', 'is_active'),
            'part' => fn ($parts) => $parts->forTenant()->select('id', 'category_id', 'name', 'name_ar', 'sku', 'is_active'),
            'part.category' => fn ($categories) => $categories->forTenant()->select('id', 'is_active'),
        ];
    }
}
