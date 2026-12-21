<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Services\Company\WorkspaceAccessService;
use Illuminate\Http\JsonResponse;

class WorkspaceAccessController extends Controller
{
    public function show(CompanyQuery $request, WorkspaceAccessService $access): JsonResponse
    {
        return response()->json(['data' => $access->data($request->user())])
            ->header('Cache-Control', 'private, no-store');
    }
}
