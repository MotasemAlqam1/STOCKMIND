<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\Company\WarehouseOptionResource;
use App\Services\Company\WarehouseAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseAssignmentController extends Controller
{
    public function __construct(private readonly WarehouseAssignmentService $assignments) {}

    public function options(CompanyQuery $request): AnonymousResourceCollection
    {
        return WarehouseOptionResource::collection($this->assignments->options($request->user(), $request->validated()));
    }

    public function show(CompanyQuery $request, string $employee): JsonResponse
    {
        return $this->assignmentResponse($this->assignments->show($request->user(), $employee));
    }

    public function update(CompanyMutation $request, string $employee): JsonResponse
    {
        return $this->assignmentResponse($this->assignments->replace($request, $employee, $request->validated('warehouse_ids')));
    }

    private function assignmentResponse(array $data): JsonResponse
    {
        return response()->json(['data' => [
            'employee_id' => $data['employee_id'], 'warehouses' => WarehouseOptionResource::collection($data['warehouses']),
        ]]);
    }
}
