<?php

namespace App\Http\Resources\Platform;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlatformUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'name', 'email', 'phone', 'avatar', 'role', 'is_active', 'must_change_password']),
            'company' => $this->whenLoaded('company', fn () => $this->company->only('id', 'name', 'status')),
            'created_at' => $this->created_at?->toISOString(),
            'email_verified_at' => $this->email_verified_at?->toISOString(),
        ];
    }
}
