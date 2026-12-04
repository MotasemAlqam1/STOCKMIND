<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use App\Enums\PermissionEffect;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class UserPermission extends Model
{
    use BelongsToTenant;
    protected $table = 'user_permissions';

    // Set trusted attributes explicitly inside services.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'effect' => PermissionEffect::class,
            'assigned_by' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
