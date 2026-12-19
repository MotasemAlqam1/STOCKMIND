<?php

namespace Tests\Feature\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Services\Company\Operations\PartSku;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\AuthorizationTestCase;

class CatalogApiTest extends AuthorizationTestCase
{
    private const PASSWORD = 'Disposable catalog test password';

    private ?string $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
    }

    public function test_categories_have_scoped_identity_and_explicit_lifecycle(): void
    {
        $company = $this->availableCompany();
        $foreign = $this->company();
        $foreignCategory = $this->category($foreign, 'Shared name');
        $this->login($this->account($company));
        $id = $this->send('POST', '/categories', ['name' => ' Shared name ', 'description' => null])->assertCreated()
            ->assertJsonPath('data.name', 'Shared name')->assertJsonPath('data.is_active', true)->assertJsonMissingPath('data.company_id')->json('data.id');
        $this->send('POST', '/categories', ['name' => 'Shared name'])->assertConflict()->assertJsonPath('code', 'category_name_taken');
        $this->send('POST', '/categories', ['name' => 'Blocked', 'company_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->send('GET', '/categories?search=shared&is_active=1&per_page=1&sort=name')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->send('GET', '/categories?sort=company_id&per_page=101')->assertUnprocessable()->assertJsonValidationErrors(['sort', 'per_page']);
        $this->send('GET', "/categories/$foreignCategory")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('GET', "/categories/$id")->assertOk();
        $this->send('PATCH', "/categories/$id", ['description' => 'Updated'])->assertOk()->assertJsonPath('data.description', 'Updated');
        $this->send('PATCH', "/categories/$id", ['is_active' => false])->assertUnprocessable();
        $part = $this->part($company, $id);
        $this->send('PATCH', "/categories/$id/deactivate")->assertConflict()->assertJsonPath('code', 'category_has_active_parts');
        $this->assertDatabaseHas('parts', ['id' => $part, 'is_active' => true]);
        $this->send('PATCH', "/parts/$part/deactivate")->assertOk();
        $this->send('PATCH', "/categories/$id/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('POST', '/categories', ['name' => 'Shared name'])->assertConflict()->assertJsonPath('code', 'category_name_taken');
        $this->send('PATCH', "/categories/$id/activate")->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_parts_search_allowlists_metadata_rules_and_immutable_skus(): void
    {
        $company = $this->availableCompany();
        $foreign = $this->company();
        $category = $this->category($company, 'Parts');
        $inactive = $this->category($company, 'Inactive', false);
        $foreignCategory = $this->category($foreign, 'Foreign');
        $foreignPart = $this->part($foreign, $foreignCategory, ['barcode' => 'UNIQUE-100']);
        $this->login($this->account($company));
        $data = ['category_id' => $category, 'name' => 'Brake pad', 'barcode' => 'UNIQUE-100', 'oem_number' => 'OEM-AB',
            'manufacturer' => 'Component Maker', 'vehicle_make' => 'Roadrunner', 'vehicle_model' => 'Velocity', 'year_from' => 2018, 'year_to' => 2025];
        $this->send('POST', '/parts', array_replace($data, ['category_id' => $foreignCategory]))->assertNotFound();
        $this->send('POST', '/parts', array_replace($data, ['category_id' => $inactive]))->assertConflict()->assertJsonPath('code', 'category_inactive');
        $this->send('POST', '/parts', $data + ['sku' => 'CLIENT', 'quantity' => 3, 'company_id' => $foreign->id, 'image' => 'file.jpg'])
            ->assertUnprocessable()->assertJsonValidationErrors(['sku', 'quantity', 'company_id', 'image']);
        $this->send('POST', '/parts', array_replace($data, ['year_to' => 2017]))->assertUnprocessable()->assertJsonValidationErrors('year_to');
        $this->send('POST', '/parts', array_replace($data, ['year_from' => '2018']))->assertUnprocessable()->assertJsonValidationErrors('year_from');
        $record = $this->send('POST', '/parts', $data)->assertCreated()->assertJsonMissingPath('data.image')->assertJsonMissingPath('data.company_id')->json('data');
        $id = $record['id'];
        $sku = $record['sku'];
        $this->assertMatchesRegularExpression('/\APART-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/', $sku);
        $this->send('POST', '/parts', $data)->assertConflict()->assertJsonPath('code', 'part_barcode_taken');
        $other = $this->send('POST', '/parts', array_replace($data, ['barcode' => null]))->assertCreated()->json('data');
        $this->assertNotSame($sku, $other['sku']);
        $this->send('POST', '/parts', ['category_id' => $category, 'name' => 'Second null barcode'])->assertCreated();
        foreach (['Brake', $sku, 'OEM-AB', 'UNIQUE-100', 'Component', 'Roadrunner', 'Velocity'] as $search) {
            $this->send('GET', '/parts?'.http_build_query(['search' => $search, 'barcode' => 'UNIQUE-100', 'category_id' => $category,
                'per_page' => 1, 'sort' => 'manufacturer']))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        }
        $this->send('GET', '/parts?sku='.$sku)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->send('GET', '/parts?oem_number=OEM-AB')->assertOk()->assertJsonPath('meta.total', 2);
        $this->send('GET', '/parts?category_id='.$foreignCategory)->assertNotFound();
        $this->send('GET', '/parts?warehouse_id=20')->assertUnprocessable();
        $this->send('GET', "/parts/$foreignPart")->assertNotFound();
        $this->send('GET', "/parts/$id")->assertOk()->assertJsonPath('data.sku', $sku);
        $this->send('PATCH', "/parts/$id", ['year_from' => 2026, 'name' => 'Rejected'])->assertUnprocessable()->assertJsonValidationErrors('year_to');
        $this->assertDatabaseHas('parts', ['id' => $id, 'name' => 'Brake pad', 'year_from' => 2018]);
        $this->send('PATCH', "/parts/$id", ['sku' => 'CHANGED'])->assertUnprocessable();
        $this->send('PATCH', "/parts/$id", ['category_id' => $inactive])->assertConflict()->assertJsonPath('code', 'category_inactive');
        $this->send('PATCH', "/parts/$id", ['year_to' => null])->assertOk()->assertJsonPath('data.sku', $sku);
        $this->send('PATCH', "/parts/$id/deactivate")->assertOk()->assertJsonPath('data.sku', $sku);
        $this->send('PATCH', "/parts/$id", ['category_id' => $inactive])->assertOk();
        $this->send('PATCH', "/parts/$id/activate")->assertConflict()->assertJsonPath('code', 'category_inactive');
        $this->send('PATCH', "/parts/$id", ['category_id' => $category])->assertOk();
        $this->send('PATCH', "/parts/$id/activate")->assertOk()->assertJsonPath('data.sku', $sku);
        $this->assertDatabaseCount('inventory', 0);
    }

    public function test_part_usage_and_capacity_use_the_purchased_snapshot(): void
    {
        $company = $this->company();
        $subscription = $this->subscribe($company, ['plan_snapshot' => ['part_limit' => 1, 'warehouse_limit' => 2]]);
        $subscription->plan->update(['part_limit' => 80]);
        $category = $this->category($company, 'Capacity');
        $inactive = $this->part($company, $category, ['is_active' => false]);
        $this->login($this->account($company));
        $input = ['category_id' => $category, 'name' => 'Capacity part'];
        $id = $this->send('POST', '/parts', $input)->assertCreated()->json('data.id');
        $this->send('GET', '/dashboard')->assertOk()->assertJsonPath('data.part_count', 1)->assertJsonPath('data.usage.parts.available', 0);
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.parts.used', 1)->assertJsonPath('data.parts.over_limit', false);
        $this->send('POST', '/parts', $input + ['barcode' => null])->assertConflict()->assertJsonPath('code', 'part_limit_reached');
        $this->send('PATCH', "/parts/$inactive/activate")->assertConflict()->assertJsonPath('code', 'part_limit_reached');
        $this->send('PATCH', "/parts/$id/activate")->assertOk();
        $this->send('PATCH', "/parts/$id/deactivate")->assertOk();
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.parts.available', 1);
        $this->send('PATCH', "/parts/$inactive/activate")->assertOk();

        foreach ([['name' => 'Missing'], ['part_limit' => 0], ['part_limit' => '3']] as $snapshot) {
            $subscription->forceFill(['plan_snapshot' => $snapshot])->save();
            $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.parts.limit_state', 'unknown');
            $this->send('POST', '/parts', $input)->assertConflict()->assertJsonPath('code', 'part_limit_unavailable');
            $this->send('PATCH', "/parts/$id/activate")->assertConflict()->assertJsonPath('code', 'part_limit_unavailable');
            $this->send('PATCH', "/parts/$inactive/activate")->assertOk();
        }
        $subscription->forceFill(['plan_snapshot' => ['part_limit' => null]])->save();
        $this->send('PATCH', "/parts/$id/activate")->assertOk();
        $this->send('POST', '/parts', $input)->assertCreated();
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.parts.used', 3)->assertJsonPath('data.parts.limit_state', 'unlimited');
        $subscription->forceFill(['plan_snapshot' => ['part_limit' => 1]])->save();
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.parts.over_limit', true)->assertJsonPath('data.parts.available', 0);
        $this->send('PATCH', "/parts/$id", ['name' => 'Above-limit edit'])->assertOk();
        $this->send('POST', '/parts', $input)->assertConflict()->assertJsonPath('code', 'part_limit_reached');
        $this->assertDatabaseCount('parts', 3);
        $this->assertSame(3, DB::table('parts')->where('is_active', true)->count());
    }

    public function test_sku_collisions_retry_after_rollback_and_preserve_the_existing_row(): void
    {
        $company = $this->availableCompany(2);
        $category = $this->category($company, 'Collision');
        $used = (new PartSku)->generate();
        $next = (new PartSku)->generate();
        $this->part($company, $category, ['sku' => $used, 'is_active' => false]);
        $generator = $this->mock(PartSku::class);
        $generator->shouldReceive('generate')->times(2)->andReturn($used, $next);
        $this->login($this->account($company));
        $this->send('POST', '/parts', ['category_id' => $category, 'name' => 'Retried'])->assertCreated()->assertJsonPath('data.sku', $next);
        $this->assertDatabaseHas('parts', ['sku' => $used, 'is_active' => false]);
        $this->assertDatabaseCount('parts', 2);
    }

    public function test_sku_retry_exhaustion_and_barcode_violations_are_distinct(): void
    {
        $company = $this->availableCompany();
        $category = $this->category($company, 'Exhaustion');
        $used = (new PartSku)->generate();
        $next = (new PartSku)->generate();
        $this->part($company, $category, ['sku' => $used, 'barcode' => 'RETAINED']);
        $generator = $this->mock(PartSku::class);
        $generator->shouldReceive('generate')->times(4)->andReturn($used, $used, $used, $next);
        $this->login($this->account($company));
        $input = ['category_id' => $category, 'name' => 'Rejected insert'];
        $this->send('POST', '/parts', $input)->assertConflict()->assertJsonPath('code', 'part_sku_generation_conflict');
        $this->send('POST', '/parts', $input + ['barcode' => 'RETAINED'])->assertConflict()->assertJsonPath('code', 'part_barcode_taken');
        $this->assertDatabaseCount('parts', 1);
    }

    public function test_supplier_crud_uses_tenant_scope_and_preserves_completed_orders(): void
    {
        $company = $this->availableCompany();
        $foreign = $this->company();
        $foreignSupplier = $this->supplier($foreign, 'SUP-01');
        $admin = $this->account($company);
        $this->login($admin);
        $data = ['name' => 'Main supplier', 'code' => 'SUP-01', 'phone' => '00001234', 'contact_person' => 'Main Contact'];
        $id = $this->send('POST', '/suppliers', $data)->assertCreated()->assertJsonPath('data.phone', '00001234')->json('data.id');
        $this->send('GET', '/suppliers?search=contact&is_active=1&per_page=1&sort=code')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('meta.total', 1);
        $this->send('GET', "/suppliers/$id")->assertOk();
        $this->send('GET', "/suppliers/$foreignSupplier")->assertNotFound();
        $this->send('PATCH', "/suppliers/$id", ['company_id' => $foreign->id])->assertUnprocessable();
        $this->send('PATCH', "/suppliers/$id", ['email' => 'supplier@example.test'])->assertOk()->assertJsonPath('data.email', 'supplier@example.test');
        $order = $this->order($company, $admin, $id, 'approved');
        $this->send('PATCH', "/suppliers/$id/deactivate")->assertConflict()->assertJsonPath('code', 'supplier_has_open_purchase_orders');
        DB::table('purchase_orders')->where('id', $order)->update(['status' => 'received']);
        $shipment = $this->shipment($company, $admin, $order);
        $this->send('PATCH', "/suppliers/$id/deactivate")->assertConflict()->assertJsonPath('code', 'supplier_has_draft_shipments');
        DB::table('shipments')->where('id', $shipment)->update(['status' => 'confirmed']);
        $this->send('PATCH', "/suppliers/$id/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('POST', '/suppliers', $data)->assertConflict()->assertJsonPath('code', 'supplier_code_taken');
        $this->send('PATCH', "/suppliers/$id/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'supplier_id' => $id, 'status' => 'received']);
    }

    public function test_part_deactivation_preserves_stock_and_procurement_history(): void
    {
        $company = $this->availableCompany();
        $admin = $this->account($company);
        $category = $this->category($company, 'Dependencies');
        $part = $this->part($company, $category);
        $supplier = $this->supplier($company, 'DEPS');
        $order = $this->order($company, $admin, $supplier, 'pending_approval');
        $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => 1, 'unit_cost' => '15.125']);
        $shipment = $this->shipment($company, $admin, $order);
        DB::table('shipment_items')->insert(['company_id' => $company->id, 'shipment_id' => $shipment, 'purchase_order_item_id' => $line, 'received_quantity' => 1]);
        $warehouse = $this->warehouse($company);
        $floor = DB::table('warehouse_floors')->insertGetId(['company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'floor_number' => 0, 'name' => 'Ground']);
        $shelf = DB::table('shelves')->insertGetId(['company_id' => $company->id, 'warehouse_floor_id' => $floor, 'code' => 'A']);
        $inventory = DB::table('inventory')->insertGetId(['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 4]);
        $movement = DB::table('stock_movements')->insertGetId(['company_id' => $company->id, 'part_id' => $part, 'to_shelf_id' => $shelf,
            'movement_type' => 'receipt', 'quantity' => 4, 'performed_by' => $admin->id, 'idempotency_key' => (string) Str::uuid(), 'occurred_at' => now()]);
        DB::table('replenishment_settings')->insert(['company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'part_id' => $part, 'target_coverage_days' => 2]);
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'supplier_id' => $supplier, 'part_id' => $part, 'unit_cost' => '10.250']);
        $this->login($admin);
        $path = "/parts/$part/deactivate";
        $this->send('PATCH', $path)->assertConflict()->assertJsonPath('code', 'part_has_stock');
        $this->assertDatabaseHas('inventory', ['id' => $inventory, 'quantity' => 4]);
        DB::table('inventory')->where('id', $inventory)->update(['quantity' => 0]);
        $this->send('PATCH', $path)->assertConflict()->assertJsonPath('code', 'part_has_open_purchase_orders');
        DB::table('purchase_orders')->where('id', $order)->update(['status' => 'received']);
        $this->send('PATCH', $path)->assertConflict()->assertJsonPath('code', 'part_has_draft_shipments');
        $this->assertDatabaseHas('parts', ['id' => $part, 'is_active' => true]);
        DB::table('shipments')->where('id', $shipment)->update(['status' => 'cancelled']);
        $this->send('PATCH', $path)->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('inventory', ['id' => $inventory, 'quantity' => 0]);
        $this->assertDatabaseHas('stock_movements', ['id' => $movement, 'quantity' => 4]);
        $this->assertDatabaseHas('supplier_parts', ['supplier_id' => $supplier, 'part_id' => $part, 'is_active' => true]);
        $this->assertDatabaseHas('replenishment_settings', ['part_id' => $part]);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line, 'unit_cost' => '15.125']);
    }

    public function test_supplier_part_links_preserve_exact_terms_and_pair_identity(): void
    {
        $company = $this->availableCompany();
        $foreign = $this->company();
        $category = $this->category($company, 'Source parts');
        $part = $this->part($company, $category, ['name' => 'Front pad']);
        $supplier = $this->supplier($company, 'SOURCE');
        $other = $this->supplier($company, 'OTHER');
        $foreignPart = $this->part($foreign, $this->category($foreign, 'Foreign'));
        $foreignSupplier = $this->supplier($foreign, 'SOURCE');
        $admin = $this->account($company);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $order = $this->order($company, $admin, $supplier, 'received');
        $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => 1, 'unit_cost' => '17.015']);
        $this->login($officer);
        $root = "/suppliers/$supplier/parts";
        $link = "$root/$part";
        $input = ['part_id' => $part, 'unit_cost' => '19.450'];
        $this->send('GET', $link)->assertNotFound();
        $this->send('POST', "/suppliers/$foreignSupplier/parts", $input)->assertNotFound();
        $this->send('POST', $root, array_replace($input, ['part_id' => $foreignPart]))->assertNotFound();
        $id = $this->send('POST', $root, $input)->assertCreated()->assertJsonPath('data.unit_cost', '19.450')->assertJsonPath('data.currency', 'JOD')
            ->assertJsonPath('data.lead_time_days', 0)->assertJsonPath('data.minimum_order_quantity', 1)->assertJsonPath('data.is_procurement_eligible', true)->json('data.id');
        $this->send('GET', "$root?search=front&per_page=1")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->send('GET', "/parts/$part/suppliers?search=source")->assertOk()->assertJsonPath('data.0.id', $id);
        $this->send('GET', $link)->assertOk()->assertJsonPath('data.part.id', $part);
        $this->send('GET', "/suppliers/$other/parts/$part")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('PATCH', "/suppliers/$other/parts/$part/activate")->assertNotFound();
        $this->send('PATCH', $link, ['part_id' => $foreignPart, 'currency' => 'USD'])->assertUnprocessable()->assertJsonValidationErrors(['part_id', 'currency']);
        foreach ([0, 1.25, '0', '0.000', '-1.00', '1e1', '1.0001', '1000000000.000'] as $cost) {
            $this->send('PATCH', $link, ['unit_cost' => $cost])->assertUnprocessable()->assertJsonValidationErrors('unit_cost');
        }
        $this->send('PATCH', $link, ['lead_time_days' => -1, 'minimum_order_quantity' => 0])->assertUnprocessable()
            ->assertJsonValidationErrors(['lead_time_days', 'minimum_order_quantity']);
        $this->send('PATCH', $link, ['unit_cost' => '999999999.999', 'lead_time_days' => 4294967295, 'minimum_order_quantity' => 4294967295])->assertOk()
            ->assertJsonPath('data.unit_cost', '999999999.999')->assertJsonPath('data.lead_time_days', 4294967295)
            ->assertJsonPath('data.minimum_order_quantity', 4294967295);
        $this->send('PATCH', "$link/deactivate")->assertOk()->assertJsonPath('data.is_procurement_eligible', false);
        $this->send('POST', $root, $input)->assertConflict()->assertJsonPath('code', 'supplier_part_exists');
        $this->send('PATCH', "$link/activate")->assertOk()->assertJsonPath('data.id', $id);
        $this->send('PATCH', "/suppliers/$supplier/deactivate")->assertOk();
        $this->send('GET', $link)->assertOk()->assertJsonPath('data.is_active', true)->assertJsonPath('data.is_procurement_eligible', false);
        $this->send('PATCH', "$link/activate")->assertConflict()->assertJsonPath('code', 'supplier_inactive');
        $this->send('PATCH', $link, ['unit_cost' => '0.001'])->assertOk()->assertJsonPath('data.unit_cost', '0.001');
        $this->send('PATCH', "/suppliers/$supplier/activate")->assertOk();
        $this->login($admin);
        $this->send('PATCH', "/parts/$part/deactivate")->assertOk();
        $this->send('POST', "/suppliers/$other/parts", $input)->assertConflict()->assertJsonPath('code', 'part_inactive');
        $this->login($officer);
        $this->send('GET', $link)->assertOk()->assertJsonPath('data.part', null)->assertJsonPath('data.part_id', $part);
        $this->send('GET', "$root?search=front")->assertOk()->assertJsonPath('meta.total', 0);
        $this->send('GET', "/parts/$part/suppliers")->assertNotFound();
        $this->send('POST', "/suppliers/$other/parts", $input)->assertNotFound();
        $this->send('PATCH', "$link/activate")->assertConflict()->assertJsonPath('code', 'part_inactive');
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line, 'unit_cost' => '17.015']);
        $this->assertDatabaseCount('supplier_parts', 1);
    }

    public function test_parts_list_loads_only_authorized_category_names_in_one_query(): void
    {
        $company = $this->availableCompany();
        $foreign = $this->availableCompany();
        $admin = $this->account($company);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $category = $this->category($company, 'Own category');
        $secondCategory = $this->category($company, 'Second category');
        $first = $this->part($company, $category);
        $second = $this->part($company, $secondCategory);
        $foreignPart = $this->part($foreign, $this->category($foreign, 'Foreign category'));

        $this->login($employee);
        $list = '/parts?sort=id&direction=asc&per_page=2';
        DB::enableQueryLog();
        try {
            $this->send('GET', $list)->assertOk()->assertJsonPath('meta.total', 2)
                ->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.category_id', $category)
                ->assertJsonPath('data.0.category_name', 'Own category')->assertJsonPath('data.0.image_url', null)
                ->assertJsonPath('data.1.id', $second)->assertJsonPath('data.1.category_name', 'Second category')
                ->assertJsonMissing(['id' => $foreignPart]);
            $this->assertSame(1, $this->categorySelects());

            app(PermissionService::class)->revoke($admin, $employee, 'company.categories.view');
            DB::flushQueryLog();
            $this->send('GET', $list)->assertOk()->assertJsonPath('meta.total', 2)
                ->assertJsonPath('data.0.category_id', $category)->assertJsonMissingPath('data.0.category_name')
                ->assertJsonMissingPath('data.1.category_name');
            $this->assertSame(0, $this->categorySelects());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->send('GET', "/categories/$category")->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->send('GET', "/parts?category_id=$secondCategory&per_page=1")->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $second)
            ->assertJsonMissingPath('data.0.category_name');
    }

    public function test_role_permissions_tenant_sessions_and_catalog_visibility(): void
    {
        $company = $this->availableCompany();
        $admin = $this->account($company);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $manager = $this->account($company, UserRole::WarehouseManager);
        $active = $this->category($company, 'Active');
        $inactive = $this->category($company, 'Inactive', false);
        $hidden = $this->part($company, $inactive);
        $part = $this->part($company, $active);
        $supplier = $this->supplier($company, 'SCOPE');
        $this->send('GET', '/parts')->assertUnauthorized();

        foreach ([$employee, $manager] as $actor) {
            $this->login($actor);
            $this->send('GET', '/categories')->assertOk()->assertJsonPath('meta.total', 1);
            $this->send('GET', "/categories/$inactive")->assertNotFound();
            $this->send('GET', '/parts')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $part);
            $this->send('GET', "/parts/$hidden")->assertNotFound();
            $this->send('GET', '/parts?category_id='.$inactive)->assertNotFound();
            $this->send('POST', '/categories', ['name' => 'Unauthorized'])->assertForbidden();
            $this->send('PATCH', "/parts/$part", ['name' => 'Unauthorized'])->assertForbidden();
            $this->send('GET', '/suppliers')->assertForbidden();
        }
        self::assertFalse(app(PermissionService::class)->canDelegate($manager, 'company.parts.manage'));
        self::assertFalse(app(PermissionService::class)->canDelegate($employee, 'company.suppliers.manage'));
        $this->login($officer);
        $this->send('GET', '/suppliers')->assertOk();
        $this->send('PATCH', "/suppliers/$supplier", ['name' => 'Officer edit'])->assertOk();
        app(PermissionService::class)->revoke($admin, $officer, 'company.parts.view');
        $this->send('GET', "/suppliers/$supplier/parts")->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->send('POST', "/suppliers/$supplier/parts", ['part_id' => $part, 'unit_cost' => '1.000'])->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->send('GET', "/parts/$part/suppliers")->assertForbidden();
        app(PermissionService::class)->revoke($admin, $officer, 'company.suppliers.manage');
        $this->send('PATCH', "/suppliers/$supplier", ['name' => 'Revoked'])->assertForbidden();
        $this->login(User::factory()->superAdmin()->create(['password' => self::PASSWORD]));
        $this->send('GET', '/parts')->assertForbidden()->assertJsonPath('code', 'role_denied');
        $this->login($admin);
        $admin->forceFill(['must_change_password' => true])->save();
        $this->send('GET', '/parts')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $admin->forceFill(['must_change_password' => false])->save();
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->send('GET', '/parts')->assertForbidden()->assertJsonPath('code', 'company_inactive');
        $company->forceFill(['status' => CompanyStatus::Active])->save();
        $this->subscribe($company);
        $this->send('GET', '/parts')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $admin->forceFill(['is_active' => false])->save();
        $this->send('GET', '/parts')->assertForbidden();
        $this->login($this->account($this->company()));
        $this->send('GET', '/categories')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
    }

    private function availableCompany(int $limit = 12): Company
    {
        $company = $this->company();
        $this->subscribe($company, ['plan_snapshot' => ['part_limit' => $limit, 'currency' => 'USD']]);

        return $company;
    }

    private function categorySelects(): int
    {
        return count(array_filter(DB::getQueryLog(), static function (array $entry): bool {
            preg_match('/\bfrom\s+["`]?([a-z_]+)["`]?/i', $entry['query'], $matches);

            return ($matches[1] ?? null) === 'categories';
        }));
    }

    private function account(Company $company, UserRole $role = UserRole::CompanyAdmin): User
    {
        return User::factory()->forCompany($company, $role)->create(['password' => self::PASSWORD]);
    }

    private function category(Company $company, string $name, bool $active = true): int
    {
        return DB::table('categories')->insertGetId(['company_id' => $company->id, 'name' => $name, 'is_active' => $active]);
    }

    private function part(Company $company, int $category, array $attributes = []): int
    {
        return DB::table('parts')->insertGetId(array_replace(['company_id' => $company->id, 'category_id' => $category,
            'name' => 'Fixture part', 'sku' => (new PartSku)->generate()], $attributes));
    }

    private function supplier(Company $company, string $code): int
    {
        return DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => $code.' supplier', 'code' => $code, 'phone' => '0000']);
    }

    private function order(Company $company, User $actor, int $supplier, string $status): int
    {
        return DB::table('purchase_orders')->insertGetId(['company_id' => $company->id, 'supplier_id' => $supplier,
            'warehouse_id' => $this->warehouse($company)->id, 'order_number' => (string) Str::uuid(), 'status' => $status,
            'currency' => $company->currency, 'created_by' => $actor->id]);
    }

    private function shipment(Company $company, User $actor, int $order): int
    {
        return DB::table('shipments')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'shipment_number' => (string) Str::uuid(), 'status' => 'draft', 'arrived_at' => now(), 'received_by' => $actor->id]);
    }

    private function login(User $user): void
    {
        $this->cookie = null;
        $this->send('POST', '/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertNotNull($this->cookie);
    }

    private function send(string $method, string $path, ?array $body = null): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $cookie = config('session.cookie');
        $url = $path === '/login' ? $path : '/api/company'.$path;
        $response = $this->call($method, $url, [], $this->cookie === null ? [] : [$cookie => $this->cookie], [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:5173', 'CONTENT_TYPE' => 'application/json'],
            $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $this->cookie = $response->getCookie($cookie, false)?->getValue() ?? $this->cookie;

        return $response;
    }
}
