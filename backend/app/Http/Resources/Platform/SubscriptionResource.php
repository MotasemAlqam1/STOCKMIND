<?php

namespace App\Http\Resources\Platform;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'company_id', 'plan_id', 'price', 'currency', 'billing_cycle', 'status', 'activation_method']),
            'effective_status' => $this->cancelled_at ? 'cancelled' : match ($this->getRawOriginal('status')) {
                'active' => match (true) {
                    $this->expires_at?->lte(now()) ?? false => 'expired',
                    !$this->starts_at || !$this->expires_at => 'invalid',
                    $this->starts_at->isFuture() => 'scheduled',
                    default => (bool) $this->getAttribute('operational_window') ? 'active' : 'invalid',
                },
                default => $this->getRawOriginal('status'),
            },
            'plan_snapshot' => array_intersect_key(array_filter((array) $this->plan_snapshot,
                fn ($value) => $value === null || is_scalar($value)), array_flip([
                'name', 'monthly_price', 'annual_price', 'currency', 'warehouse_limit', 'employee_limit',
                'part_limit', 'has_forecasting', 'has_ai_chatbot',
            ])),
            'company' => $this->whenLoaded('company', fn () => $this->company->only('id', 'name', 'status')),
            'plan' => $this->whenLoaded('plan', fn () => $this->plan->only('id', 'name', 'is_active')),
            'activated_by' => $this->whenLoaded('activatedBy', fn () => $this->activatedBy->only('id', 'name')),
            'created_at' => $this->created_at?->toISOString(),
            'starts_at' => $this->starts_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
        ];
    }
}
