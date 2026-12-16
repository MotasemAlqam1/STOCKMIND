<?php

namespace Tests\Feature\Company;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, Payment, Subscription, User};
use App\Services\Platform\NotificationService;
use App\Services\Company\DashboardService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\{Auth, DB, Hash};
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
