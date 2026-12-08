<?php

namespace App\Http\Controllers\Api\Company;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\Company\EmployeeResource;
use App\Services\Company\EmployeeService;
use Illuminate\Http\{JsonResponse, Response};
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $employees) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return EmployeeResource::collection($this->employees->paginate($request->user(), $request->validated()));
    }

    public function store(CompanyMutation $request): JsonResponse
    {
        $employee = $this->employees->create($request, $request->validated());

        return (new EmployeeResource($employee))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, string $employee): EmployeeResource
    {
        $record = $this->employees->find($employee);
        Gate::forUser($request->user())->authorize('view', $record);

        return new EmployeeResource($record);
    }

    public function update(CompanyMutation $request, string $employee): EmployeeResource
    {
        return new EmployeeResource($this->employees->update($request, $employee, $request->validated()));
    }

    public function updateRole(CompanyMutation $request, string $employee): EmployeeResource
    {
        return new EmployeeResource($this->employees->changeRole($request, $employee, UserRole::from($request->validated('role'))));
    }

    public function activate(CompanyMutation $request, string $employee): EmployeeResource
    {
        return new EmployeeResource($this->employees->setActive($request, $employee, true));
    }

    public function deactivate(CompanyMutation $request, string $employee): EmployeeResource
    {
        return new EmployeeResource($this->employees->setActive($request, $employee, false));
    }

    public function resetPassword(CompanyMutation $request, string $employee): Response
    {
        $this->employees->resetPassword($request, $employee, $request->validated('password'));

        return response()->noContent();
    }
}
