<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\IssueReason;
use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToTenant;
    protected $table = 'stock_movements';

    const UPDATED_AT = null;

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'part_id' => 'integer',
            'movement_type' => MovementType::class,
            'quantity' => 'integer',
            'from_shelf_id' => 'integer',
            'to_shelf_id' => 'integer',
            'source_quantity_before' => 'integer',
            'source_quantity_after' => 'integer',
            'destination_quantity_before' => 'integer',
            'destination_quantity_after' => 'integer',
            'issue_reason' => IssueReason::class,
            'performed_by' => 'integer',
            'shipment_allocation_id' => 'integer',
            'reversed_movement_id' => 'integer',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function fromShelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class, 'from_shelf_id');
    }

    public function toShelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class, 'to_shelf_id');
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function shipmentAllocation(): BelongsTo
    {
        return $this->belongsTo(ShipmentAllocation::class, 'shipment_allocation_id');
    }

    public function reversedMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'reversed_movement_id');
    }

    public function reversedMovementStockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'reversed_movement_id');
    }
}
