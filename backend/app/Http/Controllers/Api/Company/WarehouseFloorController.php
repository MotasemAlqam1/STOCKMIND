<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\WarehouseFloorResource;
use App\Models\{Warehouse, WarehouseFloor};
use App\Services\Company\Operations\WarehouseFloorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseFloorController extends Controller
{
    public function __construct(private readonly WarehouseFloorService $floors) {}

    public function index(CompanyQuery $request, Warehouse $warehouse): AnonymousResourceCollection
    {
        return WarehouseFloorResource::collection($this->floors->paginate($request->user(), $warehouse, $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request, Warehouse $warehouse): JsonResponse
    {
        $record = $this->floors->create($request, $warehouse, $request->validated());

        return (new WarehouseFloorResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Warehouse $warehouse, WarehouseFloor $floor): WarehouseFloorResource
    {
        return new WarehouseFloorResource($floor);
    }

    public function update(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor): WarehouseFloorResource
    {
        return new WarehouseFloorResource($this->floors->update($request, $warehouse, $floor, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor): WarehouseFloorResource
    {
        return new WarehouseFloorResource($this->floors->setActive($request, $warehouse, $floor, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor): WarehouseFloorResource
    {
        return new WarehouseFloorResource($this->floors->setActive($request, $warehouse, $floor, false));
    }
}
