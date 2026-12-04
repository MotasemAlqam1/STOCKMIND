<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformQuery;
use App\Support\Platform\PlatformList;
use App\Http\Resources\Platform\PaymentResource;
use App\Models\Payment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function index(PlatformQuery $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = PlatformList::filters(Payment::query()->with('company:id,name,status', 'subscription:id,status,billing_cycle'),
            $filters, ['company_id', 'subscription_id', 'provider', 'status', 'currency']);
        PlatformList::dates($query, $filters, 'created_at');

        return PaymentResource::collection(PlatformList::paginate($query, $filters));
    }

    public function show(string $payment): PaymentResource
    {
        return new PaymentResource(Payment::query()->with('company:id,name,status', 'subscription:id,status,billing_cycle',
            'recordedBy:id,name')->findOrFail($payment));
    }
}
