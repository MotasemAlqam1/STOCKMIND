<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{IntelligenceQuery, ReplenishmentSettingsRequest};
use App\Services\Company\Intelligence\ReplenishmentSettingsService;
use Illuminate\Http\JsonResponse;

class ReplenishmentSettingsController extends Controller
{
    public function __construct(private readonly ReplenishmentSettingsService $settings) {}

    public function show(IntelligenceQuery $request): JsonResponse
    {
        return response()->json(['data' => $this->settings->show(
            $request->user(), IntelligenceQuery::pathId($request, 'warehouse'), IntelligenceQuery::pathId($request, 'part'),
        )]);
    }

    public function update(ReplenishmentSettingsRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->settings->replace(
            $request, IntelligenceQuery::pathId($request, 'warehouse'), IntelligenceQuery::pathId($request, 'part'), $request->validated(),
        )]);
    }
}
