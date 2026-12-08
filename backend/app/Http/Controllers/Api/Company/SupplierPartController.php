<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\SupplierPartResource;
use App\Models\{Part, Supplier};
use App\Services\Company\Operations\SupplierPartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierPartController extends Controller
{
    public function __construct(private readonly SupplierPartService $links) {}

    public function index(CompanyQuery $request, Supplier $supplier): AnonymousResourceCollection
    {
        return SupplierPartResource::collection($this->links->paginate($request->user(), $supplier, $request->validated()));
    }

    public function suppliers(CompanyQuery $request, Part $part): AnonymousResourceCollection
    {
        return SupplierPartResource::collection($this->links->paginateForPart($request->user(), $part, $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request, Supplier $supplier): JsonResponse
    {
        $link = $this->links->create($request, $supplier, $request->validated());

        return (new SupplierPartResource($link))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Supplier $supplier, Part $part): SupplierPartResource
    {
        return new SupplierPartResource($this->links->get($supplier, $part));
    }

    public function update(WarehouseCatalogMutation $request, Supplier $supplier, Part $part): SupplierPartResource
    {
        return new SupplierPartResource($this->links->update($request, $supplier, $part, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Supplier $supplier, Part $part): SupplierPartResource
    {
        return new SupplierPartResource($this->links->setActive($request, $supplier, $part, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Supplier $supplier, Part $part): SupplierPartResource
    {
        return new SupplierPartResource($this->links->setActive($request, $supplier, $part, false));
    }
}
