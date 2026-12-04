<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Requests\Platform\PlatformMutation;
use App\Enums\BillingCycle;
use App\Http\Resources\Platform\SubscriptionResource;
use App\Models\Subscription;
use App\Services\CompanyAccess;
use App\Services\Platform\{PaymentSummary, SubscriptionService};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubscriptionController extends Controller
{
    public function __construct(private readonly CompanyAccess $companies) {}

    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters($this->query(), $filters, ['company_id', 'plan_id', 'status', 'billing_cycle', 'activation_method']);
        if (isset($filters['search'])) {
            $query->whereHas('company', fn ($company) => PlatformList::search($company, $filters['search'], ['name', 'email']));
        }
        PlatformList::dates($query, $filters, 'expires_at');

        return SubscriptionResource::collection(PlatformList::paginate($query, $filters));
    }

    public function show(string $subscription, PaymentSummary $payments): SubscriptionResource
    {
        $record = $this->query()->findOrFail($subscription);

        return (new SubscriptionResource($record))->additional([
            'payments_by_currency' => $payments->byCurrency($record->payments()->getQuery()),
        ]);
    }

    public function store(PlatformMutation $request, SubscriptionService $service): JsonResponse
    {
        $record = $service->create($request->user(), $request->validated('company_id'), $request->validated('plan_id'),
            BillingCycle::from($request->validated('billing_cycle')));

        return $this->resource($record)->response()->setStatusCode(201);
    }

    public function activate(PlatformMutation $request, string $subscription, SubscriptionService $service): SubscriptionResource
    {
        return $this->resource($service->activate($request->user(), $subscription, $request->boolean('payment_confirmed')));
    }

    public function cancel(PlatformMutation $request, string $subscription, SubscriptionService $service): SubscriptionResource
    {
        return $this->resource($service->cancel($request->user(), $subscription));
    }

    public function renew(PlatformMutation $request, string $subscription, SubscriptionService $service): JsonResponse
    {
        $record = $service->renew($request->user(), $subscription, $request->validated('plan_id'),
            BillingCycle::from($request->validated('billing_cycle')));

        return $this->resource($record)->response()->setStatusCode(201);
    }

    private function query(): Builder
    {
        $healthy = $this->companies->healthySubscriptions(now())->select('subscriptions.id')->toBase();
        $window = DB::query()->fromSub($healthy, 'healthy')->whereColumn('healthy.id', 'subscriptions.id')->selectRaw('1');

        return Subscription::query()->addSelect(['operational_window' => $window])
            ->with('company:id,name,status', 'plan:id,name,is_active', 'activatedBy:id,name');
    }

    private function resource(Subscription $record): SubscriptionResource
    {
        return new SubscriptionResource($this->query()->findOrFail($record->id));
    }
}
