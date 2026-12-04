<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Shelf extends Model
{
    use BelongsToTenant;
    protected $table = 'shelves';

    protected $fillable = [
        'code',
        'description',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'warehouse_floor_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function warehouseFloor(): BelongsTo
    {
        return $this->belongsTo(WarehouseFloor::class, 'warehouse_floor_id');
    }

    public function shipmentAllocations(): HasMany
    {
        return $this->hasMany(ShipmentAllocation::class, 'shelf_id');
    }

    public function inventoryEntries(): HasMany
    {
        return $this->hasMany(Inventory::class, 'shelf_id');
    }

    public function fromShelfStockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'from_shelf_id');
    }

    public function toShelfStockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'to_shelf_id');
    }
}
