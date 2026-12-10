<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\{Company, User, Warehouse};
use App\Services\Company\Intelligence\SupplySnapshot;
use App\Services\PermissionService;
use App\Support\Platform\Conflict;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemandAnalyticsApiTest extends InventoryApiTestCase
{
    public function test_daily_demand_uses_complete_utc_days_and_real_issues(): void
    {
        [$company, $actor, $warehouse, $part, $shelf] = $this->fixture();
        [, $other] = $this->location($this->warehouse($company));
        [, $inactive] = $this->location($warehouse, shelfActive: false);
        $this->balance($company, $part, $shelf, 15);
        $this->balance($company, $part, $inactive, 20);
        $this->balance($company, $part, $other, 70);
        $this->issue($actor, $part, $shelf, '2026-12-12 00:00:00', 5);
        $this->issue($actor, $part, $shelf, '2026-12-11 23:59:59', 8);
        $this->issue($actor, $part, $shelf, '2026-12-18 23:59:59', 2, after: 0);
        $this->issue($actor, $part, $shelf, '2026-12-19 00:00:00', 50);
        $this->issue($actor, $part, $shelf, '2026-12-15 00:00:00', 50, reason: 'internal_use');
        $this->issue($actor, $part, $shelf, '2026-12-15 00:00:00', 49, reason: 'other');
        $this->issue($actor, $part, $shelf, '2026-12-15 00:00:00', 48, reason: 'DEMAND');
        $this->issue($actor, $part, $other, '2026-12-15 00:00:00', 80);
        foreach (['adjustment', 'receipt', 'transfer', 'opening_balance'] as $type) {
            $this->movement($actor, $part, ['movement_type' => $type, 'to_shelf_id' => $shelf,
                'quantity' => 20, 'occurred_at' => '2026-12-16 12:00:00']);
        }
        $this->send('GET', $this->path($warehouse, $part).'/demand')->assertUnauthorized();
        $this->login($actor);
        $this->send('GET', $this->path($warehouse, $part).'/demand?window_days=7')->assertOk()
            ->assertJsonPath('data.units', '7')->assertJsonPath('data.units_on_hand', '15')->assertJsonPath('data.eligible_days', 7)
            ->assertJsonPath('data.average_daily_demand', '1.000')->assertJsonPath('data.stock_coverage_days', '15.000')
            ->assertJsonPath('data.classification', 'fast_moving')->assertJsonPath('data.source_shelf_depletion_days', 1)
            ->assertJsonPath('data.series.2.quantity', '0')->assertJsonPath('data.series.6.quantity', '2')
            ->assertJsonPath('data.until', '2026-12-19')->assertJsonPath('data.anchor_date', '2026-09-01')
            ->assertJsonMissingPath('data.outstanding_total');
    }

    public function test_coverage_boundaries_zero_demand_reversal_and_missing_observation(): void
    {
        [$company, $actor, $warehouse, $part, $shelf] = $this->fixture();
        $this->balance($company, $part, $shelf, 4);
        $new = $this->part($company);
        $empty = $this->part($company);
        DB::table('parts')->whereIn('id', [$new, $empty])->update(['created_at' => '2026-11-01 01:00:00']);
        $this->movement($actor, $new, ['to_shelf_id' => $shelf, 'occurred_at' => '2026-12-12 12:00:00']);
        $this->login($actor);
        $this->send('GET', $this->path($warehouse, $new).'/demand?window_days=7')->assertOk()
            ->assertJsonPath('data.sufficiency', 'insufficient_history')->assertJsonPath('data.eligible_days', 6)
            ->assertJsonPath('data.series.0.quantity', null)->assertJsonPath('data.series.1.quantity', '0');
        $this->send('GET', $this->path($warehouse, $empty).'/demand?window_days=7')->assertOk()
            ->assertJsonPath('data.eligible_days', 0)->assertJsonPath('data.anchor_date', null);
        DB::table('stock_movements')->where('part_id', $new)->update(['occurred_at' => '2026-12-09 12:00:00']);
        $this->send('GET', $this->path($warehouse, $new).'/demand?window_days=12')->assertOk()
            ->assertJsonPath('data.sufficiency', 'zero_observed_demand')->assertJsonPath('data.eligible_days', 9)
            ->assertJsonPath('data.average_daily_demand', '0.000')->assertJsonPath('data.classification', 'no_observed_demand');
        $this->send('GET', $this->path($warehouse, $part).'/demand')->assertOk()
            ->assertJsonPath('data.classification', 'dead_stock')->assertJsonPath('data.stock_coverage_days', null);
        $issue = $this->issue($actor, $part, $shelf, '2026-12-14 13:00:00', 6);
        $this->send('GET', $this->path($warehouse, $part).'/demand?window_days=7')->assertOk()
            ->assertJsonPath('data.classification', 'slow_moving')->assertJsonPath('data.stock_coverage_days', '4.667');
        $this->movement($actor, $part, ['to_shelf_id' => $shelf, 'reversed_movement_id' => $issue, 'occurred_at' => '2026-12-18 18:00:00']);
        $this->send('GET', $this->path($warehouse, $part).'/demand?window_days=7')->assertOk()
            ->assertJsonPath('data.sufficiency', 'incomplete_history')->assertJsonPath('data.incomplete_days', 1)
            ->assertJsonPath('data.series.2.quantity', null)->assertJsonPath('data.classification', null);
    }

    public function test_scoped_overview_and_history_for_report_users(): void
    {
        [$company, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $outside = $this->warehouse($company);
        $foreign = $this->warehouse($this->operationalCompany());
        $employee = $this->account($company, UserRole::WarehouseManager);
        $this->assign($employee, $warehouse, $admin);
        [, $inactive] = $this->location($warehouse, shelfActive: false);
        $this->issue($admin, $part, $inactive, '2026-12-15 12:00:00', 11);
        $this->issue($admin, $part, $shelf, '2026-12-15 12:00:00', 2);
        $hidden = $this->part($company, categoryActive: false);
        foreach ([$part, $hidden] as $id) {
            DB::table('replenishment_settings')->insert(['company_id' => $company->id, 'part_id' => $id,
                'warehouse_id' => $warehouse->id, 'target_coverage_days' => 30]);
        }
        $this->login($employee);
        $this->send('GET', $this->path($warehouse).'/overview?per_page=1&window_days=7')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.part_id', (string) $part)
            ->assertJsonPath('data.0.units', '2')->assertJsonMissingPath('data.0.series');
        $this->send('GET', $this->path($warehouse, $hidden).'/demand')->assertNotFound();
        $this->send('GET', $this->path($outside).'/overview')->assertForbidden();
        $this->send('GET', $this->path($foreign).'/overview')->assertNotFound();
        $this->send('GET', $this->path($warehouse).'/overview?page=1001&per_page=26&part_id=9223372036854775808&company_id=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'part_id', 'company_id']);
        app(PermissionService::class)->revoke($admin, $employee, 'company.reports.view');
        $this->send('GET', $this->path($warehouse, $part).'/demand')->assertForbidden();
        $this->login($admin);
        $this->send('GET', $this->path($warehouse, $part).'/demand?window_days=7')->assertOk()->assertJsonPath('data.units', '13');
    }

    public function test_settings_require_entitlement_and_validate_and_preserve_preference(): void
    {
        [$company, $admin, $warehouse, $part] = $this->fixture();
        $path = $this->path($warehouse, $part).'/settings';
        $subscription = $company->subscriptions()->firstOrFail();
        $this->login($admin);
        foreach ([false, 'true', null] as $value) {
            $subscription->forceFill(['plan_snapshot' => ['has_forecasting' => $value]])->save();
            $this->send('GET', $path)->assertForbidden()->assertJsonPath('code', 'feature_unavailable');
        }
        $subscription->forceFill(['plan_snapshot' => ['has_forecasting' => true]])->save();
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.persisted', false)->assertJsonPath('data.target_coverage_days', 30);
        $this->assertDatabaseCount('replenishment_settings', 0);
        $values = ['minimum_stock' => 4, 'safety_stock' => 3, 'demand_window_days' => 30, 'target_coverage_days' => 10,
            'dead_stock_days' => 90, 'preferred_supplier_id' => null];
        $this->send('PUT', $path, array_replace($values, ['minimum_stock' => '4', 'dead_stock_days' => 181, 'extra' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['minimum_stock', 'dead_stock_days', 'extra']);
        $this->send('PUT', $path, array_replace($values, ['preferred_supplier_id' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('preferred_supplier_id');
        $supplier = $this->supplier($company);
        $foreign = $this->supplier($this->operationalCompany());
        $this->send('PUT', $path, array_replace($values, ['preferred_supplier_id' => $foreign]))->assertNotFound();
        $values['preferred_supplier_id'] = $supplier;
        $this->send('PUT', $path, $values)->assertConflict()->assertJsonPath('code', 'replenishment_preference_ineligible');
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'part_id' => $part, 'supplier_id' => $supplier, 'unit_cost' => '19.450']);
        $this->send('PUT', $path, $values)->assertOk()->assertJsonPath('data.preferred_supplier_eligible', true);
        $saved = DB::table('replenishment_settings')->first();
        $this->travel(1)->seconds();
        $this->send('PUT', $path, $values)->assertOk()->assertJsonPath('data.persisted', true);
        $this->assertEquals($saved, DB::table('replenishment_settings')->first());
        DB::table('supplier_parts')->where('supplier_id', $supplier)->update(['is_active' => false]);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.preferred_supplier_eligible', false)
            ->assertJsonPath('data.preferred_supplier_id', (string) $supplier);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $this->assign($officer, $warehouse, $admin);
        $this->login($officer);
        $this->send('GET', $path)->assertOk();
        $this->send('PUT', $path, $values)->assertForbidden();
        $this->send('GET', $this->path($warehouse, $part).'/demand')->assertForbidden();
    }

    public function test_procurement_snapshot_uses_accepted_units_and_anchor_without_counting_reservations(): void
    {
        [$company, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $supplier = $this->supplier($company);
        $this->balance($company, $part, $shelf, 8);
        [$order, $line] = $this->purchase($admin, $warehouse, $supplier, $part, 'partially_received', 14, 8, '2026-12-21');
        $shipment = DB::table('shipments')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'shipment_number' => 'DRAFT', 'received_by' => $admin->id, 'arrived_at' => now()]);
        DB::table('shipment_items')->insert(['company_id' => $company->id, 'shipment_id' => $shipment,
            'purchase_order_item_id' => $line, 'received_quantity' => 4, 'rejected_quantity' => 1]);
        $this->purchase($admin, $warehouse, $supplier, $part, 'ordered', 6, 0, '2026-12-17');
        $this->purchase($admin, $warehouse, $supplier, $part, 'ordered', 3, 0, null);
        $this->purchase($admin, $warehouse, $supplier, $part, 'ordered', 4, 0, '2028-12-21');
        $this->purchase($admin, $warehouse, $supplier, $part, 'approved', 15, 0, '2026-12-22');
        $this->purchase($admin, $warehouse, $supplier, $part, 'cancelled', 11, 0, null);
        $this->purchase($admin, $this->warehouse($company), $supplier, $part, 'ordered', 50, 0, '2026-12-21');
        $read = fn () => app(TenantContext::class)->runFor($admin, fn () => app(SupplySnapshot::class)
            ->procurement($admin, $warehouse->id, $part, CarbonImmutable::now('UTC')));
        $this->assertSame([
            'units_on_hand' => '8', 'outstanding_total' => '19', 'outstanding_overdue' => '6',
            'outstanding_unknown' => '3', 'outstanding_later' => '4', 'outstanding_dated' => '10',
            'dated_quantities' => ['2026-12-21' => '6'],
        ], $read());
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->purchase($admin, $warehouse, $supplier, $part, 'ordered', 5, 6, '2026-12-21');
            $this->expectException(Conflict::class);
            $read();
        }
    }

    private function fixture(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00:00', 'UTC'));
        $company = $this->operationalCompany();
        $actor = $this->account($company);
        $warehouse = $this->warehouse($company);
        $warehouse->forceFill(['created_at' => '2026-08-01 00:00:00'])->save();
        $part = $this->part($company);
        DB::table('parts')->where('id', $part)->update(['created_at' => '2026-08-01 00:00:00']);
        [, $shelf] = $this->location($warehouse);
        $this->movement($actor, $part, ['to_shelf_id' => $shelf, 'occurred_at' => '2026-09-01 00:00:00']);

        return [$company, $actor, $warehouse, $part, $shelf];
    }

    private function path(Warehouse $warehouse, ?int $part = null): string
    {
        return '/api/company/inventory-intelligence/warehouses/'.$warehouse->id.($part === null ? '' : '/parts/'.$part);
    }

    private function issue(User $actor, int $part, int $shelf, string $at, int $quantity, string $reason = 'demand', int $after = 1): int
    {
        return $this->movement($actor, $part, ['movement_type' => 'issue', 'issue_reason' => $reason,
            'from_shelf_id' => $shelf, 'quantity' => $quantity, 'occurred_at' => $at,
            'source_quantity_before' => $quantity + $after, 'source_quantity_after' => $after]);
    }

    private function supplier(Company $company): int
    {
        return DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture supplier',
            'code' => (string) Str::uuid(), 'phone' => '0000000000']);
    }

    private function purchase(User $actor, Warehouse $warehouse, int $supplier, int $part, string $status, int $ordered, int $accepted, ?string $date): array
    {
        $order = DB::table('purchase_orders')->insertGetId(['company_id' => $actor->company_id, 'supplier_id' => $supplier,
            'warehouse_id' => $warehouse->id, 'order_number' => (string) Str::uuid(), 'currency' => 'JOD',
            'created_by' => $actor->id, 'expected_delivery_date' => $date, 'status' => $status]);
        $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $actor->company_id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => $ordered, 'received_quantity' => $accepted, 'unit_cost' => '19.450']);

        return [$order, $line];
    }
}
