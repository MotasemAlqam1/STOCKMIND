<?php

namespace App\Http\Resources\Company;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class EmployeePermissionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, [
            'employee_id', 'role', 'is_active', 'role_defaults', 'role_ceiling', 'overrides', 'effective_permissions',
        ]);
    }
}
