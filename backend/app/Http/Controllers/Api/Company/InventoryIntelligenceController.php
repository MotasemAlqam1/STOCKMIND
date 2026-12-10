<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\IntelligenceQuery;
use App\Services\Company\Intelligence\{DemandAnalyticsService, DemandForecastService, PurchaseRecommendationService};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\{AnonymousResourceCollection, JsonResource};

class InventoryIntelligenceController extends Controller
{
    public function __construct(private readonly DemandAnalyticsService $analytics) {}

    public function overview(IntelligenceQuery $request): AnonymousResourceCollection
    {
        return JsonResource::collection($this->analytics->overview(
            $request->user(), IntelligenceQuery::pathId($request, 'warehouse'), $request->validated(),
        ));
    }

    public function demand(IntelligenceQuery $request): JsonResponse
    {
        return response()->json(['data' => $this->analytics->demand(
            $request->user(), IntelligenceQuery::pathId($request, 'warehouse'),
            IntelligenceQuery::pathId($request, 'part'), $request->validated(),
        )]);
    }

    public function forecast(IntelligenceQuery $request, DemandForecastService $forecasts): JsonResponse
    {
        return response()->json(['data' => $forecasts->forecast(
            $request->user(), IntelligenceQuery::pathId($request, 'warehouse'),
            IntelligenceQuery::pathId($request, 'part'), $request->validated(),
        )]);
    }

    public function recommendations(IntelligenceQuery $request, PurchaseRecommendationService $recommendations): JsonResponse
    {
        return response()->json(['data' => $recommendations->recommend(
            $request->user(), IntelligenceQuery::pathId($request, 'warehouse'),
            IntelligenceQuery::pathId($request, 'part'), $request->validated(),
        )]);
    }
}
