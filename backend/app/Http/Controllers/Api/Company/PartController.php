<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\PartResource;
use App\Models\Part;
use App\Services\Company\Operations\PartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartController extends Controller
{
    public function __construct(private readonly PartService $parts) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return PartResource::collection($this->parts->paginate($request->user(), $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request): JsonResponse
    {
        $record = $this->parts->create($request, $request->validated());

        return (new PartResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Part $part): PartResource
    {
        return new PartResource($this->parts->get($request->user(), $part));
    }

    public function update(WarehouseCatalogMutation $request, Part $part): PartResource
    {
        return new PartResource($this->parts->update($request, $part, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Part $part): PartResource
    {
        return new PartResource($this->parts->setActive($request, $part, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Part $part): PartResource
    {
        return new PartResource($this->parts->setActive($request, $part, false));
    }
}
