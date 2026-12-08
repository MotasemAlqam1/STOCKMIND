<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\InventoryQuery;
use App\Http\Resources\Company\InventoryResource;
use App\Services\Company\Inventory\InventoryReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryReadService $inventory) {}

    public function index(InventoryQuery $request): AnonymousResourceCollection
    {
        return InventoryResource::collection($this->inventory->balances($request->user(), $request->validated()));
    }

    public function summary(InventoryQuery $request): JsonResponse
    {
        return response()->json(['data' => $this->inventory->summary($request->user(), $request->validated())]);
    }

    public function show(InventoryQuery $request): InventoryResource
    {
        return new InventoryResource($this->inventory->balance($request->user(), $request->detailId('inventory')));
    }
}
