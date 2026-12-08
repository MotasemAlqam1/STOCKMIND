<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\WarehouseResource;
use App\Models\Warehouse;
use App\Services\Company\Operations\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseController extends Controller
{
    public function __construct(private readonly WarehouseService $warehouses) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return WarehouseResource::collection($this->warehouses->paginate($request->user(), $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request): JsonResponse
    {
        $record = $this->warehouses->create($request, $request->validated());

        return (new WarehouseResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($warehouse);
    }

    public function update(WarehouseCatalogMutation $request, Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->warehouses->update($request, $warehouse, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->warehouses->setActive($request, $warehouse, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Warehouse $warehouse): WarehouseResource
    {
        return new WarehouseResource($this->warehouses->setActive($request, $warehouse, false));
    }
}
