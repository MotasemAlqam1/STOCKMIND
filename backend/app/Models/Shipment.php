<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use BelongsToTenant;
    protected $table = 'shipments';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'purchase_order_id' => 'integer',
            'status' => ShipmentStatus::class,
            'arrived_at' => 'datetime',
            'received_by' => 'integer',
            'confirmed_by' => 'integer',
            'confirmed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function shipmentItems(): HasMany
    {
        return $this->hasMany(ShipmentItem::class, 'shipment_id');
    }
}
