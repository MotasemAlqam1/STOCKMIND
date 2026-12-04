<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use BelongsToTenant;
    protected $table = 'inventory';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected $attributes = [
        'quantity' => 0,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'part_id' => 'integer',
            'shelf_id' => 'integer',
            'quantity' => 'integer',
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

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class, 'shelf_id');
    }
}
