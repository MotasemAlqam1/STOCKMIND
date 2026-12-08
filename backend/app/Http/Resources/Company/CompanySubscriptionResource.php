<?php

namespace App\Http\Resources\Company;

use App\Services\{CompanyAccess, EmployeeCapacity};
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanySubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $snapshot = is_array($this->plan_snapshot) ? $this->plan_snapshot : [];
        $purchased = [];
        foreach (['warehouse_limit', 'employee_limit', 'part_limit'] as $key) {
            [$state, $limit] = EmployeeCapacity::limit($snapshot, $key);
            if ($state !== 'unknown') {
                $purchased[$key] = $limit;
            }
        }
        foreach (['has_forecasting', 'has_ai_chatbot'] as $key) {
            if (is_bool($snapshot[$key] ?? null)) {
                $purchased[$key] = $snapshot[$key];
            }
        }
        foreach (['name', 'currency'] as $key) {
            if (is_string($snapshot[$key] ?? null)) {
                $purchased[$key] = $snapshot[$key];
            }
        }
        foreach (['monthly_price', 'annual_price'] as $key) {
            $value = $snapshot[$key] ?? null;
            if ((is_string($value) || is_int($value) || is_float($value)) && preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', (string) $value)) {
                $purchased[$key] = (string) BigDecimal::of((string) $value)->toScale(2);
            }
        }
        if (array_key_exists('annual_price', $snapshot) && $snapshot['annual_price'] === null) {
            $purchased['annual_price'] = null;
        }

        $status = $this->getRawOriginal('status');

        return [
            ...$this->only(['id', 'plan_id', 'price', 'currency', 'effective_status']),
            'billing_cycle' => $this->getRawOriginal('billing_cycle'),
            'activation_method' => $this->getRawOriginal('activation_method'),
            'status' => in_array($status, ['active', 'cancelled', 'expired', 'pending'], true) ? $status : 'invalid',
            'starts_at' => CompanyAccess::date($this->getRawOriginal('starts_at'))?->toISOString(),
            'expires_at' => CompanyAccess::date($this->getRawOriginal('expires_at'))?->toISOString(),
            'cancelled_at' => CompanyAccess::date($this->getRawOriginal('cancelled_at'))?->toISOString(),
            'created_at' => CompanyAccess::date($this->getRawOriginal('created_at'))?->toISOString(),
            'plan_snapshot' => (object) $purchased,
        ];
    }
}
