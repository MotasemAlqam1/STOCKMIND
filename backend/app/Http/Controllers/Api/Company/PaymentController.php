<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyQuery;
use App\Http\Resources\Company\CompanyPaymentResource;
use App\Models\Payment;
use App\Services\Company\BillingService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return CompanyPaymentResource::collection($this->billing->payments($request->user(), $request->validated()));
    }

    public function show(CompanyQuery $request, Payment $payment): CompanyPaymentResource
    {
        return new CompanyPaymentResource($this->billing->payment($request->user(), $payment));
    }
}
