<?php

namespace App\Http\Resources\Platform;

use App\Enums\UserRole;
use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $intelligence = $this->type === InventoryIntelligenceAlertService::TYPE;
        $administrative = in_array($request->user()?->role, [UserRole::SuperAdmin, UserRole::CompanyAdmin], true);

        return [
            ...$this->only(['id', 'type', 'title', 'message']),
            'data' => $intelligence || ! $administrative ? [] : array_intersect_key(array_filter((array) $this->data, 'is_scalar'), array_flip(['company_id', 'subscription_id', 'status'])),
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            ...($intelligence ? [
                'resolved' => $this->resolved_at !== null,
                'resolved_at' => $this->resolved_at?->toISOString(),
            ] : []),
        ];
    }
}
