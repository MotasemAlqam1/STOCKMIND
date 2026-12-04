<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ReplenishmentSetting extends Model
{
    use BelongsToTenant;
    protected $table = 'replenishment_settings';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected $attributes = [
        'minimum_stock' => 0,
        'safety_stock' => 0,
        'demand_window_days' => 30,
        'dead_stock_days' => 90,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'warehouse_id' => 'integer',
            'part_id' => 'integer',
            'minimum_stock' => 'integer',
            'safety_stock' => 'integer',
            'demand_window_days' => 'integer',
            'target_coverage_days' => 'integer',
            'dead_stock_days' => 'integer',
            'preferred_supplier_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'part_id');
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }
}
