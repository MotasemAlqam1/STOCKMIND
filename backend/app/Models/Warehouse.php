<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use BelongsToTenant;
    protected $table = 'warehouses';

    protected $fillable = [
        'name',
        'code',
        'address',
        'description',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function warehouseFloors(): HasMany
    {
        return $this->hasMany(WarehouseFloor::class, 'warehouse_id');
    }

    public function warehouseAssignments(): HasMany
    {
        return $this->hasMany(WarehouseUser::class, 'warehouse_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'warehouse_id');
    }

    public function replenishmentSettings(): HasMany
    {
        return $this->hasMany(ReplenishmentSetting::class, 'warehouse_id');
    }

    public function aiChats(): HasMany
    {
        return $this->hasMany(AiChat::class, 'warehouse_id');
    }
}
