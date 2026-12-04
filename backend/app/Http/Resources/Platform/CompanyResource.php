<?php

namespace App\Http\Resources\Platform;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'name', 'email', 'phone', 'address', 'logo', 'currency', 'status', 'rejection_reason']),
            'created_at' => $this->created_at?->toISOString(),
            'approved_at' => $this->approved_at?->toISOString(),
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy->only('id', 'name')),
        ];
    }
}
