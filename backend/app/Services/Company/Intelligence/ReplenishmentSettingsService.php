<?php

namespace App\Services\Company\Intelligence;

use App\Enums\UserRole;
use App\Models\{Company, ReplenishmentSetting, Subscription, Supplier, User};
use App\Services\Company\Inventory\InventoryCommand;
use App\Services\Company\OperationalWrite;
use App\Services\PermissionService;
use App\Support\Platform\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ReplenishmentSettingsService
{
    public function __construct(
        private readonly IntelligenceScope $scope,
        private readonly OperationalWrite $writer,
        private readonly PermissionService $permissions,
        private readonly IntelligenceSupplierTerms $terms,
    ) {}

    public function settings(int $warehouse, int $part): Builder
    {
        return ReplenishmentSetting::query()->forTenant()->where('warehouse_id', $warehouse)->where('part_id', $part);
    }

    public function defaults(): ReplenishmentSetting
    {
        return (new ReplenishmentSetting)->forceFill(['target_coverage_days' => 30]);
    }

    public function show(User $actor, int $warehouse, int $part): array
    {
        $this->scope->warehouse($actor, $warehouse);
        $this->scope->parts()->findOrFail($part);
        $settings = $this->settings($warehouse, $part)->first() ?? $this->defaults();
        foreach (['minimum_stock' => [0, InventoryCommand::MAX_QUANTITY], 'safety_stock' => [0, InventoryCommand::MAX_QUANTITY],
            'demand_window_days' => [7, 180], 'dead_stock_days' => [7, 180], 'target_coverage_days' => [1, 90]] as $field => [$min, $max]) {
            if ($settings->$field < $min || $settings->$field > $max) {
                throw new Conflict('intelligence_integrity_conflict', 'Stored replenishment settings require review.');
            }
        }

        return $this->result($warehouse, $part, $settings, $this->eligiblePreference($part, $settings->preferred_supplier_id));
    }

    public function replace(Request $request, int $warehouse, int $part, array $values): array
    {
        return $this->writer->runForOperations(
            $request, [UserRole::CompanyAdmin], ['company.inventory.view', 'company.settings.manage'],
            function (Company $company, User $actor, Subscription $subscription) use ($warehouse, $part, $values): array {
                abort_unless($this->permissions->hasPermission($actor, 'company.forecasting.view'), 403);
                if (($subscription->plan_snapshot['has_forecasting'] ?? null) !== true) {
                    abort(response()->json(['message' => 'The plan does not allow this feature.', 'code' => 'feature_unavailable'], 403));
                }
                $this->scope->warehouse($actor, $warehouse);
                $this->scope->parts()->findOrFail($part);
                $supplier = $values['preferred_supplier_id'];
                if ($supplier !== null) {
                    Supplier::query()->forTenant()->findOrFail($supplier);
                }
                $eligible = $this->eligiblePreference($part, $supplier);
                if ($eligible === false) {
                    throw new Conflict('replenishment_preference_ineligible', 'The preferred supplier has no eligible terms for this part.');
                }
                $settings = $this->settings($warehouse, $part)->lockForUpdate()->first() ?? new ReplenishmentSetting;
                $settings->forceFill($values + [
                    'company_id' => $company->id, 'warehouse_id' => $warehouse, 'part_id' => $part,
                ]);
                if (!$settings->exists || $settings->isDirty()) {
                    $settings->save();
                }

                return $this->result($warehouse, $part, $settings, $eligible);
            },
        );
    }

    private function eligiblePreference(int $part, ?int $supplier): ?bool
    {
        if ($supplier === null) {
            return null;
        }

        return $this->terms->unitCost($this->terms->active($part)->where('supplier_id', $supplier)->first()) !== null;
    }

    private function result(int $warehouse, int $part, ReplenishmentSetting $settings, ?bool $eligible): array
    {
        return [
            'warehouse_id' => (string) $warehouse, 'part_id' => (string) $part,
            ...$settings->only(['minimum_stock', 'safety_stock', 'demand_window_days', 'dead_stock_days', 'target_coverage_days']),
            'preferred_supplier_id' => $settings->preferred_supplier_id === null ? null : (string) $settings->preferred_supplier_id,
            'preferred_supplier_eligible' => $eligible, 'persisted' => $settings->exists,
        ];
    }
}
