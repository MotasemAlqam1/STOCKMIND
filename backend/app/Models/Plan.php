<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'plans';

    protected $fillable = [
        'name',
        'description',
        'monthly_price',
        'annual_price',
        'currency',
        'warehouse_limit',
        'employee_limit',
        'part_limit',
        'has_forecasting',
        'has_ai_chatbot',
    ];

    protected $attributes = [
        'currency' => 'USD',
        'has_forecasting' => false,
        'has_ai_chatbot' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'annual_price' => 'decimal:2',
            'warehouse_limit' => 'integer',
            'employee_limit' => 'integer',
            'part_limit' => 'integer',
            'has_forecasting' => 'boolean',
            'has_ai_chatbot' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }
}
