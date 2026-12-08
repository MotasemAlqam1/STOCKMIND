<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\ShelfResource;
use App\Models\{Warehouse, WarehouseFloor, Shelf};
use App\Services\Company\Operations\ShelfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShelfController extends Controller
{
    public function __construct(private readonly ShelfService $shelves) {}

    public function index(CompanyQuery $request, Warehouse $warehouse, WarehouseFloor $floor): AnonymousResourceCollection
    {
        return ShelfResource::collection($this->shelves->paginate($request->user(), $floor, $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor): JsonResponse
    {
        $record = $this->shelves->create($request, $warehouse, $floor, $request->validated());

        return (new ShelfResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf): ShelfResource
    {
        return new ShelfResource($shelf);
    }

    public function update(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf): ShelfResource
    {
        return new ShelfResource($this->shelves->update($request, $warehouse, $floor, $shelf, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf): ShelfResource
    {
        return new ShelfResource($this->shelves->setActive($request, $warehouse, $floor, $shelf, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Warehouse $warehouse, WarehouseFloor $floor, Shelf $shelf): ShelfResource
    {
        return new ShelfResource($this->shelves->setActive($request, $warehouse, $floor, $shelf, false));
    }
}
