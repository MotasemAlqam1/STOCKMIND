<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Company;
use App\Models\Part;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Company\OperationalWrite;
use App\Services\SubscriptionCapacity;
use App\Support\Platform\Conflict;
use App\Support\Platform\PlatformList;
use App\Support\UniqueKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class PartService
{
    private const MANAGE = 'company.parts.manage';

    private const SKU_ATTEMPTS = 3;

    public function __construct(
        private readonly OperationalWrite $writes,
        private readonly CategoryService $categories,
        private readonly SubscriptionCapacity $capacity,
        private readonly LocationDependencies $dependencies,
        private readonly PartSku $sku,
    ) {}

    public function paginate(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->visibleTo($actor, Part::query());
        if ($actor->can('company.categories.view')) {
            $query->with(['category' => fn (BelongsTo $category) => $this->categories
                ->visibleTo($actor, $category->getQuery())->select(['id', 'name'])]);
        }
        if (isset($filters['category_id'])) {
            $this->categories->visibleTo($actor)->findOrFail($filters['category_id'], ['id']);
        }
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'name_ar', 'sku', 'oem_number', 'barcode', 'manufacturer', 'vehicle_make', 'vehicle_model']);
        }
        PlatformList::filters($query, $filters, ['category_id', 'is_active', 'sku', 'barcode', 'oem_number']);

        return PlatformList::paginate($query, $filters + ['sort' => 'name', 'direction' => 'asc']);
    }

    public function visibleTo(User $actor, Builder $query): Builder
    {
        $query->forTenant();
        if ($actor->role !== UserRole::CompanyAdmin) {
            $query->where('is_active', true)
                ->whereHas('category', fn (Builder $categories) => $categories->forTenant()->where('is_active', true));
        }

        return $query;
    }

    public function get(User $actor, Part $part): Part
    {
        return $this->visibleTo($actor, Part::query())->findOrFail($part->id);
    }

    public function create(Request $request, array $data): Part
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
                    function (Company $company, User $actor, Subscription $subscription) use ($data) {
                        $category = Category::query()->forTenant()->lockForUpdate()->findOrFail($data['category_id']);
                        $this->categories->requireActive($category);
                        $this->validateYears($data['year_from'] ?? null, $data['year_to'] ?? null);
                        $this->capacity->requirePartSeat($subscription);
                        $part = (new Part)->forceFill([
                            'company_id' => $company->id, 'category_id' => $category->id, 'sku' => $this->sku->generate(),
                        ]);
                        $this->save($part, $data);

                        return $part;
                    });
            } catch (UniqueConstraintViolationException $error) {
                if (! UniqueKey::matches($error, 'parts_company_id_sku_unique', 'parts.company_id, parts.sku')) {
                    throw $error;
                }
                if ($attempt === self::SKU_ATTEMPTS) {
                    throw new Conflict('part_sku_generation_conflict', 'A unique SKU could not be allocated. Try again.');
                }
            }
        }
    }

    public function update(Request $request, Part $part, array $data): Part
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
            function () use ($part, $data) {
                [$category, $current] = $this->lockWithCategory($part->id, $data['category_id'] ?? null);
                if ($current->is_active && $current->category_id !== $category->id) {
                    $this->categories->requireActive($category);
                }
                $years = array_replace($current->only(['year_from', 'year_to']), Arr::only($data, ['year_from', 'year_to']));
                $this->validateYears($years['year_from'], $years['year_to']);
                $current->forceFill(['category_id' => $category->id]);
                $this->save($current, $data);

                return $current;
            });
    }

    public function setActive(Request $request, Part $part, bool $active): Part
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], self::MANAGE,
            function (Company $company, User $actor, Subscription $subscription) use ($part, $active) {
                [$category, $current] = $this->lockWithCategory($part->id);
                if ($active) {
                    $this->categories->requireActive($category);
                }
                if ($current->is_active === $active) {
                    return $current;
                }
                if ($active) {
                    $this->capacity->requirePartSeat($subscription);
                } else {
                    $this->dependencies->requirePartDeactivatable($current);
                }
                $current->forceFill(['is_active' => $active])->save();

                return $current;
            });
    }

    /** @return array{Category, Part} */
    public function lockWithCategory(int $partId, ?int $targetCategoryId = null): array
    {
        // The writer holds the company lock before this lookup and all category locks precede the part lock.
        $currentCategoryId = Part::query()->forTenant()->findOrFail($partId, ['category_id'])->category_id;
        $targetCategoryId ??= $currentCategoryId;
        $categories = Category::query()->forTenant()->whereKey([$currentCategoryId, $targetCategoryId])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $target = $categories->get($targetCategoryId);
        abort_unless($target, 404);

        return [$target, Part::query()->forTenant()->lockForUpdate()->findOrFail($partId)];
    }

    private function validateYears(?int $from, ?int $to): void
    {
        if ($from !== null && $to !== null && $from > $to) {
            throw ValidationException::withMessages(['year_to' => 'The year to field must be greater than or equal to the year from field.']);
        }
    }

    private function save(Part $part, array $data): void
    {
        try {
            $part->fill(Arr::except($data, ['category_id']))->save();
        } catch (UniqueConstraintViolationException $error) {
            if (UniqueKey::matches($error, 'parts_company_id_barcode_unique', 'parts.company_id, parts.barcode')) {
                throw new Conflict('part_barcode_taken', 'This barcode is already in use.');
            }

            throw $error;
        }
    }
}
