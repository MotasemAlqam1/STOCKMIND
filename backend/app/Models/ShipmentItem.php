<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class ShipmentItem extends Model
{
    use BelongsToTenant;
    protected $table = 'shipment_items';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected $attributes = [
        'rejected_quantity' => 0,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'shipment_id' => 'integer',
            'purchase_order_item_id' => 'integer',
            'received_quantity' => 'integer',
            'rejected_quantity' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }

    public function shipmentAllocations(): HasMany
    {
        return $this->hasMany(ShipmentAllocation::class, 'shipment_item_id');
    }
}
