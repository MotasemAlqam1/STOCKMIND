<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\SupplierResource;
use App\Models\Supplier;
use App\Services\Company\Operations\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function __construct(private readonly SupplierService $suppliers) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return SupplierResource::collection($this->suppliers->paginate($request->validated()));
    }

    public function store(WarehouseCatalogMutation $request): JsonResponse
    {
        $record = $this->suppliers->create($request, $request->validated());

        return (new SupplierResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Supplier $supplier): SupplierResource
    {
        return new SupplierResource($supplier);
    }

    public function update(WarehouseCatalogMutation $request, Supplier $supplier): SupplierResource
    {
        return new SupplierResource($this->suppliers->update($request, $supplier, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Supplier $supplier): SupplierResource
    {
        return new SupplierResource($this->suppliers->setActive($request, $supplier, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Supplier $supplier): SupplierResource
    {
        return new SupplierResource($this->suppliers->setActive($request, $supplier, false));
    }
}
