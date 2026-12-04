<?php

namespace App\Http\Resources\Platform;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'company_id', 'subscription_id', 'amount', 'currency', 'provider', 'status', 'refunded_amount']),
            'company' => $this->whenLoaded('company', fn () => $this->company->only('id', 'name', 'status')),
            'subscription' => $this->whenLoaded('subscription', fn () => $this->subscription->only('id', 'status', 'billing_cycle')),
            'recorded_by' => $this->whenLoaded('recordedBy', fn () => $this->recordedBy->only('id', 'name')),
            'created_at' => $this->created_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
        ];
    }
}
