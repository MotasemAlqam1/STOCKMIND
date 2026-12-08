<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Services\EmployeeCapacity;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function index(CompanyQuery $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn (string $role) => [
            'key' => $role, 'default_permissions' => config('permissions.defaults.'.$role),
        ], EmployeeCapacity::roles())]);
    }
}
