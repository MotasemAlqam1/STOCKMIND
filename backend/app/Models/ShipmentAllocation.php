<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;

class ShipmentAllocation extends Model
{
    use BelongsToTenant;
    protected $table = 'shipment_allocations';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'shipment_item_id' => 'integer',
            'shelf_id' => 'integer',
            'quantity' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function shipmentItem(): BelongsTo
    {
        return $this->belongsTo(ShipmentItem::class, 'shipment_item_id');
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class, 'shelf_id');
    }

    public function stockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'shipment_allocation_id');
    }
}
