<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\ActivationMethod;
use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use BelongsToTenant;
    protected $table = 'subscriptions';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected $attributes = [
        'currency' => 'USD',
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'plan_id' => 'integer',
            'price' => 'decimal:2',
            'plan_snapshot' => 'array',
            'billing_cycle' => BillingCycle::class,
            'status' => SubscriptionStatus::class,
            'activation_method' => ActivationMethod::class,
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'activated_by' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'subscription_id');
    }
}
