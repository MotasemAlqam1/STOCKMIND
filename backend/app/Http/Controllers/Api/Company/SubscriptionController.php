<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Http\Resources\Company\CompanySubscriptionResource;
use App\Models\Subscription;
use App\Services\Company\{BillingService, PlanUsageService};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubscriptionController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    public function current(CompanyQuery $request): CompanySubscriptionResource|JsonResponse
    {
        $subscription = $this->billing->currentSubscription($this->billing->ownCompany($request->user()));

        return $subscription ? new CompanySubscriptionResource($subscription) : response()->json(['data' => null]);
    }

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return CompanySubscriptionResource::collection($this->billing->subscriptions($request->user(), $request->validated()));
    }

    public function show(CompanyQuery $request, Subscription $subscription): CompanySubscriptionResource
    {
        return new CompanySubscriptionResource($this->billing->subscription($request->user(), $subscription));
    }

    public function usage(CompanyQuery $request, PlanUsageService $usage): JsonResponse
    {
        $subscription = $this->billing->currentSubscription($this->billing->ownCompany($request->user()));

        return response()->json(['data' => $usage->data($subscription)]);
    }
}
