<?php

namespace App\Http\Resources\Platform;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'name', 'description', 'monthly_price', 'annual_price', 'currency',
                'warehouse_limit', 'employee_limit', 'part_limit', 'has_forecasting', 'has_ai_chatbot', 'is_active']),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
