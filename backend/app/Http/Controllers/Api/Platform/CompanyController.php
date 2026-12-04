<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Requests\Platform\PlatformMutation;
use App\Enums\UserRole;
use App\Http\Resources\Platform\{CompanyResource, PlatformUserResource, SubscriptionResource};
use App\Models\Company;
use App\Services\CompanyAccess;
use App\Services\Platform\{CompanyManagementService, PaymentSummary};
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters(Company::query(), $filters, ['status'])->with('approvedBy:id,name');
        if (isset($filters['search'])) {
            PlatformList::search($query, $filters['search'], ['name', 'email', 'phone']);
        }
        PlatformList::dates($query, $filters, 'created_at');

        if (isset($filters['plan_id']) || isset($filters['subscription_status'])) {
            $query->whereHas('subscriptions', function ($subscriptions) use ($filters) {
                if (isset($filters['plan_id'])) {
                    $subscriptions->where('plan_id', $filters['plan_id']);
                }
                if (isset($filters['subscription_status'])) {
                    $subscriptions->where('status', $filters['subscription_status']);
                }
            });
        }

        return CompanyResource::collection(PlatformList::paginate($query, $filters));
    }

    public function show(PlatformQuery $request, string $company, CompanyAccess $access, PaymentSummary $payments): CompanyResource
    {
        $record = Company::query()->with('approvedBy:id,name')->withCount(['warehouses', 'parts',
            'users as employees_count' => fn ($query) => $query->whereIn('role', [
                UserRole::WarehouseManager->value, UserRole::WarehouseEmployee->value, UserRole::PurchasingOfficer->value,
            ]),
        ])->findOrFail($company);
        Gate::authorize('view', $record);
        $current = $access->activeSubscription($record->id);
        $current?->setAttribute('operational_window', true);
        $administrators = $record->users()->where('role', UserRole::CompanyAdmin->value)->orderBy('id')
            ->paginate(15, ['*'], 'administrators_page', $request->validated('administrators_page', 1));

        return (new CompanyResource($record))->additional([
            'details' => [
                'administrators' => PlatformUserResource::collection($administrators->getCollection()),
                'administrators_pagination' => ['page' => $administrators->currentPage(), 'last_page' => $administrators->lastPage(), 'total' => $administrators->total()],
                ...$record->only(['employees_count', 'warehouses_count', 'parts_count']),
                'current_subscription' => $current ? new SubscriptionResource($current->load('plan:id,name,is_active')) : null,
                'subscription_history' => $record->subscriptions()->select('status')->selectRaw('COUNT(*) AS total')
                    ->groupBy('status')->toBase()->pluck('total', 'status')->map(fn ($total) => (int) $total),
                'payments_by_currency' => $payments->byCurrency($record->payments()->getQuery()),
            ],
        ]);
    }

    public function approve(PlatformMutation $request, string $company, CompanyManagementService $service): CompanyResource
    {
        return new CompanyResource($service->transition($request->user(), $company, 'approve'));
    }

    public function reject(PlatformMutation $request, string $company, CompanyManagementService $service): CompanyResource
    {
        return new CompanyResource($service->transition($request->user(), $company, 'reject', $request->validated('reason')));
    }

    public function suspend(PlatformMutation $request, string $company, CompanyManagementService $service): CompanyResource
    {
        return new CompanyResource($service->transition($request->user(), $company, 'suspend', $request->validated('reason')));
    }

    public function reactivate(PlatformMutation $request, string $company, CompanyManagementService $service): CompanyResource
    {
        return new CompanyResource($service->transition($request->user(), $company, 'reactivate'));
    }
}
