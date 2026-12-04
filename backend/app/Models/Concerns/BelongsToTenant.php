<?php

namespace App\Models\Concerns;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    public function scopeForTenant(Builder $query): Builder
    {
        return $query->where(
            $this->qualifyColumn($this->tenantColumn()),
            app(TenantContext::class)->requireCompanyId(),
        );
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $query = $query->where($this->qualifyColumn($this->tenantColumn()), app(TenantContext::class)->requireCompanyId());

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }

    protected function tenantColumn(): string
    {
        return 'company_id';
    }
}
