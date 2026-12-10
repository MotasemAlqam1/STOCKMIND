<?php

namespace App\Services\Company\Intelligence;

use App\Models\SupplierPart;
use App\Services\Company\Inventory\InventoryCommand;
use App\Services\Company\Procurement\PurchaseOrderAmounts;
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;

class IntelligenceSupplierTerms
{
    public function active(int $part): Builder
    {
        return SupplierPart::query()->forTenant()->where(['part_id' => $part, 'is_active' => true])
            ->whereHas('supplier', fn (Builder $supplier) => $supplier->forTenant()->where('is_active', true));
    }

    public function unitCost(?SupplierPart $terms): ?string
    {
        if ($terms === null || $terms->lead_time_days < 0 || $terms->lead_time_days > 365
            || $terms->minimum_order_quantity < 1 || $terms->minimum_order_quantity > InventoryCommand::MAX_QUANTITY) {
            return null;
        }
        try {
            return PurchaseOrderAmounts::unitCost($terms->getRawOriginal('unit_cost'), positive: true);
        } catch (Conflict) {
            return null;
        }
    }
}
