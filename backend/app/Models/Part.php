<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Part extends Model
{
    use BelongsToTenant;
    protected $table = 'parts';

    protected $fillable = [
        'name',
        'name_ar',
        'oem_number',
        'barcode',
        'manufacturer',
        'vehicle_make',
        'vehicle_model',
        'year_from',
        'year_to',
        'description',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'category_id' => 'integer',
            'year_from' => 'integer',
            'year_to' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function supplierParts(): HasMany
    {
        return $this->hasMany(SupplierPart::class, 'part_id');
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'part_id');
    }

    public function inventoryEntries(): HasMany
    {
        return $this->hasMany(Inventory::class, 'part_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'part_id');
    }

    public function replenishmentSettings(): HasMany
    {
        return $this->hasMany(ReplenishmentSetting::class, 'part_id');
    }
}
