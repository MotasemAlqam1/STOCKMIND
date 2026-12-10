<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\{AppNotification, Company, User, Warehouse};
use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;

class InventoryForecastingApiTest extends InventoryApiTestCase
{
    public function test_forecast_uses_chronological_folds_with_reversals_only_as_known_at_the_cutoff(): void
    {
        [, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $day = CarbonImmutable::parse('2026-10-10');
        for ($i = 0; $i < 70; $i++) {
            $this->issue($admin, $part, $shelf, $day->addDays($i)->toDateString(), 2);
        }
        $issue = $this->issue($admin, $part, $shelf, '2026-12-12', 7);
        $this->issue($admin, $part, $shelf, '2026-12-19', 200);
        $this->login($admin);
        $path = $this->path($warehouse, $part).'/forecast?window_days=7&horizon_days=5';
        $this->send('GET', $path)->assertOk()
            ->assertJsonPath('data.average_daily_demand', '3.000')->assertJsonPath('data.forecast_total', '15.000')
            ->assertJsonPath('data.evaluation.evaluated_days', 60);
        $this->movement($admin, $part, ['to_shelf_id' => $shelf, 'reversed_movement_id' => $issue, 'occurred_at' => '2026-12-14 15:00:00']);
        $this->send('GET', $path)->assertOk()
            ->assertJsonPath('data.sufficiency', 'incomplete_history')->assertJsonPath('data.forecast_total', null)
            ->assertJsonPath('data.evaluation.evaluated_days', 56)->assertJsonPath('data.evaluation.skipped_days', 4)
            ->assertJsonPath('data.evaluation.actual_units', '119')
            ->assertJsonPath('data.evaluation.mae', '0.161')->assertJsonPath('data.evaluation.wape', '7.563');
    }

    public function test_zero_demand_insufficient_history_and_missing_supplier_have_distinct_results(): void
    {
        [$company, $admin, $warehouse, $part] = $this->fixture();
        $this->login($admin);
        $base = $this->path($warehouse, $part);
        $this->send('GET', $base.'/forecast')->assertOk()
            ->assertJsonPath('data.sufficiency', 'zero_observed_demand')->assertJsonPath('data.forecast_total', '0.000')
            ->assertJsonPath('data.evaluation.mae', '0.000')->assertJsonPath('data.evaluation.wape', null)
            ->assertJsonPath('data.evaluation.wape_reason', 'zero_actual_total');
        $this->send('GET', $base.'/recommendations')->assertOk()->assertJsonPath('data.status', 'no_eligible_supplier');
        $new = $this->part($company);
        $this->send('GET', $this->path($warehouse, $new).'/forecast')->assertOk()
            ->assertJsonPath('data.forecast_total', null)->assertJsonPath('data.evaluation.mae', null)
            ->assertJsonPath('data.evaluation.mae_reason', 'insufficient_evaluation_history');
        $this->send('GET', $base.'/forecast?horizon_days=91&unknown=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['horizon_days', 'unknown']);
    }

    public function test_recommendation_reconciles_supply_and_uses_exact_cost_and_deterministic_ranking(): void
    {
        [$company, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $this->balance($company, $part, $shelf, 5);
        $this->issue($admin, $part, $shelf, '2026-12-15', 60);
        $first = $this->supplier($company, $part, '19.450', 4, 25);
        $second = $this->supplier($company, $part, '19.450', 4, 25);
        $slow = $this->supplier($company, $part, '19.449', 5, 25);
        $higherCost = $this->supplier($company, $part, '19.451', 4, 25);
        $invalid = $this->supplier($company, $part, '1.000', 366, 1);
        $this->settings($company, $warehouse, $part, $second);
        $this->order($admin, $warehouse, $first, $part, '2026-12-21', 14, 8, draft: true);
        $this->order($admin, $warehouse, $first, $part, '2026-12-18', 6, 0);
        $this->order($admin, $this->warehouse($company), $first, $part, '2026-12-21', 50, 0);
        $this->login($admin);
        $path = $this->path($warehouse, $part).'/recommendations';
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.status', 'order_recommended')
            ->assertJsonPath('data.average_daily_demand', '2.000')->assertJsonPath('data.stock_coverage_days', '2.500')
            ->assertJsonPath('data.units_on_hand', '5')->assertJsonPath('data.outstanding_total', '12')
            ->assertJsonPath('data.outstanding_overdue', '6')->assertJsonPath('data.proposals.0.supplier_id', (string) $first)
            ->assertJsonPath('data.proposals.1.supplier_id', (string) $second)->assertJsonPath('data.proposals.1.preferred', true)
            ->assertJsonPath('data.proposals.2.supplier_id', (string) $higherCost)->assertJsonPath('data.proposals.3.supplier_id', (string) $slow)
            ->assertJsonPath('data.proposals.0.reorder_point', '11')->assertJsonPath('data.proposals.0.target_stock', '31')
            ->assertJsonPath('data.proposals.0.lead_inventory_position', '11')->assertJsonPath('data.proposals.0.net_quantity', '20')
            ->assertJsonPath('data.proposals.0.recommended_quantity', '25')->assertJsonPath('data.proposals.0.estimated_cost', '486.250')
            ->assertJsonPath('data.proposals.0.timing_gap', true);
        $this->send('GET', $path.'?supplier_id='.$invalid)->assertOk()->assertJsonPath('data.status', 'invalid_supplier_terms');
        $this->send('GET', $path.'?supplier_id=9223372036854775808')->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->assertDatabaseCount('purchase_orders', 3);
        $this->assertDatabaseCount('inventory', 1);
    }

    public function test_forecast_and_priced_recommendations_require_existing_permissions_and_purchased_entitlement(): void
    {
        [$company, $admin, $warehouse, $part] = $this->fixture();
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $this->assign($officer, $warehouse, $admin);
        $other = $this->warehouse($company);
        $foreign = $this->warehouse($this->operationalCompany());
        $base = $this->path($warehouse, $part);
        $this->send('GET', $base.'/forecast')->assertUnauthorized();
        $this->login($officer);
        $this->send('GET', $base.'/forecast')->assertOk();
        $this->send('GET', $this->path($other, $part).'/recommendations')->assertForbidden();
        $this->send('GET', $this->path($foreign, $part).'/forecast')->assertNotFound();
        app(\App\Services\PermissionService::class)->revoke($admin, $officer, 'company.suppliers.view');
        $this->send('GET', $base.'/recommendations')->assertForbidden();
        $company->subscriptions()->firstOrFail()->forceFill(['plan_snapshot' => ['has_forecasting' => 'true']])->save();
        $this->send('GET', $base.'/forecast')->assertForbidden()->assertJsonPath('code', 'feature_unavailable');
    }

    public function test_late_supply_triggers_timing_review_and_quantity_overflow_does_not_offer_a_purchase(): void
    {
        [$company, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $supplier = $this->supplier($company, $part, '0.011', 0, 1);
        $this->issue($admin, $part, $shelf, '2026-12-15', 60);
        $this->settings($company, $warehouse, $part);
        $this->order($admin, $warehouse, $supplier, $part, '2026-12-24', 40, 0);
        $this->login($admin);
        $path = $this->path($warehouse, $part).'/recommendations';
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.status', 'review_inbound_timing')
            ->assertJsonPath('data.immediate_stockout_risk', true)->assertJsonPath('data.proposals.0.lead_time_days', 0)
            ->assertJsonPath('data.proposals.0.recommended_quantity', '0')->assertJsonPath('data.proposals.0.estimated_cost', '0.000');
        DB::table('supplier_parts')->where('supplier_id', $supplier)->update(['lead_time_days' => 365]);
        DB::table('replenishment_settings')->where('part_id', $part)->update(['safety_stock' => 4294967295]);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.status', 'quantity_overflow')
            ->assertJsonPath('data.proposals.0.recommended_quantity', null)->assertJsonPath('data.proposals.0.estimated_cost', null);
    }

    public function test_alert_cursor_resumes_within_a_pair_at_the_recipient_cap(): void
    {
        [$company, $admin, $warehouse, $part] = $this->fixture();
        $this->settings($company, $warehouse, $part);
        $company->subscriptions()->firstOrFail()->forceFill(['plan_snapshot' => ['has_forecasting' => false]])->save();
        for ($offset = 0; $offset < 2001; $offset += 100) {
            $rows = [];
            for ($i = $offset; $i < min(2001, $offset + 100); $i++) {
                $rows[] = ['company_id' => $company->id, 'name' => 'Batch test', 'email' => "batch-$i@example.test",
                    'password' => $admin->getRawOriginal('password'), 'role' => UserRole::CompanyAdmin->value, 'is_active' => true];
            }
            DB::table('users')->insert($rows);
        }
        $alerts = app(InventoryIntelligenceAlertService::class);
        $lock = Cache::store('database')->lock('inventory-intelligence:alerts:cursor:v1:run', 60);
        $this->assertTrue($lock->get());
        $this->assertNull($alerts->run(false));
        $lock->release();
        $this->assertSame(['pairs' => 1, 'recipients' => 2000, 'changes' => 0], $alerts->run(false));
        $this->assertSame(['pairs' => 1, 'recipients' => 2, 'changes' => 0], $alerts->run(true));
        $this->assertSame(['pairs' => 1, 'recipients' => 2, 'changes' => 0], $alerts->run(false));
        $this->assertSame(['pairs' => 1, 'recipients' => 2000, 'changes' => 0], $alerts->run(true));
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_scheduler_deduplicates_resolves_and_reopens_without_leaking_alert_details(): void
    {
        [$company, $admin, $warehouse, $part, $shelf] = $this->fixture();
        $otherAdmin = $this->account($this->operationalCompany());
        $this->account($company, UserRole::PurchasingOfficer);
        $this->settings($company, $warehouse, $part);
        $this->artisan('inventory-intelligence:alerts', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('cache', 0);
        $this->artisan('schedule:run')->assertSuccessful();
        $alert = AppNotification::query()->where('type', InventoryIntelligenceAlertService::TYPE)->sole();
        $this->assertSame($admin->id, $alert->user_id);
        $this->assertStringEndsWith(':stockout', $alert->deduplication_key);
        $this->login($otherAdmin);
        $this->send('GET', '/api/company/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->login($admin);
        $this->send('GET', '/api/company/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        $this->send('PATCH', '/api/company/notifications/'.$alert->id.'/read')->assertNoContent();
        $this->artisan('inventory-intelligence:alerts')->assertSuccessful();
        $this->assertNotNull($alert->fresh()->read_at);
        $balance = $this->balance($company, $part, $shelf, 2);
        $this->artisan('inventory-intelligence:alerts')->assertSuccessful();
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertDatabaseCount('notifications', 2);
        $this->send('GET', '/api/company/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        DB::table('inventory')->where('id', $balance)->update(['quantity' => 0]);
        $this->artisan('inventory-intelligence:alerts')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertNull($alert->fresh()->resolved_at);
        $this->assertNull($alert->fresh()->read_at);
        $this->send('GET', '/api/company/notifications?type=inventory_intelligence&read=0')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.resolved', false)->assertJsonMissingPath('data.0.deduplication_key');
        $company->subscriptions()->firstOrFail()->forceFill(['plan_snapshot' => ['has_forecasting' => false]])->save();
        $this->send('GET', '/api/company/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->send('PATCH', '/api/company/notifications/'.$alert->id.'/read')->assertNotFound();
        $this->artisan('inventory-intelligence:alerts')->assertSuccessful();
        $this->assertNotNull($alert->fresh()->resolved_at);
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(0, (int) DB::table('inventory')->where('id', $balance)->value('quantity'));
    }

    private function fixture(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00:00', 'UTC'));
        config(['cache.stores.database.connection' => config('database.default')]);
        Cache::forgetDriver('database');
        $company = $this->company();
        $this->subscribe($company, ['plan_snapshot' => ['has_forecasting' => true]]);
        $admin = $this->account($company);
        $warehouse = $this->warehouse($company);
        $warehouse->forceFill(['created_at' => '2026-08-01 00:00:00'])->save();
        $part = $this->part($company);
        DB::table('parts')->where('id', $part)->update(['created_at' => '2026-08-01 00:00:00']);
        [, $shelf] = $this->location($warehouse);
        $this->movement($admin, $part, ['to_shelf_id' => $shelf, 'occurred_at' => '2026-09-01 12:00:00']);

        return [$company, $admin, $warehouse, $part, $shelf];
    }

    private function path(Warehouse $warehouse, int $part): string
    {
        return "/api/company/inventory-intelligence/warehouses/{$warehouse->id}/parts/$part";
    }

    private function issue(User $admin, int $part, int $shelf, string $date, int $quantity): int
    {
        return $this->movement($admin, $part, ['from_shelf_id' => $shelf, 'movement_type' => 'issue', 'issue_reason' => 'demand',
            'quantity' => $quantity, 'source_quantity_before' => $quantity, 'source_quantity_after' => 0, 'occurred_at' => $date.' 00:00:00']);
    }

    private function settings(Company $company, Warehouse $warehouse, int $part, ?int $preferred = null): void
    {
        DB::table('replenishment_settings')->insert(['company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'part_id' => $part,
            'minimum_stock' => 4, 'safety_stock' => 3, 'target_coverage_days' => 10, 'preferred_supplier_id' => $preferred]);
    }

    private function supplier(Company $company, int $part, string $cost, int $lead, int $moq): int
    {
        $supplier = DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture supplier',
            'code' => (string) Str::uuid(), 'phone' => '0000000000']);
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'part_id' => $part, 'supplier_id' => $supplier,
            'unit_cost' => $cost, 'lead_time_days' => $lead, 'minimum_order_quantity' => $moq]);

        return $supplier;
    }

    private function order(User $admin, Warehouse $warehouse, int $supplier, int $part, string $due, int $ordered, int $accepted, bool $draft = false): void
    {
        $order = DB::table('purchase_orders')->insertGetId(['company_id' => $admin->company_id, 'supplier_id' => $supplier,
            'warehouse_id' => $warehouse->id, 'order_number' => (string) Str::uuid(), 'currency' => 'JOD', 'created_by' => $admin->id,
            'expected_delivery_date' => $due, 'status' => $accepted > 0 ? 'partially_received' : 'ordered']);
        $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $admin->company_id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => $ordered, 'received_quantity' => $accepted, 'unit_cost' => '19.450']);
        if ($draft) {
            $shipment = DB::table('shipments')->insertGetId(['company_id' => $admin->company_id, 'purchase_order_id' => $order,
                'shipment_number' => 'DRAFT', 'received_by' => $admin->id, 'arrived_at' => now()]);
            DB::table('shipment_items')->insert(['company_id' => $admin->company_id, 'shipment_id' => $shipment,
                'purchase_order_item_id' => $line, 'received_quantity' => 4, 'rejected_quantity' => 1]);
        }
    }
}
