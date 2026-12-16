<?php

namespace App\Http\Resources\Company;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierPartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $supplier = $this->supplier;
        $part = $this->part;
        $activeCatalogPart = $part?->is_active && $part->category?->is_active;
        $showPart = $activeCatalogPart || $request->user()->role === UserRole::CompanyAdmin;

        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'part_id' => $this->part_id,
            'unit_cost' => $this->unit_cost,
            'currency' => $this->company->currency,
            'lead_time_days' => $this->lead_time_days,
            'minimum_order_quantity' => $this->minimum_order_quantity,
            'is_active' => $this->is_active,
            'is_procurement_eligible' => $this->is_active && $supplier?->is_active && $activeCatalogPart,
            'supplier' => $supplier?->only(['id', 'name', 'code', 'is_active']),
            'part' => $showPart ? $part?->only(['id', 'name', 'name_ar', 'sku', 'is_active']) : null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
