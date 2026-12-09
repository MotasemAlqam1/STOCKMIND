<?php

namespace App\Http\Controllers\Api\Company;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{ProcurementQuery, PurchaseOrderMutation};
use App\Http\Resources\Company\PurchaseOrderResource;
use App\Services\Company\Procurement\{ProcurementReadService, PurchaseOrderService};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly ProcurementReadService $reads,
        private readonly PurchaseOrderService $writes,
    ) {}

    public function index(ProcurementQuery $request): AnonymousResourceCollection
    {
        return PurchaseOrderResource::collection($this->reads->orders($request->user(), $request->validated()));
    }

    public function show(ProcurementQuery $request, string $order): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->reads->order($request->user(), ProcurementQuery::orderId($order)));
    }

    public function store(PurchaseOrderMutation $request): JsonResponse
    {
        $order = $this->writes->create($request, $request->validated());

        return (new PurchaseOrderResource($order))->response()->setStatusCode(201)
            ->header('Location', route('company.purchasing.orders.show', ['order' => $order->id]));
    }

    public function update(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->writes->update($request, ProcurementQuery::orderId($order), $request->validated()));
    }

    public function submit(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return $this->transition($request, $order, PurchaseOrderStatus::PendingApproval);
    }

    public function approve(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return $this->transition($request, $order, PurchaseOrderStatus::Approved);
    }

    public function reject(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return $this->transition($request, $order, PurchaseOrderStatus::Rejected);
    }

    public function markOrdered(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return $this->transition($request, $order, PurchaseOrderStatus::Ordered);
    }

    public function cancel(PurchaseOrderMutation $request, string $order): PurchaseOrderResource
    {
        return $this->transition($request, $order, PurchaseOrderStatus::Cancelled);
    }

    private function transition(PurchaseOrderMutation $request, string $order, PurchaseOrderStatus $target): PurchaseOrderResource
    {
        return new PurchaseOrderResource($this->writes->transition(
            $request, ProcurementQuery::orderId($order), $target, $request->validated(),
        ));
    }
}
