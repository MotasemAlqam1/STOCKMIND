<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\ProcurementQuery;
use App\Http\Requests\Company\ShipmentMutation;
use App\Http\Resources\Company\ReceivingOrderOptionResource;
use App\Http\Resources\Company\ShipmentConfirmationResource;
use App\Http\Resources\Company\ShipmentResource;
use App\Http\Resources\Company\ShipmentWorksheetResource;
use App\Services\Company\Procurement\ShipmentConfirmationService;
use App\Services\Company\Procurement\ShipmentReadService;
use App\Services\Company\Procurement\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShipmentController extends Controller
{
    public function __construct(
        private readonly ShipmentReadService $reads,
        private readonly ShipmentService $writes,
        private readonly ShipmentConfirmationService $confirmations,
    ) {}

    public function index(ProcurementQuery $request): AnonymousResourceCollection
    {
        return ShipmentResource::collection($this->reads->shipments($request->user(), $request->validated()));
    }

    public function orderOptions(ProcurementQuery $request): AnonymousResourceCollection
    {
        return ReceivingOrderOptionResource::collection($this->reads->receivableOrders($request->user(), $request->validated()));
    }

    public function show(ProcurementQuery $request, string $shipment): ShipmentResource
    {
        return new ShipmentResource($this->reads->shipment($request->user(), ProcurementQuery::orderId($shipment)));
    }

    public function worksheet(ProcurementQuery $request, string $shipment): JsonResponse
    {
        $worksheet = $this->reads->worksheet($request->user(), ProcurementQuery::orderId($shipment));

        return (new ShipmentWorksheetResource($worksheet))->response()->header('Cache-Control', 'private, no-store');
    }

    public function store(ShipmentMutation $request): JsonResponse
    {
        $shipment = $this->writes->create($request, $request->validated());

        return (new ShipmentResource($shipment))->response()->setStatusCode(201)
            ->header('Location', route('company.purchasing.shipments.show', ['shipment' => $shipment->id]));
    }

    public function update(ShipmentMutation $request, string $shipment): ShipmentResource
    {
        return new ShipmentResource($this->writes->update($request, ProcurementQuery::orderId($shipment), $request->validated()));
    }

    public function inspect(ShipmentMutation $request, string $shipment): ShipmentResource
    {
        return new ShipmentResource($this->writes->inspect($request, ProcurementQuery::orderId($shipment), $request->validated()));
    }

    public function allocate(ShipmentMutation $request, string $shipment): ShipmentResource
    {
        return new ShipmentResource($this->writes->allocate($request, ProcurementQuery::orderId($shipment), $request->validated()));
    }

    public function cancel(ShipmentMutation $request, string $shipment): ShipmentResource
    {
        return new ShipmentResource($this->writes->cancel($request, ProcurementQuery::orderId($shipment), $request->validated()));
    }

    public function confirm(ShipmentMutation $request, string $shipment): ShipmentConfirmationResource
    {
        [$confirmed, $replayed] = $this->confirmations->confirm($request, ProcurementQuery::orderId($shipment), $request->validated('revision'));

        return (new ShipmentConfirmationResource($confirmed))->additional(['meta' => ['replayed' => $replayed]]);
    }
}
