<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Services\Platform\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(PlatformQuery $request, DashboardService $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->data($request->validated())]);
    }
}
