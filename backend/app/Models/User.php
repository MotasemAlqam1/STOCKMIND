<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToTenant;
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'avatar',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function approvedCompanies(): HasMany
    {
        return $this->hasMany(Company::class, 'approved_by');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function activatedBySubscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'activated_by');
    }

    public function recordedByPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'recorded_by');
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermission::class, 'user_id');
    }

    public function assignedByUserPermissions(): HasMany
    {
        return $this->hasMany(UserPermission::class, 'assigned_by');
    }

    public function warehouseAssignments(): HasMany
    {
        return $this->hasMany(WarehouseUser::class, 'user_id');
    }

    public function assignedByWarehouseUsers(): HasMany
    {
        return $this->hasMany(WarehouseUser::class, 'assigned_by');
    }

    public function createdByPurchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'created_by');
    }

    public function approvedByPurchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'approved_by');
    }

    public function receivedByShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'received_by');
    }

    public function confirmedByShipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'confirmed_by');
    }

    public function performedByStockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'performed_by');
    }

    public function aiChats(): HasMany
    {
        return $this->hasMany(AiChat::class, 'user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AppNotification::class, 'user_id')->latest();
    }

    // Custom relational notifications, not Laravel's database notification channel.
    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }
}
