<?php

namespace Tests\Feature\Company;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WarehouseUser;
use App\Services\Company\DashboardService;
use App\Services\PermissionService;
use App\Services\Platform\NotificationService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\AuthorizationTestCase;

class CompanyApiTest extends AuthorizationTestCase
{
    private const API = '/api/company';

    private const PASSWORD = 'Disposable test password';

    private ?string $cookie = null;

    public function test_payment_dates_are_historical_and_subscription_expiration_can_be_future(): void
    {
        $this->login($this->user($this->company(), UserRole::CompanyAdmin));
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $this->send('GET', '/payments?from='.$tomorrow)->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->send('GET', '/payments?to='.$tomorrow)->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->send('GET', '/payments?from='.$today.'&to='.$today)->assertOk();
        $this->send('GET', '/subscriptions?from='.$tomorrow)->assertOk();
    }

    public function test_workspace_access_is_personal_scoped_and_current_for_all_five_roles(): void
    {
        $company = $this->company();
        $subscription = $this->subscribe($company, ['plan_snapshot' => [
            'name' => 'Purchased', 'has_forecasting' => true, 'has_ai_chatbot' => 'true', 'employee_limit' => 10,
        ]]);
        $administrator = $this->user($company, UserRole::CompanyAdmin);
        $manager = $this->user($company, UserRole::WarehouseManager);
        $employee = $this->user($company, UserRole::WarehouseEmployee);
        $purchaser = $this->user($company, UserRole::PurchasingOfficer);
        $first = $this->warehouse($company);
        $second = $this->warehouse($company);
        $inactive = $this->warehouse($company, false);
        $foreign = $this->warehouse($this->company());
        $this->assign($manager, $first, $administrator);
        $this->assign($manager, $inactive, $administrator);
        $this->assign($purchaser, $second, $administrator);
        $this->assign($purchaser, $first, $administrator);
        $this->send('GET', '/workspace-access')->assertUnauthorized();
        $this->login(User::factory()->superAdmin()->create(['password' => self::PASSWORD]));
        $this->send('GET', '/workspace-access')->assertForbidden()->assertJsonPath('code', 'role_denied');

        foreach ([[$administrator, [$first, $second]], [$manager, [$first]], [$employee, []], [$purchaser, [$first, $second]]] as [$actor, $warehouses]) {
            $this->login($actor);
            $response = $this->send('GET', '/workspace-access')->assertOk()
                ->assertJsonPath('data.user_id', (string) $actor->id)
                ->assertJsonPath('data.company_id', (string) $company->id)
                ->assertJsonPath('data.role', $actor->role->value)
                ->assertJsonPath('data.operations_allowed', true)
                ->assertJsonPath('data.entitlements.has_forecasting', true)
                ->assertJsonPath('data.entitlements.has_ai_chatbot', false)
                ->assertJsonCount(count($warehouses), 'data.warehouses')
                ->assertJsonMissingPath('data.plan_snapshot')->assertJsonMissingPath('data.usage')
                ->assertJsonMissingPath('data.price');
            $data = $response->json('data');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertEqualsCanonicalizing(config('permissions.defaults.'.$actor->role->value), $data['permissions']);
            $this->assertSame(array_map(fn ($warehouse) => (string) $warehouse->id, $warehouses), array_column($data['warehouses'], 'id'));
            $this->assertNotContains((string) $foreign->id, array_column($data['warehouses'], 'id'));
            if ($actor->role !== UserRole::CompanyAdmin) {
                $response->assertJsonPath('data.subscription', null);
                foreach (['/dashboard', '/employees', '/settings', '/plan-usage', '/payments', '/subscription', '/profile'] as $path) {
                    $this->send('GET', $path)->assertForbidden();
                }
            }
        }

        $this->login($manager);
        $this->send('GET', '/warehouses/'.$second->id)->assertForbidden();
        $this->send('GET', '/warehouses/'.$foreign->id)->assertNotFound();
        $permissions = app(PermissionService::class);
        $permissions->grant($administrator, $manager, 'company.ai.use');
        $permissions->revoke($administrator, $manager, 'company.dashboard.view');
        $this->assign($manager, $second, $administrator);
        $subscription->forceFill(['plan_snapshot' => ['has_ai_chatbot' => true, 'has_forecasting' => false]])->save();
        $response = $this->send('GET', '/workspace-access')->assertOk()->assertJsonCount(2, 'data.warehouses')
            ->assertJsonPath('data.entitlements.has_ai_chatbot', true)->assertJsonPath('data.entitlements.has_forecasting', false);
        $this->assertContains('company.ai.use', $response->json('data.permissions'));
        $this->assertNotContains('company.dashboard.view', $response->json('data.permissions'));
        WarehouseUser::query()->where('user_id', $manager->id)->where('warehouse_id', $first->id)->delete();
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonCount(1, 'data.warehouses')
            ->assertJsonPath('data.warehouses.0.id', (string) $second->id);
        $permissions->revoke($administrator, $manager, 'company.warehouses.view');
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.warehouses', null);
        $this->send('GET', '/workspace-access?company_id='.$foreign->company_id)->assertUnprocessable();
        $managerSession = $this->cookie;
        $this->login($administrator);
        $this->send('PATCH', '/employees/'.$manager->id.'/role', ['role' => 'purchasing_officer'])->assertOk();
        $this->cookie = $managerSession;
        $response = $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.role', 'purchasing_officer')
            ->assertJsonPath('data.warehouses', null);
        $this->assertContains('company.suppliers.view', $response->json('data.permissions'));
        $this->assertNotContains('company.ai.use', $response->json('data.permissions'));
        $this->assertNotContains('company.dashboard.view', $response->json('data.permissions'));
    }

    public function test_workspace_access_restrictions_and_revoked_sessions(): void
    {
        $company = $this->company();
        $administrator = $this->user($company, UserRole::CompanyAdmin);
        $employee = $this->user($company);
        $this->assign($employee, $this->warehouse($company), $administrator);
        $subscription = $this->subscribe($company, ['plan_snapshot' => ['has_forecasting' => true]]);
        $employee->forceFill(['must_change_password' => true])->save();
        $this->login($employee);
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.reason_code', 'password_change_required')
            ->assertJsonPath('data.operations_allowed', false)->assertJsonPath('data.warehouses', null)
            ->assertJsonPath('data.entitlements.has_forecasting', false);
        $this->send('GET', '/notifications')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->send('PATCH', '/api/auth/password', $this->passwordChange())->assertNoContent();
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.operations_allowed', true)->assertJsonCount(1, 'data.warehouses');
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.reason_code', 'company_inactive')->assertJsonPath('data.warehouses', null);
        $this->send('GET', '/notifications')->assertForbidden()->assertJsonPath('code', 'company_inactive');
        $company->forceFill(['status' => CompanyStatus::Active])->save();
        $subscription->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.reason_code', 'subscription_inactive')->assertJsonPath('data.subscription_state', 'expired');
        $this->send('GET', '/notifications/unread-count')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $subscription->forceFill(['expires_at' => now()->addDay()])->save();
        $this->purchase($company, 10);
        $this->send('GET', '/workspace-access')->assertOk()->assertJsonPath('data.subscription_state', 'overlapping')->assertJsonPath('data.operations_allowed', false);
        $oldCookie = $this->cookie;
        $oldSession = DB::table('sessions')->where('id', session()->getId())->first();
        $this->login($administrator);
        $subscription->forceFill(['status' => 'cancelled'])->save();
        $this->send('PATCH', '/employees/'.$employee->id.'/deactivate')->assertOk();
        $this->send('PATCH', '/employees/'.$employee->id.'/activate')->assertOk();
        DB::table('sessions')->insert((array) $oldSession);
        $this->cookie = $oldCookie;
        $this->send('GET', '/workspace-access')->assertUnauthorized();
        $this->login($employee, 'A different permanent password');
        $employee->forceFill(['is_active' => false])->save();
        $this->send('GET', '/workspace-access')->assertForbidden();
    }

    public function test_employee_notifications_require_recipient_ownership_and_effective_permission(): void
    {
        $company = $this->company();
        $this->subscribe($company, ['plan_snapshot' => ['has_forecasting' => true]]);
        $administrator = $this->user($company, UserRole::CompanyAdmin);
        $employee = $this->user($company, UserRole::WarehouseManager);
        $other = $this->user($company);
        $foreign = $this->user($this->company());
        $notificationService = app(NotificationService::class);
        foreach ([$employee, $other, $foreign] as $recipient) {
            $notificationService->send($recipient, $recipient->company_id, 'test.notice', 'Personal notice', 'Personal message', 'notice', ['subscription_id' => 999]);
        }
        $notificationService->send($employee, $company->id, 'inventory_intelligence', 'Administrative alert', 'Administrative alert', 'alert', []);
        app(PermissionService::class)->grant($administrator, $employee, 'company.forecasting.view');
        $this->login($employee);
        $id = $this->send('GET', '/notifications')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.data', [])->json('data.0.id');
        $this->send('GET', '/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 1);
        foreach ([$other, $foreign] as $recipient) {
            $this->send('PATCH', '/notifications/'.$recipient->notifications()->firstOrFail()->id.'/read', (object) [])->assertNotFound();
        }
        $this->send('PATCH', '/notifications/'.$id.'/read', (object) [])->assertNoContent();
        $this->send('PATCH', '/notifications/'.$id.'/read', (object) [])->assertNoContent();
        $notificationService->send($employee, $company->id, 'test.notice', 'Second notice', 'Another message', 'notice-2', []);
        $this->send('PATCH', '/notifications/read-all', (object) [])->assertNoContent();
        $this->send('GET', '/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 0);
        $this->assertNull($other->notifications()->firstOrFail()->read_at);
        $this->assertNull($foreign->notifications()->firstOrFail()->read_at);
        $this->assertNull($employee->notifications()->where('type', 'inventory_intelligence')->firstOrFail()->read_at);
        app(PermissionService::class)->revoke($administrator, $employee, 'company.notifications.view');
        $this->send('GET', '/notifications')->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->send('PATCH', '/notifications/read-all', (object) [])->assertForbidden();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
    }

    public function test_operational_and_account_access_use_different_company_eligibility(): void
    {
        $company = $this->company(CompanyStatus::Suspended);
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $this->send('GET', '/dashboard')->assertUnauthorized();
        $this->login($admin);
        $this->send('GET', '/account-status')->assertOk()
            ->assertJsonPath('data.company_status', 'suspended')->assertJsonPath('data.reason_code', 'company_inactive');
        $this->send('GET', '/dashboard')->assertForbidden()->assertJsonPath('code', 'company_inactive');
        foreach (['/profile', '/notifications', '/payments', '/subscriptions', '/plan-usage'] as $path) {
            $this->send('GET', $path)->assertOk();
        }
        $this->send('GET', '/subscription')->assertOk()->assertExactJson(['data' => null]);
        $company->forceFill(['status' => CompanyStatus::Active])->save();
        $this->send('GET', '/dashboard')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $this->purchase($company);
        $this->purchase($company);
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'overlapping');
        $this->send('GET', '/dashboard')->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $admin->forceFill(['is_active' => false])->save();
        $this->send('GET', '/account-status')->assertForbidden();

        $this->login($this->user($company));
        $this->send('GET', '/dashboard')->assertForbidden()->assertJsonPath('code', 'role_denied');
        $this->login(User::factory()->superAdmin()->create(['password' => self::PASSWORD]));
        $this->send('GET', '/dashboard')->assertForbidden()->assertJsonPath('code', 'role_denied');
        $this->send('PATCH', '/api/auth/password', $this->passwordChange())->assertForbidden();
    }

    public function test_employee_lifecycle_capacity_and_scope(): void
    {
        $company = $this->company();
        $foreign = $this->user($this->company());
        $subscription = $this->purchase($company);
        $subscription->plan->forceFill(['employee_limit' => 40])->save();
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $inactive = $this->user($company, active: false);
        $malformedRole = $this->user($company);
        DB::table('users')->where('id', $malformedRole->id)->update(['role' => 'WAREHOUSE_EMPLOYEE']);
        $this->login($admin);
        $this->send('GET', '/roles')->assertOk()->assertJsonCount(3, 'data');
        $this->send('POST', '/employees', $this->employeeData(['role' => 'company_admin']))->assertUnprocessable();
        $this->send('POST', '/employees', $this->employeeData(['company_id' => $foreign->company_id]))
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->send('POST', '/employees', $this->employeeData(['email' => strtoupper($inactive->email)]))
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $created = $this->send('POST', '/employees', $this->employeeData())->assertCreated()
            ->assertJsonPath('data.must_change_password', true)->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')->json('data.id');
        $this->assertTrue(Hash::check(self::PASSWORD, User::findOrFail($created)->password));
        $this->send('GET', '/employees?role=warehouse_employee&is_active=1&search=employee&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->send('GET', '/employees?sort=password&per_page=101')->assertUnprocessable();
        $this->send('GET', "/employees/$created")->assertOk();
        $this->send('PATCH', "/employees/$created", ['name' => 'Updated'])->assertOk()->assertJsonPath('data.name', 'Updated');
        $this->send('PATCH', "/employees/$created", ['email' => $foreign->email])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->send('PATCH', "/employees/$created", ['role' => 'super_admin'])->assertUnprocessable();
        $this->send('PATCH', "/employees/$created/role", ['role' => 'purchasing_officer'])
            ->assertOk()->assertJsonPath('data.role', 'purchasing_officer');
        $missing = $this->send('GET', '/employees/999999')->assertNotFound()->json();
        $this->send('GET', "/employees/{$foreign->id}")->assertNotFound()->assertExactJson($missing);
        $this->send('PATCH', "/employees/{$foreign->id}", ['name' => 'Rejected'])->assertNotFound()->assertExactJson($missing);
        $this->send('GET', "/employees/{$admin->id}")->assertNotFound()->assertExactJson($missing);
        $this->send('GET', "/employees/{$malformedRole->id}")->assertNotFound()->assertExactJson($missing);

        $this->send('POST', '/employees', $this->employeeData(['email' => 'another@example.test']))
            ->assertConflict()->assertJsonPath('code', 'employee_limit_reached');
        $this->send('PATCH', "/employees/{$inactive->id}/activate", (object) [])
            ->assertConflict()->assertJsonPath('code', 'employee_limit_reached');
        $this->send('PATCH', "/employees/$created/activate", (object) [])->assertOk();
        $this->send('PATCH', "/employees/$created/deactivate", (object) [])->assertOk()->assertJsonPath('data.is_active', false);
        $this->send('PATCH', "/employees/{$inactive->id}/activate", (object) [])->assertOk()->assertJsonPath('data.is_active', true);
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.employees.used', 1)->assertJsonPath('data.employees.available', 0);
    }

    public function test_shared_capacity_rejects_unknown_limits_and_preserves_platform_admin_behavior(): void
    {
        $company = $this->company();
        $subscription = $this->purchase($company);
        $active = $this->user($company);
        $inactive = $this->user($company, active: false);
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $disabledAdmin = $this->user($company, UserRole::CompanyAdmin, active: false);
        $platform = User::factory()->superAdmin()->create(['password' => self::PASSWORD]);

        $this->login($platform);
        $activate = "/api/platform/users/{$inactive->id}/activate";
        $this->send('PATCH', $activate, (object) [])->assertConflict()->assertJsonPath('code', 'employee_limit_reached');
        $this->send('PATCH', "/api/platform/users/{$active->id}/activate", (object) [])->assertOk();
        $this->send('PATCH', "/api/platform/users/{$disabledAdmin->id}/activate", (object) [])->assertOk();
        foreach ([['name' => 'Missing'], ['employee_limit' => 'unverified'], ['employee_limit' => -1]] as $snapshot) {
            $subscription->forceFill(['plan_snapshot' => $snapshot])->save();
            $this->send('PATCH', $activate, (object) [])->assertConflict()->assertJsonPath('code', 'employee_limit_unavailable');
        }
        $subscription->forceFill(['plan_snapshot' => ['employee_limit' => null]])->save();
        $this->send('PATCH', $activate, (object) [])->assertOk();
        $subscription->forceFill(['plan_snapshot' => ['employee_limit' => 1]])->save();
        $this->login($admin);
        $this->send('GET', '/plan-usage')->assertOk()->assertJsonPath('data.employees.over_limit', true)
            ->assertJsonPath('data.employees.used', 2);
        $this->send('POST', '/employees', $this->employeeData())->assertConflict()->assertJsonPath('code', 'employee_limit_reached');
        $this->assertTrue($active->fresh()->is_active && $inactive->fresh()->is_active);
        $subscription->forceFill(['plan_snapshot' => ['name' => 'Legacy']])->save();
        $this->send('POST', '/employees', $this->employeeData())->assertConflict()->assertJsonPath('code', 'employee_limit_unavailable');
        $subscription->forceFill(['plan_snapshot' => ['employee_limit' => null]])->save();
        $this->send('POST', '/employees', $this->employeeData())->assertCreated();
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->login($platform);
        $this->send('PATCH', "/api/platform/users/{$inactive->id}/deactivate", (object) [])->assertOk();
        $this->send('PATCH', $activate, (object) [])->assertConflict()->assertJsonPath('code', 'company_inactive');
        $company->forceFill(['status' => CompanyStatus::Active])->save();
        $subscription->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
        $this->send('PATCH', $activate, (object) [])->assertConflict()->assertJsonPath('code', 'subscription_inactive');
        $this->send('PATCH', "/api/platform/users/{$disabledAdmin->id}/deactivate", (object) [])->assertOk();
        $this->send('PATCH', "/api/platform/users/{$disabledAdmin->id}/activate", (object) [])->assertOk();
    }

    public function test_overrides_are_atomic_and_role_changes_preserve_only_compatible_effects(): void
    {
        $company = $this->company();
        $this->purchase($company);
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $employee = $this->user($company, UserRole::WarehouseManager);
        $foreign = $this->user($this->company());
        $this->login($admin);
        $path = "/employees/{$employee->id}";
        $this->send('GET', '/permissions')->assertOk()->assertJsonCount(31, 'data');
        $this->send('PUT', "/employees/{$foreign->id}/permissions", ['overrides' => [
            $this->override('company.reports.view', 'grant'),
        ]])->assertNotFound();
        $this->send('PUT', "$path/permissions", ['overrides' => [
            $this->override('company.inventory.issue', 'revoke'),
            $this->override('company.employees.manage', 'grant'),
        ]])->assertForbidden();
        $this->assertDatabaseCount('user_permissions', 0);
        $this->send('PUT', "$path/permissions", ['overrides' => [
            $this->override('company.inventory.issue', 'revoke'),
            $this->override('company.ai.use', 'grant'),
        ]])->assertOk()->assertJsonCount(2, 'data.overrides');
        $this->send('GET', "$path/permissions")->assertOk()->assertJsonPath('data.role', 'warehouse_manager');
        $this->send('PATCH', "$path/role", ['role' => 'warehouse_employee'])->assertOk();
        $this->send('PUT', "$path/permissions", ['overrides' => [$this->override('company.ai.use', 'grant')]])->assertForbidden();
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $employee->id, 'permission' => 'company.ai.use']);
        $this->assertDatabaseHas('user_permissions', ['user_id' => $employee->id, 'permission' => 'company.inventory.issue']);
        $this->send('DELETE', "$path/permissions/company.inventory.issue")->assertNoContent();
        $this->send('DELETE', "$path/permissions/company.inventory.issue")->assertNoContent();
        $this->assertDatabaseCount('user_permissions', 0);
        $this->send('PATCH', "$path/deactivate", (object) [])->assertOk();
        $this->send('GET', "$path/permissions")->assertOk()->assertJsonPath('data.effective_permissions', []);
        $this->send('PUT', "$path/permissions", ['overrides' => [$this->override('company.reports.view', 'grant')]])
            ->assertConflict()->assertJsonPath('code', 'employee_inactive');
        $this->send('PATCH', "$path/password", $this->temporaryPassword())->assertConflict()->assertJsonPath('code', 'employee_inactive');
    }

    public function test_warehouse_replacement_checks_tenant_and_activity_before_writing(): void
    {
        $company = $this->company();
        $this->purchase($company);
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $employee = $this->user($company);
        $one = $this->warehouse($company);
        $two = $this->warehouse($company);
        $inactive = $this->warehouse($company, false);
        $foreign = $this->warehouse($this->company());
        $this->login($admin);
        $path = "/employees/{$employee->id}/warehouses";
        $this->send('GET', '/warehouses/options')->assertOk()->assertJsonPath('meta.total', 2);
        $this->send('PUT', $path, ['warehouse_ids' => [$one->id, $one->id]])->assertUnprocessable();
        $this->send('PUT', $path, ['warehouse_ids' => [$one->id, $two->id]])->assertOk()->assertJsonCount(2, 'data.warehouses');
        $this->send('PUT', $path, ['warehouse_ids' => [$one->id, $foreign->id]])->assertNotFound();
        $this->send('PUT', $path, ['warehouse_ids' => [$inactive->id]])->assertConflict()->assertJsonPath('code', 'warehouse_inactive');
        $this->assertDatabaseCount('warehouse_users', 2);
        $two->forceFill(['is_active' => false])->save();
        $this->send('PUT', $path, ['warehouse_ids' => [$two->id]])->assertOk()->assertJsonPath('data.warehouses.0.is_active', false);
        $this->send('PATCH', "/employees/{$employee->id}/role", ['role' => 'warehouse_manager'])->assertOk();
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.warehouses.0.id', $two->id);
        $this->send('PUT', $path, ['warehouse_ids' => []])->assertOk()->assertJsonPath('data.warehouses', []);
        $this->assertDatabaseCount('warehouse_users', 0);
    }

    public function test_read_models_profile_settings_and_recipient_isolation(): void
    {
        $company = $this->company();
        $foreign = $this->company();
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $other = $this->user($company, UserRole::CompanyAdmin);
        $own = $this->purchase($company);
        $outside = $this->purchase($foreign);
        $this->user($company);
        $this->user($foreign);
        $this->warehouse($company, false);
        $payment = $this->payment($own);
        $foreignPayment = $this->payment($outside);
        $notifier = app(NotificationService::class);
        $notifier->send($admin, $company->id, 'company.approved', 'Approved', 'Welcome', 'own', ['private' => 'hidden']);
        $notifier->send($other, $company->id, 'company.approved', 'Approved', 'Welcome', 'other', []);
        $otherNotification = $other->notifications()->firstOrFail();
        $this->login($admin);
        $this->send('GET', '/dashboard')->assertOk()->assertJsonPath('data.employees.active', 1)
            ->assertJsonPath('data.warehouse_count', 0)->assertJsonPath('data.part_count', 0)
            ->assertJsonCount(1, 'data.recent_notifications')->assertJsonMissingPath('data.recent_notifications.0.data.private');
        $this->send('GET', '/settings')->assertOk();
        $this->send('PATCH', '/settings', ['currency' => 'USD'])->assertUnprocessable();
        $this->send('PATCH', '/settings', ['name' => 'Tenant Settings', 'address' => null])->assertOk();
        $this->send('PATCH', '/profile', ['phone' => '555'])->assertOk();
        $this->send('GET', '/profile')->assertOk()->assertJsonPath('data.phone', '555')->assertJsonMissingPath('data.password');
        $this->send('GET', '/subscription')->assertOk()->assertJsonPath('data.effective_status', 'active');
        $this->send('GET', '/subscriptions')->assertOk()->assertJsonPath('meta.total', 1);
        $this->send('GET', "/subscriptions/{$own->id}")->assertOk();
        $this->send('GET', "/subscriptions/{$outside->id}")->assertNotFound();
        $this->send('GET', "/payments?subscription_id={$outside->id}")->assertNotFound();
        $this->send('GET', "/payments/{$foreignPayment->id}")->assertNotFound();
        $this->send('GET', "/payments/{$payment->id}")->assertOk()->assertJsonPath('data.amount', '29.15')
            ->assertJsonMissingPath('data.recorded_by')->assertJsonMissingPath('data.failure_reason');
        $this->send('GET', '/payments')->assertOk()->assertJsonPath('meta.total', 1);
        $id = $this->send('GET', '/notifications?read=0')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0.id');
        $this->send('PATCH', "/notifications/{$otherNotification->id}/read", (object) [])->assertNotFound();
        $this->send('PATCH', "/notifications/$id/read", (object) [])->assertNoContent();
        $this->send('PATCH', "/notifications/$id/read", (object) [])->assertNoContent();
        $this->send('PATCH', '/notifications/read-all', (object) [])->assertNoContent();
        $this->send('GET', '/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 0);
        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_temporary_password_rotation_and_revoked_session_replay(): void
    {
        $company = $this->company();
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $employee = $this->user($company);
        $this->purchase($company, 3);
        $this->login($employee);
        $oldCookie = $this->cookie;
        $oldSession = session()->getId();
        $stale = DB::table('sessions')->where('id', $oldSession)->first();

        $this->login($admin);
        $this->send('PATCH', "/employees/{$employee->id}/password", $this->temporaryPassword())->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => $oldSession]);
        DB::table('sessions')->insert((array) $stale);
        $this->cookie = $oldCookie;
        $this->send('GET', '/api/auth/me')->assertUnauthorized();

        $this->login($employee, 'Replacement temporary password');
        $this->send('GET', '/api/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $oldCookie = $this->cookie;
        $oldSession = session()->getId();
        $oldToken = session()->token();
        $this->send('PATCH', '/api/auth/password', $this->passwordChange('wrong'))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->send('PATCH', '/api/auth/password', $this->passwordChange('Replacement temporary password'))->assertNoContent();
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
        $this->assertFalse($employee->fresh()->must_change_password);
        $this->send('GET', '/api/auth/me')->assertOk();
        $this->cookie = $oldCookie;
        $this->send('GET', '/api/auth/me')->assertUnauthorized();

        $this->login($employee, 'A different permanent password');
        $staleCookie = $this->cookie;
        $stale = DB::table('sessions')->where('id', session()->getId())->first();
        $this->login($admin);
        $this->assertDatabaseHas('sessions', ['id' => session()->getId(), 'user_id' => $admin->id]);
        $this->send('PATCH', "/employees/{$employee->id}/deactivate", (object) [])->assertOk();
        $this->send('PATCH', "/employees/{$employee->id}/activate", (object) [])->assertOk();
        DB::table('sessions')->insert((array) $stale);
        $this->cookie = $staleCookie;
        $this->send('GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_forced_change_and_csrf_are_enforced_by_the_api(): void
    {
        $company = $this->company();
        $this->purchase($company);
        $admin = $this->user($company, UserRole::CompanyAdmin);
        $admin->forceFill(['must_change_password' => true])->save();
        $this->login($admin);
        $this->send('GET', '/account-status')->assertOk()
            ->assertJsonPath('data.reason_code', 'password_change_required');
        foreach (['/employees', '/profile', '/notifications', '/subscription'] as $path) {
            $this->send('GET', $path)->assertForbidden()->assertJsonPath('code', 'password_change_required');
        }
        config(['sanctum.middleware.validate_csrf_token' => RequireCsrfDuringTest::class]);
        $this->send('PATCH', '/api/auth/password', $this->passwordChange())->assertStatus(419);
        $this->send('PATCH', '/api/auth/password', $this->passwordChange(), session()->token())->assertNoContent();
        $this->send('GET', '/dashboard')->assertOk();
    }

    public function test_status_distinguishes_subscription_states_and_history_remains_available(): void
    {
        $this->travelTo(now()->startOfSecond());
        $company = $this->company();
        $this->login($this->user($company, UserRole::CompanyAdmin));
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'none');
        $row = $this->purchase($company);
        $row->forceFill(['status' => 'pending'])->save();
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'pending');
        $row->forceFill(['status' => 'active', 'starts_at' => now()->addHour()])->save();
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'scheduled');
        $row->forceFill(['starts_at' => null])->save();
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'invalid');
        $row->forceFill(['starts_at' => now()->subHour(), 'expires_at' => now()])->save();
        $this->send('GET', "/subscriptions/{$row->id}")->assertOk()->assertJsonPath('data.effective_status', 'expired');
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'expired');
        $row->forceFill(['cancelled_at' => now()])->save();
        $this->send('GET', '/account-status')->assertOk()->assertJsonPath('data.subscription_state', 'cancelled');
        $this->send('GET', '/account-status', (object) [])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_tenant_password_change_is_rate_limited_per_account(): void
    {
        $this->login($this->user($this->company()));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->send('PATCH', '/api/auth/password', $this->passwordChange('wrong'))->assertUnprocessable();
        }
        $this->send('PATCH', '/api/auth/password', $this->passwordChange())->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_unexpected_company_errors_have_no_debug_details(): void
    {
        $company = $this->company();
        $this->purchase($company);
        $this->login($this->user($company, UserRole::CompanyAdmin));
        config(['app.debug' => true]);
        $this->mock(DashboardService::class)->shouldReceive('data')->once()->andThrow(new \RuntimeException('Private implementation details'));

        $this->send('GET', '/dashboard')->assertInternalServerError()->assertExactJson(['message' => 'Server error.']);
    }

    private function user(Company $company, UserRole $role = UserRole::WarehouseEmployee, bool $active = true): User
    {
        return User::factory()->forCompany($company, $role)->create(['password' => self::PASSWORD, 'is_active' => $active]);
    }

    private function purchase(Company $company, ?int $limit = 1): Subscription
    {
        return $this->subscribe($company, ['plan_snapshot' => ['name' => 'Purchased', 'employee_limit' => $limit]]);
    }

    private function payment(Subscription $subscription): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'company_id' => $subscription->company_id, 'subscription_id' => $subscription->id, 'amount' => '29.15',
            'currency' => 'USD', 'provider' => 'manual', 'status' => 'paid', 'failure_reason' => 'not for tenants',
        ])->save();

        return $payment;
    }

    private function employeeData(array $changes = []): array
    {
        return array_replace([
            'name' => 'Disposable Employee', 'email' => 'employee@example.test', 'role' => 'warehouse_employee',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $changes);
    }

    private function override(string $permission, string $effect): array
    {
        return compact('permission', 'effect');
    }

    private function temporaryPassword(): array
    {
        return ['password' => 'Replacement temporary password', 'password_confirmation' => 'Replacement temporary password'];
    }

    private function passwordChange(string $current = self::PASSWORD): array
    {
        return ['current_password' => $current, 'password' => 'A different permanent password', 'password_confirmation' => 'A different permanent password'];
    }

    private function login(User $user, string $password = self::PASSWORD): void
    {
        $this->cookie = null;
        $this->send('POST', '/login', ['email' => $user->email, 'password' => $password])->assertOk();
        $this->assertNotNull($this->cookie);
    }

    private function send(string $method, string $path, array|object|null $body = null, ?string $token = null): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $name = config('session.cookie');
        $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:5173', 'CONTENT_TYPE' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_X_CSRF_TOKEN'] = $token;
        }
        $url = str_starts_with($path, '/api/') || $path === '/login' ? $path : self::API.$path;
        $response = $this->call($method, $url, [], $this->cookie === null ? [] : [$name => $this->cookie], [], $server,
            $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $this->cookie = $response->getCookie($name, false)?->getValue() ?? $this->cookie;

        return $response;
    }
}

class RequireCsrfDuringTest extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}
