<?php

namespace Tests\Feature\Company;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, User, Warehouse};
use App\Services\{PermissionService, TenantSessionCredentials};
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\AuthorizationTestCase;

class WarehouseApiTest extends AuthorizationTestCase
{
    private const API = '/api/company';
    private const PASSWORD = 'Disposable warehouse test password';
    private ?string $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
    }

    public function test_warehouse_metadata_listing_validation_and_unique_codes(): void
    {
        $company = $this->operationalCompany();
        $other = $this->operationalCompany();
        $foreign = $this->warehouse($other);
        $foreign->update(['code' => 'BAY-1']);
        $this->login($this->account($company));

        $this->send('POST', '/warehouses', ['name' => 'Incomplete'])->assertUnprocessable()->assertJsonValidationErrors(['address', 'code']);
        $this->send('POST', '/warehouses', $this->warehouseData() + ['company_id' => $other->id, 'is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'is_active']);
        $this->send('POST', '/warehouses?company_id='.$other->id, $this->warehouseData())->assertUnprocessable();
        $this->send('POST', '/warehouses', $this->warehouseData(str_repeat('x', 65)))->assertUnprocessable()->assertJsonValidationErrors('code');
        $id = $this->send('POST', '/warehouses', $this->warehouseData(' BAY-1 '))->assertCreated()
            ->assertJsonPath('data.code', 'BAY-1')->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.company_id')->json('data.id');
        $this->assertDatabaseHas('warehouses', ['id' => $id, 'company_id' => $company->id]);
        $this->send('GET', '/warehouses?search=%25_&per_page=1&sort=code&direction=desc')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->send('GET', '/warehouses?is_active=0')->assertOk()->assertJsonPath('meta.total', 0);
        $this->send('GET', '/warehouses?search=a&sort=company_id&per_page=101')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'sort', 'per_page']);
        $this->send('GET', "/warehouses/$id", (object) [])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->send('GET', "/warehouses/$id")->assertOk()->assertJsonPath('data.description', null);
        $this->send('PATCH', "/warehouses/$id", (object) [])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->send('PATCH', "/warehouses/$id", ['name' => 'West depot', 'description' => 'Bay access'])->assertOk()
            ->assertJsonPath('data.name', 'West depot');
        $this->send('POST', '/warehouses', $this->warehouseData('BAY-2'))->assertCreated();
        $this->send('PATCH', "/warehouses/$id", ['code' => 'BAY-2'])->assertConflict()->assertJsonPath('code', 'warehouse_code_taken');
        $this->send('PATCH', "/warehouses/$id/deactivate", ['is_active' => false])->assertUnprocessable();
        $this->send('PATCH', "/warehouses/$id/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('POST', '/warehouses', $this->warehouseData('BAY-1'))->assertConflict()->assertJsonPath('code', 'warehouse_code_taken');
        $this->send('GET', '/warehouses/options')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'BAY-2');
        $this->send('GET', '/warehouses?is_active=0')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->send('GET', '/warehouses/not-a-number')->assertNotFound()->assertJsonPath('code', 'resource_not_found');
    }

    public function test_capacity_uses_purchased_snapshot_and_matches_dashboard_and_usage(): void
    {
        $company = $this->company();
        $subscription = $this->subscribe($company, ['plan_snapshot' => ['warehouse_limit' => 1, 'part_limit' => 5, 'employee_limit' => 2]]);
        $subscription->plan->update(['warehouse_limit' => 30]);
        $active = $this->warehouse($company);
        $inactive = $this->warehouse($company, false);
        $admin = $this->account($company);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $this->assign($employee, $active, $admin);
        $this->warehouse($this->company());
        $category = DB::table('categories')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture category']);
        foreach ([true, false] as $state) {
            DB::table('parts')->insert(['company_id' => $company->id, 'category_id' => $category, 'name' => 'Fixture part',
                'sku' => 'FIXTURE-'.(int) $state, 'is_active' => $state]);
        }
        $this->login($admin);

        $this->send('GET', '/dashboard')->assertOk()->assertJsonPath('data.warehouse_count', 1)->assertJsonPath('data.part_count', 1)
            ->assertJsonPath('data.usage.warehouses.available', 0)->assertJsonPath('data.usage.parts.used', 1);
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.warehouses.used', 1)->assertJsonPath('data.parts.used', 1)
            ->assertJsonPath('data.warehouses.over_limit', false);
        $this->send('POST', '/warehouses', $this->warehouseData())->assertConflict()->assertJsonPath('code', 'warehouse_limit_reached');
        $this->send('PATCH', "/warehouses/{$inactive->id}/activate")->assertConflict()->assertJsonPath('code', 'warehouse_limit_reached');
        $this->send('PATCH', "/warehouses/{$active->id}/activate")->assertOk();
        $this->send('PATCH', "/warehouses/{$active->id}/deactivate")->assertOk();
        $this->assertDatabaseHas('warehouse_users', ['warehouse_id' => $active->id, 'user_id' => $employee->id]);
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.warehouses.available', 1);
        $this->send('PATCH', "/warehouses/{$inactive->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);

        $subscription->forceFill(['plan_snapshot' => ['warehouse_limit' => null]])->save();
        $this->send('PATCH', "/warehouses/{$active->id}/activate")->assertOk();
        $this->send('POST', '/warehouses', $this->warehouseData())->assertCreated();
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.warehouses.used', 3)
            ->assertJsonPath('data.warehouses.limit_state', 'unlimited')->assertJsonPath('data.warehouses.available', null);

        foreach ([['name' => 'Missing'], ['warehouse_limit' => 0], ['warehouse_limit' => '4']] as $snapshot) {
            $subscription->forceFill(['plan_snapshot' => $snapshot])->save();
            $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.warehouses.limit_state', 'unknown');
            $this->send('POST', '/warehouses', $this->warehouseData('NO-SEAT'))->assertConflict()->assertJsonPath('code', 'warehouse_limit_unavailable');
            $this->send('PATCH', "/warehouses/{$active->id}/activate")->assertOk();
        }

        $subscription->forceFill(['plan_snapshot' => ['warehouse_limit' => 1]])->save();
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.warehouses.over_limit', true)
            ->assertJsonPath('data.warehouses.available', 0);
        $this->send('PATCH', "/warehouses/{$active->id}", ['name' => 'Retained above limit'])->assertOk();
        $this->send('POST', '/warehouses', $this->warehouseData('NO-SEAT'))->assertConflict()->assertJsonPath('code', 'warehouse_limit_reached');
        $this->assertDatabaseMissing('warehouses', ['company_id' => $company->id, 'code' => 'NO-SEAT']);
        $this->assertSame(3, Warehouse::where('company_id', $company->id)->where('is_active', true)->count());
    }

    public function test_floors_and_shelves_use_scoped_identities_and_explicit_child_first_lifecycle(): void
    {
        $company = $this->operationalCompany();
        $warehouse = $this->warehouse($company);
        $other = $this->warehouse($company);
        $this->login($this->account($company));
        $root = '/warehouses/'.$warehouse->id;
        $floors = "$root/floors";
        $floorId = $this->send('POST', $floors, ['name' => 'Ground', 'floor_number' => 0])->assertCreated()
            ->assertJsonPath('data.warehouse_id', $warehouse->id)->assertJsonPath('data.floor_number', 0)->json('data.id');
        $basementId = $this->send('POST', $floors, ['name' => 'Basement', 'floor_number' => -1])->assertCreated()->json('data.id');
        $this->send('POST', "/warehouses/{$other->id}/floors", ['name' => 'Other ground', 'floor_number' => 0])->assertCreated();
        $this->send('GET', $floors)->assertOk()->assertJsonPath('data.0.id', $basementId);
        $this->send('GET', "$floors?floor_number=-1&per_page=1")->assertOk()->assertJsonPath('data.0.id', $basementId);
        foreach ([-32769, 32768, '0', 0.5] as $floorNumber) {
            $this->send('POST', $floors, ['name' => 'Invalid', 'floor_number' => $floorNumber])->assertUnprocessable()->assertJsonValidationErrors('floor_number');
        }
        $this->send('POST', $floors, ['name' => 'Duplicate', 'floor_number' => 0])->assertConflict()->assertJsonPath('code', 'floor_number_taken');
        $this->send('PATCH', "$floors/$floorId", ['warehouse_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
        $this->send('PATCH', "$floors/$floorId", ['name' => 'Main floor'])->assertOk();
        $this->send('GET', "$floors/$floorId")->assertOk()->assertJsonPath('data.name', 'Main floor');

        $shelves = "$floors/$floorId/shelves";
        $shelfId = $this->send('POST', $shelves, ['code' => 'A-1'])->assertCreated()->assertJsonPath('data.warehouse_floor_id', $floorId)->json('data.id');
        $this->send('POST', "$floors/$basementId/shelves", ['code' => 'A-1'])->assertCreated();
        $this->send('POST', $shelves, ['code' => 'A-1'])->assertConflict()->assertJsonPath('code', 'shelf_code_taken');
        $this->send('PATCH', "$shelves/$shelfId", ['warehouse_floor_id' => $basementId, 'quantity' => 8])->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_floor_id', 'quantity']);
        $this->send('PATCH', "$shelves/$shelfId", ['description' => 'Label corrected'])->assertOk();
        $this->send('GET', "$shelves/$shelfId")->assertOk()->assertJsonPath('data.description', 'Label corrected');
        $this->send('GET', "$shelves?search=A-1")->assertOk()->assertJsonPath('data.0.id', $shelfId);
        $this->send('PATCH', "$floors/$floorId/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_active_children');
        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_active_children');
        $this->send('PATCH', "$shelves/$shelfId/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('PATCH', "$floors/$floorId/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('POST', $shelves, ['code' => 'NEW'])->assertConflict()->assertJsonPath('code', 'floor_inactive');
        $this->send('PATCH', "$shelves/$shelfId/activate")->assertConflict()->assertJsonPath('code', 'floor_inactive');
        $this->send('PATCH', "$floors/$floorId/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->send('PATCH', "$shelves/$shelfId/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $other->forceFill(['is_active' => false])->save();
        $this->send('POST', "/warehouses/{$other->id}/floors", ['name' => 'Blocked', 'floor_number' => 1])->assertConflict()
            ->assertJsonPath('code', 'warehouse_inactive');
        $this->assertDatabaseCount('inventory', 0);
    }

    public function test_operational_access_uses_persisted_roles_assignments_and_permissions(): void
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $manager = $this->account($company, UserRole::WarehouseManager);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $assigned = $this->warehouse($company);
        $unassigned = $this->warehouse($company);
        $inactive = $this->warehouse($company, false);
        $foreign = $this->warehouse($this->company());
        foreach ([$manager, $employee, $officer] as $actor) {
            $this->assign($actor, $assigned, $admin);
        }
        $this->assign($manager, $inactive, $admin);
        $floor = $this->fixtureFloor($assigned, false);
        $foreignFloor = $this->fixtureFloor($foreign);
        $shelf = $this->fixtureShelf($assigned, $floor, false);
        $otherFloor = $this->fixtureFloor($unassigned);
        $root = '/warehouses/'.$assigned->id;

        $this->send('GET', '/warehouses')->assertUnauthorized();
        $this->login($manager);
        $this->send('GET', '/warehouses')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $assigned->id);
        $this->send('GET', "/warehouses/{$unassigned->id}")->assertForbidden();
        $this->send('GET', "/warehouses/{$inactive->id}")->assertForbidden();
        $this->send('GET', "$root/floors/$floor/shelves/$shelf")->assertOk();
        $this->send('GET', "$root/floors/$foreignFloor")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('GET', "$root/floors/$otherFloor")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('GET', "/warehouses/{$unassigned->id}/floors/$otherFloor/shelves/$shelf")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('PATCH', $root, ['name' => 'Assigned manager update'])->assertOk();
        $this->send('PATCH', "$root/floors/$floor", ['name' => 'Maintenance'])->assertOk();
        $this->send('POST', "$root/floors", ['name' => 'Manager floor', 'floor_number' => 2])->assertCreated();
        $this->send('POST', '/warehouses', $this->warehouseData())->assertForbidden()->assertJsonPath('code', 'role_denied');
        $this->send('PATCH', "$root/deactivate")->assertForbidden();
        $this->send('GET', '/warehouses/options')->assertForbidden();
        $this->send('GET', '/settings')->assertForbidden();

        app(PermissionService::class)->revoke($admin, $manager, 'company.warehouses.manage');
        $this->send('PATCH', $root, ['name' => 'Revoked update'])->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->send('GET', "$root/floors/$floor")->assertForbidden();
        app(PermissionService::class)->grant($admin, $manager, 'company.warehouses.manage');
        $this->send('GET', "$root/floors/$floor")->assertOk();
        foreach ([$employee, $officer] as $actor) {
            $this->login($actor);
            $this->send('GET', "$root/floors?is_active=0")->assertOk()->assertJsonPath('meta.total', 0);
            $this->send('GET', "$root/floors/$floor")->assertForbidden();
            $this->send('POST', "$root/floors", ['name' => 'Unauthorized', 'floor_number' => 4])->assertForbidden();
        }
        app(PermissionService::class)->revoke($admin, $officer, 'company.warehouses.view');
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->login($admin);
        $this->send('GET', "/warehouses/{$foreign->id}")->assertNotFound()->assertJsonPath('code', 'resource_not_found');
        $this->send('GET', "/warehouses/{$inactive->id}")->assertOk();
        $this->login(User::factory()->superAdmin()->create(['password' => self::PASSWORD]));
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'role_denied');
    }

    public function test_password_account_company_and_subscription_eligibility_gates_remain_in_effect(): void
    {
        $company = $this->company();
        $admin = $this->account($company);
        $this->login($admin);
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $this->send('GET', '/account-status')->assertOk();
        $this->subscribe($company);
        $this->subscribe($company);
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'company_inactive');
        $admin->forceFill(['must_change_password' => true])->save();
        $this->send('GET', '/warehouses')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $admin->forceFill(['is_active' => false])->save();
        $this->send('GET', '/warehouses')->assertForbidden();
        $eligible = $this->account($this->operationalCompany());
        $this->login($eligible);
        app(TenantSessionCredentials::class)->rotate($eligible);
        $eligible->save();
        $this->send('GET', '/warehouses')->assertUnauthorized();
    }

    public function test_warehouse_writes_require_csrf_on_stateful_requests(): void
    {
        $this->login($this->account($this->operationalCompany()));
        config(['sanctum.middleware.validate_csrf_token' => WarehouseCsrfInTests::class]);

        $this->send('POST', '/warehouses', $this->warehouseData())->assertStatus(419);
        $this->assertDatabaseCount('warehouses', 0);
        $this->send('POST', '/warehouses', $this->warehouseData(), session()->token())->assertCreated();
    }

    public function test_stock_and_unfinished_work_block_deactivation_without_changing_history(): void
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $warehouse = $this->warehouse($company);
        $floor = $this->fixtureFloor($warehouse);
        $shelf = $this->fixtureShelf($warehouse, $floor);
        $category = DB::table('categories')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture category']);
        $part = DB::table('parts')->insertGetId(['company_id' => $company->id, 'category_id' => $category, 'name' => 'Fixture part', 'sku' => 'FIXTURE']);
        $inventory = DB::table('inventory')->insertGetId(['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 3]);
        $supplier = DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture supplier', 'code' => 'FIXTURE', 'phone' => '0000']);
        $order = DB::table('purchase_orders')->insertGetId(['company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier, 'created_by' => $admin->id, 'order_number' => 'FIXTURE', 'currency' => 'JOD', 'status' => 'partially_received']);
        $orderedItem = DB::table('purchase_order_items')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => 1, 'unit_cost' => '12.125']);
        $shipment = DB::table('shipments')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order, 'shipment_number' => 'FIXTURE',
            'status' => 'draft', 'arrived_at' => now(), 'received_by' => $admin->id]);
        $item = DB::table('shipment_items')->insertGetId(['company_id' => $company->id, 'shipment_id' => $shipment,
            'purchase_order_item_id' => $orderedItem, 'received_quantity' => 1]);
        $this->login($admin);
        $root = '/warehouses/'.$warehouse->id;
        $floorPath = "$root/floors/$floor";
        $shelfPath = "$floorPath/shelves/$shelf";

        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_active_children');
        $this->send('PATCH', "$shelfPath/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_stock');
        $this->assertDatabaseHas('inventory', ['id' => $inventory, 'quantity' => 3]);
        $this->assertDatabaseHas('shelves', ['id' => $shelf, 'is_active' => true]);
        DB::table('shelves')->where('id', $shelf)->update(['is_active' => false]);
        $this->send('PATCH', "$floorPath/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_stock');
        DB::table('warehouse_floors')->where('id', $floor)->update(['is_active' => false]);
        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_stock');
        DB::table('inventory')->where('id', $inventory)->update(['quantity' => 0]);
        foreach (['draft', 'pending_approval', 'approved', 'ordered', 'partially_received', 'RECEIVED', 'legacy'] as $state) {
            DB::table('purchase_orders')->where('id', $order)->update(['status' => $state]);
            $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_open_purchase_orders');
        }
        DB::table('purchase_orders')->where('id', $order)->update(['status' => 'received']);
        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_draft_shipments');

        DB::table('warehouse_floors')->where('id', $floor)->update(['is_active' => true]);
        $this->send('PATCH', "$floorPath/deactivate")->assertOk();
        $allocation = DB::table('shipment_allocations')->insertGetId(['company_id' => $company->id, 'shipment_item_id' => $item, 'shelf_id' => $shelf, 'quantity' => 1]);
        $movement = DB::table('stock_movements')->insertGetId(['company_id' => $company->id, 'part_id' => $part,
            'movement_type' => 'receipt', 'quantity' => 1, 'to_shelf_id' => $shelf, 'performed_by' => $admin->id,
            'shipment_allocation_id' => $allocation, 'idempotency_key' => (string) Str::uuid(), 'occurred_at' => now()]);
        DB::table('shelves')->where('id', $shelf)->update(['is_active' => true]);
        $this->send('PATCH', "$shelfPath/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_draft_shipments');
        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_active_children');

        $other = $this->warehouse($company);
        DB::table('purchase_orders')->where('id', $order)->update(['warehouse_id' => $other->id]);
        DB::table('shelves')->where('id', $shelf)->update(['is_active' => false]);
        DB::table('warehouse_floors')->where('id', $floor)->update(['is_active' => true]);
        $this->send('PATCH', "$floorPath/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_draft_shipments');
        DB::table('warehouse_floors')->where('id', $floor)->update(['is_active' => false]);
        $this->send('PATCH', "$root/deactivate")->assertConflict()->assertJsonPath('code', 'location_has_draft_shipments');

        DB::table('shipments')->where('id', $shipment)->update(['status' => 'confirmed']);
        DB::table('purchase_orders')->where('id', $order)->update(['warehouse_id' => $warehouse->id]);
        DB::table('shelves')->where('id', $shelf)->update(['is_active' => true]);
        $this->send('PATCH', "$shelfPath/deactivate")->assertOk();
        $this->send('PATCH', "$root/deactivate")->assertOk();
        $this->send('PATCH', "$floorPath/activate")->assertConflict()->assertJsonPath('code', 'warehouse_inactive');
        $this->send('PATCH', "$shelfPath", ['description' => 'Historical shelf'])->assertOk();
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'status' => 'received', 'warehouse_id' => $warehouse->id]);
        $this->assertDatabaseHas('shipment_allocations', ['id' => $allocation, 'shelf_id' => $shelf, 'quantity' => 1]);
        $this->assertDatabaseHas('stock_movements', ['id' => $movement, 'to_shelf_id' => $shelf, 'quantity' => 1]);
        $this->assertDatabaseHas('inventory', ['id' => $inventory, 'quantity' => 0]);
    }

    private function operationalCompany(): Company
    {
        $company = $this->company();
        $this->subscribe($company, ['plan_snapshot' => ['warehouse_limit' => 10]]);

        return $company;
    }

    private function account(Company $company, UserRole $role = UserRole::CompanyAdmin): User
    {
        return User::factory()->forCompany($company, $role)->create(['password' => self::PASSWORD]);
    }

    private function warehouseData(string $code = 'BAY-1'): array
    {
        return ['name' => 'Warehouse %_ fixture', 'code' => $code, 'address' => 'Fixture address', 'description' => null];
    }

    private function fixtureFloor(Warehouse $warehouse, bool $active = true): int
    {
        return DB::table('warehouse_floors')->insertGetId(['company_id' => $warehouse->company_id, 'warehouse_id' => $warehouse->id,
            'name' => 'Fixture floor', 'floor_number' => 0, 'is_active' => $active]);
    }

    private function fixtureShelf(Warehouse $warehouse, int $floor, bool $active = true): int
    {
        return DB::table('shelves')->insertGetId(['company_id' => $warehouse->company_id, 'warehouse_floor_id' => $floor,
            'code' => 'FIXTURE', 'is_active' => $active]);
    }

    private function login(User $user): void
    {
        $this->cookie = null;
        $this->send('POST', '/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertNotNull($this->cookie);
    }

    private function send(string $method, string $path, array|object|null $body = null, ?string $token = null): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $cookie = config('session.cookie');
        $url = $path === '/login' ? $path : self::API.$path;
        $headers = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:5173', 'CONTENT_TYPE' => 'application/json'];
        if ($token !== null) {
            $headers['HTTP_X_CSRF_TOKEN'] = $token;
        }
        $response = $this->call($method, $url, [], $this->cookie === null ? [] : [$cookie => $this->cookie], [],
            $headers, $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $this->cookie = $response->getCookie($cookie, false)?->getValue() ?? $this->cookie;

        return $response;
    }
}

class WarehouseCsrfInTests extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}
