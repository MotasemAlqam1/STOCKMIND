<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Services\Company\OperationalWrite;
use App\Support\Platform\Conflict;
use App\Support\Platform\PlatformList;
use App\Support\UniqueKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CategoryService
{
    private const MANAGE = 'company.categories.manage';

    public function __construct(private readonly OperationalWrite $writes) {}

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->visibleTo($actor);
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name']);
        }
        PlatformList::filters($query, $filters, ['is_active']);

        return PlatformList::paginate($query, $filters + ['sort' => 'name', 'direction' => 'asc']);
    }

    public function visibleTo(User $actor, ?Builder $query = null): Builder
    {
        return ($query ?? Category::query())->forTenant()->when($actor->role !== UserRole::CompanyAdmin,
            fn (Builder $query) => $query->where('is_active', true));
    }

    public function get(User $actor, Category $category): Category
    {
        return $this->visibleTo($actor)->findOrFail($category->id);
    }

    public function create(Request $request, array $data): Category
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
            function (Company $company) use ($data) {
                $category = (new Category)->forceFill(['company_id' => $company->id]);
                $this->save($category, $data);

                return $category;
            });
    }

    public function update(Request $request, Category $category, array $data): Category
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
            function () use ($category, $data) {
                $current = Category::query()->forTenant()->lockForUpdate()->findOrFail($category->id);
                $this->save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Category $category, bool $active): Category
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
            function () use ($category, $active) {
                $current = Category::query()->forTenant()->lockForUpdate()->findOrFail($category->id);
                if ($current->is_active === $active) {
                    return $current;
                }
                if (! $active && $current->parts()->forTenant()->where('is_active', true)->exists()) {
                    throw new Conflict('category_has_active_parts', 'Deactivate the active parts in this category first.');
                }
                $current->forceFill(['is_active' => $active])->save();

                return $current;
            });
    }

    public function requireActive(Category $category): void
    {
        if (! $category->is_active) {
            throw new Conflict('category_inactive', 'An active category is required.');
        }
    }

    private function save(Category $category, array $data): void
    {
        try {
            $category->fill($data)->save();
        } catch (UniqueConstraintViolationException $error) {
            if (UniqueKey::matches($error, 'categories_company_id_name_unique', 'categories.company_id, categories.name')) {
                throw new Conflict('category_name_taken', 'This category name is already in use.');
            }

            throw $error;
        }
    }
}
