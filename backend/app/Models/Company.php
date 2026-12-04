<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\CompanyStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use BelongsToTenant;
    protected $table = 'companies';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'logo',
        'currency',
    ];

    protected $attributes = [
        'status' => 'pending',
        'currency' => 'JOD',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected function tenantColumn(): string
    {
        return $this->getKeyName();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'company_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'company_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'company_id');
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'company_id');
    }

    public function warehouseFloors(): HasMany
    {
        return $this->hasMany(WarehouseFloor::class, 'company_id');
    }

    public function shelves(): HasMany
    {
        return $this->hasMany(Shelf::class, 'company_id');
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermission::class, 'company_id');
    }

    public function warehouseAssignments(): HasMany
    {
        return $this->hasMany(WarehouseUser::class, 'company_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'company_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class, 'company_id');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'company_id');
    }

    public function supplierParts(): HasMany
    {
        return $this->hasMany(SupplierPart::class, 'company_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'company_id');
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'company_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'company_id');
    }

    public function shipmentItems(): HasMany
    {
        return $this->hasMany(ShipmentItem::class, 'company_id');
    }

    public function shipmentAllocations(): HasMany
    {
        return $this->hasMany(ShipmentAllocation::class, 'company_id');
    }

    public function inventoryEntries(): HasMany
    {
        return $this->hasMany(Inventory::class, 'company_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'company_id');
    }

    public function replenishmentSettings(): HasMany
    {
        return $this->hasMany(ReplenishmentSetting::class, 'company_id');
    }

    public function aiChats(): HasMany
    {
        return $this->hasMany(AiChat::class, 'company_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AppNotification::class, 'company_id');
    }
}
