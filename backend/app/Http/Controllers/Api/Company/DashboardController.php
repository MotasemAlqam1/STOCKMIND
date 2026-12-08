<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Services\Company\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(CompanyQuery $request, DashboardService $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->data($request->user())]);
    }
}
