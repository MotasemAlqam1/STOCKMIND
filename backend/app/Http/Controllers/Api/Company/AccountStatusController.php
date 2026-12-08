<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Services\Company\AccountStatusService;
use Illuminate\Http\JsonResponse;

class AccountStatusController extends Controller
{
    public function show(CompanyQuery $request, AccountStatusService $status): JsonResponse
    {
        return response()->json(['data' => $status->data($request->user())]);
    }
}
