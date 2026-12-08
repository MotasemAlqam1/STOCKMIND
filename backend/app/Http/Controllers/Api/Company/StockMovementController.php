<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{InventoryMutation, InventoryQuery};
use App\Http\Resources\Company\StockMovementResource;
use App\Models\StockMovement;
use App\Services\Company\Inventory\{InventoryReadService, InventoryWriteService};
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMovementController extends Controller
{
    public function __construct(
        private readonly InventoryReadService $reads,
        private readonly InventoryWriteService $writes,
        private readonly PermissionService $permissions,
    ) {}

    public function index(InventoryQuery $request): AnonymousResourceCollection
    {
        return StockMovementResource::collection($this->reads->movements($request->user(), $request->validated()));
    }

    public function show(InventoryQuery $request): StockMovementResource
    {
        return new StockMovementResource($this->reads->movement($request->user(), $request->detailId('movement')));
    }

    public function openingStock(InventoryMutation $request): JsonResponse
    {
        return $this->receiptResponse($request, ...$this->writes->openingStock($request, $request->validated()));
    }

    public function receipt(InventoryMutation $request): JsonResponse
    {
        return $this->receiptResponse($request, ...$this->writes->receipt($request, $request->validated()));
    }

    public function issue(InventoryMutation $request): JsonResponse
    {
        return $this->receiptResponse($request, ...$this->writes->issue($request, $request->validated()));
    }

    public function transfer(InventoryMutation $request): JsonResponse
    {
        return $this->receiptResponse($request, ...$this->writes->transfer($request, $request->validated()));
    }

    public function adjust(InventoryMutation $request): JsonResponse
    {
        return $this->receiptResponse($request, ...$this->writes->adjust($request, $request->validated()));
    }

    private function receiptResponse(Request $request, StockMovement $movement, bool $replay): JsonResponse
    {
        $response = (new StockMovementResource($movement))->response()->setStatusCode($replay ? 200 : 201);
        if ($this->permissions->allowsOperation($request->user(), 'company.inventory.view')
            && $this->reads->canSeeMovement($request->user(), $movement)) {
            $response->headers->set('Location', route('company.inventory.movements.show', ['movement' => $movement->id], absolute: false));
        }

        return $response;
    }
}
