<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\Company\EmployeePermissionsResource;
use App\Services\Company\EmployeePermissionService;
use Illuminate\Http\{JsonResponse, Response};

class PermissionController extends Controller
{
    public function __construct(private readonly EmployeePermissionService $permissions) {}

    public function index(CompanyQuery $request): JsonResponse
    {
        return response()->json(['data' => $this->permissions->catalog($request->user())]);
    }

    public function show(CompanyQuery $request, string $employee): EmployeePermissionsResource
    {
        return new EmployeePermissionsResource($this->permissions->show($request->user(), $employee));
    }

    public function update(CompanyMutation $request, string $employee): EmployeePermissionsResource
    {
        return new EmployeePermissionsResource($this->permissions->upsert($request, $employee, $request->validated('overrides')));
    }

    public function destroy(CompanyMutation $request, string $employee, string $permission): Response
    {
        $this->permissions->reset($request, $employee, $permission);

        return response()->noContent();
    }
}
