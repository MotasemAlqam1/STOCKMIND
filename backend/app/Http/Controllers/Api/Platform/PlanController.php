<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Requests\Platform\PlatformMutation;
use App\Http\Resources\Platform\PlanResource;
use App\Models\Plan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PlanController extends Controller
{
    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters(Plan::query(), $filters, ['is_active', 'currency']);
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name']);
        }

        return PlanResource::collection(PlatformList::paginate($query, $filters));
    }

    public function show(string $plan): PlanResource
    {
        return new PlanResource(Plan::query()->findOrFail($plan));
    }

    public function store(PlatformMutation $request): JsonResponse
    {
        return $this->save(new Plan, $request)->response()->setStatusCode(201);
    }

    public function update(PlatformMutation $request, string $plan): PlanResource
    {
        return $this->save(Plan::query()->findOrFail($plan), $request);
    }

    public function activate(PlatformMutation $request, string $plan): PlanResource
    {
        return $this->setActive($plan, true);
    }

    public function deactivate(PlatformMutation $request, string $plan): PlanResource
    {
        return $this->setActive($plan, false);
    }

    private function setActive(string $id, bool $active): PlanResource
    {
        Gate::authorize('platform.plans.manage');
        $plan = Plan::query()->findOrFail($id);
        $plan->is_active = $active;
        $plan->save();

        return new PlanResource($plan);
    }

    private function save(Plan $plan, PlatformMutation $request): PlanResource
    {
        Gate::authorize('platform.plans.manage');
        try {
            $plan->fill($request->validated())->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'The plan name has already been taken.']);
        }

        return new PlanResource($plan->refresh());
    }
}
