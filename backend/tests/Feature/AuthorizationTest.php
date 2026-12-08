<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Shelf;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseFloor;
use App\Services\PermissionService;
use App\Services\WarehouseAccessService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\AuthorizationTestCase;

class AuthorizationTest extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $auth = ['api', 'auth:sanctum', 'user.active'];
        $tenant = [...$auth, 'tenant'];
        $operations = [...$tenant, 'company.active', 'subscription.active'];
        $warehouse = [...$operations, 'permission:company.warehouses.view', 'warehouse.access'];

        Route::get('/authorization-test/platform', fn () => response()->noContent())
            ->middleware([...$auth, 'role:super_admin', 'permission:platform.dashboard.view']);
        Route::get('/authorization-test/multiple-roles', fn () => response()->noContent())
            ->middleware(['role:company_admin,warehouse_manager']);
        Route::get('/authorization-test/unknown', fn () => response()->noContent())
            ->middleware([...$auth, 'permission:company.unregistered']);
        Route::get('/authorization-test/no-permission', fn () => response()->noContent())
            ->middleware([...$auth, 'permission']);
        Route::match(['get', 'post'], '/authorization-test/tenant', fn () => [
            'company_id' => app(TenantContext::class)->requireCompanyId(),
            'warehouses' => Warehouse::query()->forTenant()->pluck('id'),
        ])->middleware($tenant);
        Route::get('/authorization-test/operations', fn () => response()->noContent())
            ->middleware([...$operations, 'permission:company.dashboard.view']);
        Route::get('/authorization-test/adjustment', fn () => response()->noContent())
            ->middleware([...$operations, 'permission:company.inventory.adjust']);
        Route::get('/authorization-test/ai', fn () => response()->noContent())
            ->middleware([...$operations, 'permission:company.ai.use']);
        Route::get('/authorization-test/renew/{company}', fn (Company $company) => response()->noContent())
            ->middleware([...$tenant, 'company.active', 'role:company_admin', 'permission:company.subscription.manage', 'can:renewSubscription,company']);
        Route::get('/authorization-test/warehouse/{warehouse}', fn (Warehouse $warehouse) => response()->noContent())
            ->middleware($warehouse);
        Route::get('/authorization-test/floor/{warehouseFloor}', fn (WarehouseFloor $warehouseFloor) => response()->noContent())
            ->middleware($warehouse);
        Route::get('/authorization-test/shelf/{shelf}', fn (Shelf $shelf) => response()->noContent())
            ->middleware($warehouse);
        Route::get('/authorization-test/nested/{warehouse}/{warehouseFloor}/{shelf}',
            fn (Warehouse $warehouse, WarehouseFloor $warehouseFloor, Shelf $shelf) => response()->noContent())
            ->middleware($warehouse);
        Route::get('/authorization-test/scoped/{warehouse}/{warehouseFloor}/{shelf}',
            fn (Warehouse $warehouse, WarehouseFloor $warehouseFloor, Shelf $shelf) => response()->noContent())
            ->scopeBindings()->middleware($warehouse);
        Route::get('/authorization-test/transfer/{source}/{destination}',
            fn (Warehouse $source, Warehouse $destination) => response()->noContent())
            ->middleware([...$operations, 'permission:company.inventory.transfer', 'warehouse.access:source,destination']);
        Route::get('/authorization-test/without-tenant/{warehouse}', fn (Warehouse $warehouse) => response()->noContent())
            ->middleware($auth);
    }

    public function test_guests_and_only_valid_platform_accounts(): void
    {
        $this->getJson('/authorization-test/platform')->assertUnauthorized();
        $this->getJson('/authorization-test/multiple-roles')->assertUnauthorized();

        $super = User::factory()->superAdmin()->create();
        $this->actingAs($super)->getJson('/authorization-test/platform')->assertNoContent();
        $this->getJson('/authorization-test/operations')->assertForbidden();
        $this->getJson('/authorization-test/unknown')->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->getJson('/authorization-test/no-permission')->assertForbidden();

        $company = $this->company();
        foreach ([UserRole::CompanyAdmin, UserRole::WarehouseEmployee] as $role) {
            $user = User::factory()->forCompany($company, $role)->create();
            $this->actingAs($user)->getJson('/authorization-test/platform')->assertForbidden()->assertJsonPath('code', 'role_denied');
        }

        $inactive = User::factory()->superAdmin()->inactive()->create();
        $this->actingAs($inactive)->getJson('/authorization-test/platform')->assertForbidden();
        $super->company_id = $company->id;
        $super->save();
        $this->actingAs($super)->getJson('/authorization-test/platform')->assertForbidden();

        $missingCompany = User::factory()->create(['company_id' => null]);
        $this->actingAs($missingCompany)->getJson('/authorization-test/operations')->assertForbidden();

        $invalidRole = User::factory()->forCompany($company)->create();
        DB::table('users')->where('id', $invalidRole->id)->update(['role' => 'invalid_role']);
        $this->actingAs($invalidRole)->getJson('/authorization-test/operations')->assertForbidden();
    }

    public function test_role_defaults_and_tenant_boundary_use_current_account(): void
    {
        $company = $this->company();
        $otherCompany = $this->company();
        $warehouse = $this->warehouse($company);
        $otherWarehouse = $this->warehouse($otherCompany);
        $this->subscribe($company);
        $this->subscribe($otherCompany);
        $employee = User::factory()->forCompany($company)->create();
        $manager = User::factory()->forCompany($otherCompany, UserRole::WarehouseManager)->create();

        $this->actingAs($employee)->getJson('/authorization-test/operations')->assertNoContent();
        $this->getJson('/authorization-test/multiple-roles')->assertForbidden();
        $this->getJson('/authorization-test/adjustment')->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->getJson('/authorization-test/tenant?company_id='.$otherCompany->id, ['X-Company-Id' => $otherCompany->id])
            ->assertExactJson(['company_id' => $company->id, 'warehouses' => [$warehouse->id]]);
        $this->postJson('/authorization-test/tenant', ['company_id' => $otherCompany->id])
            ->assertExactJson(['company_id' => $company->id, 'warehouses' => [$warehouse->id]]);
        $this->getJson('/authorization-test/warehouse/'.$otherWarehouse->id)->assertNotFound();
        $this->getJson('/authorization-test/without-tenant/'.$warehouse->id)->assertNotFound();
        $this->assertNull(app(TenantContext::class)->companyId());

        $this->actingAs($manager)->getJson('/authorization-test/multiple-roles')->assertNoContent();
        $this->getJson('/authorization-test/tenant')->assertExactJson(['company_id' => $otherCompany->id, 'warehouses' => [$otherWarehouse->id]]);
        $this->assertNull(app(TenantContext::class)->companyId());
        $this->expectException(NotFoundHttpException::class);
        Warehouse::query()->forTenant()->count();
    }

    public static function restrictedCompanies(): array
    {
        return array_map(fn (CompanyStatus $status) => [$status], [CompanyStatus::Pending, CompanyStatus::Rejected, CompanyStatus::Suspended]);
    }

    #[DataProvider('restrictedCompanies')]
    public function test_company_status_blocks_operations_and_preserves_current_user(CompanyStatus $status): void
    {
        $company = $this->company($status);
        $this->subscribe($company);
        $password = \Illuminate\Support\Str::random(24);
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create(['password' => $password]);

        $login = $this->postJson('/login', ['email' => $admin->email, 'password' => $password])->assertOk();
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue())
            ->withHeader('Origin', 'http://localhost:5173');
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.company.status', $status->value);
        $this->getJson('/authorization-test/operations')->assertForbidden()->assertJsonPath('code', 'company_inactive');
        $this->getJson('/authorization-test/renew/'.$company->id)->assertForbidden();
    }

    public static function invalidSubscriptions(): array
    {
        return [
            'missing' => ['missing'], 'cancelled' => ['cancelled'], 'pending' => ['pending'],
            'expired' => ['expired'], 'future' => ['future'], 'stale active' => ['stale active'],
            'exact expiry' => ['exact expiry'], 'overlap' => ['overlap'], 'inconsistent' => ['inconsistent'],
            'cancellation timestamp' => ['cancellation timestamp'], 'bad snapshot' => ['bad snapshot'],
        ];
    }

    #[DataProvider('invalidSubscriptions')]
    public function test_invalid_subscriptions_are_denied_but_company_admin_can_renew(string $scenario): void
    {
        $this->freezeSecond();
        $company = $this->company();
        $otherCompany = $this->company();
        $this->subscribe($otherCompany);
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();

        if ($scenario !== 'missing') {
            $overrides = match ($scenario) {
                'cancelled' => ['status' => SubscriptionStatus::Cancelled],
                'pending' => ['status' => SubscriptionStatus::Pending],
                'expired' => ['status' => SubscriptionStatus::Expired, 'expires_at' => now()->subHour()],
                'future' => ['starts_at' => now()->addHour()],
                'stale active' => ['expires_at' => now()->subSecond()],
                'exact expiry' => ['expires_at' => now()],
                'inconsistent' => ['starts_at' => null],
                'cancellation timestamp' => ['cancelled_at' => now()->subHour()],
                'bad snapshot' => ['plan_snapshot' => []],
                default => [],
            };
            $this->subscribe($company, $overrides);
        }

        if ($scenario === 'overlap') {
            $this->subscribe($company);
        }

        $this->actingAs($admin)->getJson('/authorization-test/operations')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $this->getJson('/authorization-test/renew/'.$company->id)->assertNoContent();
        $this->getJson('/authorization-test/renew/'.$otherCompany->id)->assertNotFound();
        $employee = User::factory()->forCompany($company)->create();
        $this->actingAs($employee)->getJson('/authorization-test/renew/'.$company->id)->assertForbidden();
    }

    public function test_active_sessions_lose_operational_authorization_after_status_changes(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $employee = User::factory()->forCompany($company)->create();

        $this->actingAs($employee)->getJson('/authorization-test/operations')->assertNoContent();
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->getJson('/authorization-test/operations')->assertForbidden()->assertJsonPath('code', 'company_inactive');

        $company->forceFill(['status' => CompanyStatus::Active])->save();
        DB::table('users')->where('id', $employee->id)->update(['is_active' => false]);
        $this->getJson('/authorization-test/operations')->assertForbidden();
        $this->assertFalse(app(PermissionService::class)->hasPermission($employee, 'company.dashboard.view'));
    }

    public function test_warehouse_assignments_and_nested_resources(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $otherCompany = $this->company();
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $assigned = $this->warehouse($company);
        $second = $this->warehouse($company);
        $unassigned = $this->warehouse($company);
        $inactive = $this->warehouse($company, false);
        $foreign = $this->warehouse($otherCompany);
        foreach ([$assigned, $second, $inactive] as $warehouse) {
            $this->assign($employee, $warehouse, $admin);
        }

        [$floor, $shelf] = $this->addShelf($assigned);
        [$otherFloor, $otherShelf] = $this->addShelf($unassigned);
        [$foreignFloor, $foreignShelf] = $this->addShelf($foreign);

        $this->actingAs($employee);
        $this->getJson('/authorization-test/warehouse/'.$assigned->id)->assertNoContent();
        $this->getJson('/authorization-test/warehouse/'.$second->id)->assertNoContent();
        $this->getJson('/authorization-test/warehouse/'.$unassigned->id)->assertForbidden();
        $this->getJson('/authorization-test/warehouse/'.$inactive->id)->assertForbidden();
        $this->getJson('/authorization-test/warehouse/'.$foreign->id)->assertNotFound();
        $this->getJson('/authorization-test/floor/'.$floor->id)->assertNoContent();
        $this->getJson('/authorization-test/shelf/'.$shelf->id)->assertNoContent();
        $this->getJson('/authorization-test/floor/'.$otherFloor->id)->assertForbidden();
        $this->getJson('/authorization-test/shelf/'.$otherShelf->id.'?warehouse_id='.$assigned->id)->assertForbidden();
        $this->getJson('/authorization-test/floor/'.$foreignFloor->id)->assertNotFound();
        $this->getJson('/authorization-test/shelf/'.$foreignShelf->id)->assertNotFound();
        $this->getJson("/authorization-test/nested/{$assigned->id}/{$floor->id}/{$otherShelf->id}")->assertNotFound();
        $this->getJson("/authorization-test/nested/{$assigned->id}/{$otherFloor->id}/{$otherShelf->id}")->assertNotFound();
        $this->getJson("/authorization-test/scoped/{$assigned->id}/{$floor->id}/{$shelf->id}")->assertNoContent();
        $this->getJson("/authorization-test/scoped/{$assigned->id}/{$floor->id}/{$otherShelf->id}")->assertNotFound();

        $warehouses = app(WarehouseAccessService::class);
        $this->assertEqualsCanonicalizing([$assigned->id, $second->id], $warehouses->accessibleWarehousesQuery($employee)->pluck('id')->all());
        $this->assertCount(3, $warehouses->accessibleWarehousesQuery($admin)->pluck('id'));
        $this->assertTrue(Gate::forUser($admin)->allows('view', $unassigned));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $foreign));
        $this->assertFalse(Gate::forUser($employee)->allows('view', $unassigned));

        $floor->forceFill(['is_active' => false])->save();
        $this->getJson('/authorization-test/shelf/'.$shelf->id)->assertForbidden();
    }

    public function test_warehouse_assignment_is_required_for_both_transfer_endpoints(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $manager = User::factory()->forCompany($company, UserRole::WarehouseManager)->create();
        $purchaser = User::factory()->forCompany($company, UserRole::PurchasingOfficer)->create();
        $source = $this->warehouse($company);
        $destination = $this->warehouse($company);

        $this->assign($manager, $source, $admin);
        $this->actingAs($manager)->getJson("/authorization-test/transfer/{$source->id}/{$destination->id}")->assertForbidden();
        $this->getJson("/authorization-test/transfer/{$destination->id}/{$source->id}")->assertForbidden();
        $service = app(WarehouseAccessService::class);
        try {
            $service->authorizeTransfer($manager, $source, $destination);
            $this->fail('The transfer service accepted an unassigned destination.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assign($manager, $destination, $admin);
        $this->getJson("/authorization-test/transfer/{$source->id}/{$destination->id}")->assertNoContent();
        $service->authorizeTransfer($manager, $source, $destination);
        $this->actingAs($purchaser)->getJson('/authorization-test/warehouse/'.$source->id)->assertForbidden();
        $this->assign($purchaser, $source, $admin);
        $this->getJson('/authorization-test/warehouse/'.$source->id)->assertNoContent();
        $this->getJson("/authorization-test/transfer/{$source->id}/{$destination->id}")->assertForbidden();
    }

    public function test_entitlements_come_from_strict_plan_snapshot_flags(): void
    {
        $company = $this->company();
        $subscription = $this->subscribe($company);
        $administrator = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $manager = User::factory()->forCompany($company, UserRole::WarehouseManager)->create();
        app(PermissionService::class)->grant($administrator, $manager, 'company.ai.use');

        $subscription->plan->update(['has_ai_chatbot' => true, 'has_forecasting' => true]);
        $this->actingAs($manager)->getJson('/authorization-test/ai')->assertForbidden()->assertJsonPath('code', 'feature_unavailable');
        $this->assertFalse(Gate::forUser($manager)->allows('company.ai.use'));

        $subscription->forceFill(['plan_snapshot' => ['has_ai_chatbot' => 'true', 'has_forecasting' => true]])->save();
        $this->getJson('/authorization-test/ai')->assertForbidden();
        $this->assertTrue(Gate::forUser($administrator)->allows('company.forecasting.view'));

        $subscription->forceFill(['plan_snapshot' => ['has_ai_chatbot' => true]])->save();
        $this->getJson('/authorization-test/ai')->assertNoContent();
        $this->assertTrue(Gate::forUser($manager)->allows('company.ai.use'));
    }

    public function test_database_rejects_cross_company_warehouse_and_permission_links(): void
    {
        $company = $this->company();
        $otherCompany = $this->company();
        $otherAdmin = User::factory()->forCompany($otherCompany, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $warehouse = $this->warehouse($otherCompany);

        foreach ([
            'warehouse_users' => ['warehouse_id' => $warehouse->id],
            'user_permissions' => ['permission' => 'company.ai.use', 'effect' => 'grant'],
        ] as $table => $attributes) {
            try {
                DB::table($table)->insert($attributes + [
                    'company_id' => $otherCompany->id, 'user_id' => $employee->id, 'assigned_by' => $otherAdmin->id,
                ]);
                $this->fail("The {$table} foreign key accepted a mismatched tenant.");
            } catch (QueryException $e) {
                $this->assertSame('23000', (string) $e->getCode());
            }
        }
    }

    private function addShelf(Warehouse $warehouse): array
    {
        $floor = new WarehouseFloor(['floor_number' => 1, 'name' => 'Test floor']);
        $floor->forceFill(['company_id' => $warehouse->company_id, 'warehouse_id' => $warehouse->id])->save();
        $shelf = new Shelf(['code' => 'A']);
        $shelf->forceFill(['company_id' => $warehouse->company_id, 'warehouse_floor_id' => $floor->id])->save();

        return [$floor, $shelf];
    }
}
