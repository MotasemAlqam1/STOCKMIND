<?php

namespace Tests\Feature\Platform;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\PaymentEvent;
use App\Models\{AppNotification, Company, Payment, Plan, Subscription, User};
use App\Services\CompanyAccess;
use Carbon\CarbonImmutable;
use Database\Seeders\{PlanSeeder, StockmindDemoSeeder};
use Illuminate\Support\Facades\{Auth, DB, Hash};
use Illuminate\Support\Str;
use Tests\AuthorizationTestCase;

class PlatformApiTest extends AuthorizationTestCase
{
    private const API = '/api/platform';

    public function test_historical_date_queries_use_utc_and_preserve_expiration_filters(): void
    {
        $platform = User::factory()->superAdmin()->create();
        $this->travelTo(CarbonImmutable::parse('2026-09-01T02:59:59+03:00'));

        try {
            $this->actingAs($platform, 'web');
            $dashboard = self::API.'/dashboard';
            $this->getJson($dashboard)->assertOk()->assertJsonPath('data.range.to', '2026-08-31');
            $this->getJson($dashboard.'?to=2026-08-30')->assertOk()->assertJsonPath('data.range.to', '2026-08-30');
            $this->getJson($dashboard.'?from=2026-08-30')->assertOk()->assertJsonPath('data.range.from', '2026-08-30');
            $this->getJson($dashboard.'?from=2026-08-31&to=2026-08-31')->assertOk()
                ->assertJsonPath('data.range.from', '2026-08-31')->assertJsonPath('data.range.to', '2026-08-31');

            foreach (['/dashboard', '/companies', '/payments'] as $route) {
                $this->getJson(self::API.$route.'?from=2026-09-01')->assertUnprocessable()->assertJsonValidationErrors('from');
                $this->getJson(self::API.$route.'?to=2026-09-01')->assertUnprocessable()->assertJsonValidationErrors('to');
                $this->getJson(self::API.$route.'?from=2026-08-31&to=2026-08-30')->assertUnprocessable()->assertJsonValidationErrors('to');
                $this->getJson(self::API.$route.'?from=2026-02-30')->assertUnprocessable()->assertJsonValidationErrors('from');
            }
            $this->getJson($dashboard.'?from=2024-08-01&to=2026-08-31')->assertUnprocessable()->assertJsonValidationErrors('to');
            $this->getJson(self::API.'/subscriptions?from=2026-09-01&to=2026-10-01')->assertOk();

            $this->travelTo(CarbonImmutable::parse('2026-09-01T03:00:00+03:00'));
            $this->actingAs($platform, 'web')->getJson($dashboard.'?from=2026-09-01&to=2026-09-01')
                ->assertOk()->assertJsonPath('data.range.to', '2026-09-01');
        } finally {
            $this->travelBack();
        }
    }

    public function test_platform_authorization_fails_closed_before_mutations(): void
    {
        $company = $this->company(CompanyStatus::Pending);
        $this->patchJson(self::API."/companies/{$company->id}/approve")->assertUnauthorized();
        foreach (UserRole::cases() as $role) {
            if ($role !== UserRole::SuperAdmin) {
                $this->actingAs(User::factory()->forCompany($company, $role)->create(), 'web')
                    ->patchJson(self::API."/companies/{$company->id}/approve")->assertForbidden();
            }
        }
        foreach ([['is_active' => false], ['company_id' => $company->id]] as $attributes) {
            $this->actingAs(User::factory()->superAdmin()->create($attributes), 'web')
                ->getJson(self::API.'/dashboard')->assertForbidden();
        }
        $this->assertSame(CompanyStatus::Pending, $company->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_company_transitions_and_registration_notifications(): void
    {
        $platform = User::factory()->superAdmin()->create();
        $password = Str::random(20);
        $response = $this->postJson('/api/auth/register-company', [
            'company' => ['name' => 'Registration Fixture', 'email' => 'company@example.test', 'phone' => '000'],
            'admin' => ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => $password, 'password_confirmation' => $password],
        ])->assertCreated();
        $id = $response->json('data.company_id');
        $this->assertDatabaseHas('notifications', ['user_id' => $platform->id, 'company_id' => null, 'type' => 'company.registered']);
        $this->actingAs($platform, 'web');
        $this->getJson(self::API.'/companies?search=Registration&status=pending&per_page=1&sort=name&direction=asc')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson(self::API.'/companies?sort=password&per_page=101')->assertUnprocessable()->assertJsonValidationErrors(['sort', 'per_page']);
        $this->getJson(self::API."/companies/{$id}")->assertOk()->assertJsonPath('details.administrators.0.role', 'company_admin')
            ->assertJsonMissingPath('details.administrators.0.password')->assertJsonPath('details.current_subscription', null);
        $this->patchJson(self::API."/companies/{$id}/approve", ['approved_by' => 1])->assertUnprocessable()->assertJsonValidationErrors('approved_by');
        $this->patchJson(self::API."/companies/{$id}/approve")->assertOk()->assertJsonPath('data.approved_by.id', $platform->id);
        $this->patchJson(self::API."/companies/{$id}/approve")->assertConflict()->assertJsonPath('code', 'company_transition_invalid');
        $subscription = $this->subscribe(Company::query()->findOrFail($id));
        $this->patchJson(self::API."/companies/{$id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertFalse(app(CompanyAccess::class)->allowsOperations($id));
        $this->patchJson(self::API."/companies/{$id}/reactivate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertTrue($subscription->fresh()->expires_at->eq($subscription->expires_at));
        $this->assertTrue(app(CompanyAccess::class)->allowsOperations($id));

        $pending = $this->company(CompanyStatus::Pending);
        User::factory()->forCompany($pending, UserRole::CompanyAdmin)->create();
        $this->patchJson(self::API."/companies/{$pending->id}/reject")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson(self::API."/companies/{$pending->id}/reject", ['reason' => 'Test documentation incomplete'])
            ->assertOk()->assertJsonPath('data.rejection_reason', 'Test documentation incomplete');
        $this->assertSame(1, AppNotification::query()->where('company_id', $id)->where('type', 'company.approved')->count());
    }

    public function test_company_account_management_revokes_only_target_sessions(): void
    {
        $platform = User::factory()->superAdmin()->create();
        $other = User::factory()->superAdmin()->create();
        $company = $this->company();
        $target = User::factory()->forCompany($company)->create();
        $this->subscribe($company, ['plan_snapshot' => ['name' => 'Purchased', 'employee_limit' => 1]]);
        $this->actingAs($platform, 'web');
        $this->seedSessions([$target, $other]);
        $this->getJson(self::API."/users?company_id={$company->id}&role=warehouse_employee&is_active=1")
            ->assertOk()->assertJsonPath('data.0.id', $target->id);
        $this->getJson(self::API."/users/{$target->id}")->assertOk()->assertJsonPath('data.company.id', $company->id)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.remember_token');
        $this->patchJson(self::API."/users/{$target->id}/deactivate", ['role' => 'super_admin', 'company_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'company_id']);
        foreach ([$platform, $other] as $protected) {
            $this->patchJson(self::API."/users/{$protected->id}/deactivate")->assertForbidden();
        }
        $this->patchJson(self::API."/users/{$target->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        Auth::forgetGuards();
        $this->actingAs($target, 'web')->getJson('/api/auth/me')->assertForbidden();
        Auth::forgetGuards();
        $this->actingAs($platform, 'web')->patchJson(self::API."/users/{$target->id}/activate")->assertOk()
            ->assertJsonPath('data.is_active', true)->assertJsonPath('data.role', 'warehouse_employee');
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    }

    public function test_plan_and_subscription_lifecycle_preserves_pricing_and_prevents_duplicate_payments(): void
    {
        $this->travelTo(CarbonImmutable::parse('2024-01-31 10:15:00'));
        $admin = User::factory()->superAdmin()->create();
        $company = $this->company();
        $this->actingAs($admin, 'web');
        $payload = $this->planPayload();
        $plan = $this->postJson(self::API.'/plans', $payload)->assertCreated()
            ->assertJsonPath('data.monthly_price', '29.15')->assertJsonPath('data.part_limit', null)->json('data.id');
        $this->postJson(self::API.'/plans', $payload)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(self::API.'/plans', ['name' => 'Invalid', 'monthly_price' => '-1.00', 'currency' => 'xxx', 'part_limit' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['monthly_price', 'currency', 'part_limit']);
        $this->getJson(self::API.'/plans?currency=USD')->assertOk()->assertJsonPath('data.0.id', $plan);
        $input = ['company_id' => $company->id, 'plan_id' => $plan, 'billing_cycle' => 'monthly'];
        $this->postJson(self::API.'/subscriptions', array_replace($input, ['billing_cycle' => 'annual']))
            ->assertUnprocessable()->assertJsonValidationErrors('billing_cycle');
        $this->postJson(self::API.'/subscriptions', $input + ['price' => '0.00', 'status' => 'active'])
            ->assertUnprocessable()->assertJsonValidationErrors(['price', 'status']);
        $id = $this->postJson(self::API.'/subscriptions', $input)->assertCreated()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.plan_snapshot.monthly_price', '29.15')->json('data.id');
        $this->postJson(self::API.'/subscriptions', $input)->assertConflict()->assertJsonPath('code', 'subscription_pending_exists');
        $this->assertFalse(app(CompanyAccess::class)->allowsOperations($company->id));
        $this->postJson(self::API."/subscriptions/{$id}/activate", ['payment_confirmed' => false])->assertUnprocessable()
            ->assertJsonValidationErrors('payment_confirmed');
        $this->assertDatabaseCount('payments', 0);
        $this->postJson(self::API."/subscriptions/{$id}/activate", ['payment_confirmed' => true])->assertOk()
            ->assertJsonPath('data.effective_status', 'active')->assertJsonPath('data.expires_at', '2024-02-29T10:15:00.000000Z');
        $this->postJson(self::API."/subscriptions/{$id}/activate", ['payment_confirmed' => true])->assertConflict();
        $this->assertDatabaseCount('payments', 1);
        $this->assertTrue(app(CompanyAccess::class)->hasEntitlement($company->id, 'has_forecasting'));

        $this->putJson(self::API."/plans/{$plan}", array_replace($payload, ['monthly_price' => '45.25', 'has_forecasting' => false]))
            ->assertOk()->assertJsonPath('data.monthly_price', '45.25');
        $this->patchJson(self::API."/plans/{$plan}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertTrue(app(CompanyAccess::class)->hasEntitlement($company->id, 'has_forecasting'));
        $this->getJson(self::API."/subscriptions/{$id}")->assertOk()->assertJsonPath('data.price', '29.15')->assertJsonPath('payments_by_currency.0.net', '29.15');
        $this->deleteJson(self::API."/plans/{$plan}")->assertMethodNotAllowed();
        $this->postJson(self::API.'/subscriptions', array_replace($input, ['company_id' => $this->company()->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->patchJson(self::API."/plans/{$plan}/activate")->assertOk();
        $this->getJson(self::API."/plans/{$plan}")->assertOk();
        $overlap = $this->postJson(self::API.'/subscriptions', $input)->assertCreated()->json('data.id');
        $this->postJson(self::API."/subscriptions/{$overlap}/activate", ['payment_confirmed' => true])
            ->assertConflict()->assertJsonPath('code', 'subscription_overlap');
        $this->postJson(self::API."/subscriptions/{$overlap}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson(self::API."/subscriptions/{$overlap}/activate", ['payment_confirmed' => true])->assertConflict();

        $renew = ['plan_id' => $plan, 'billing_cycle' => 'monthly'];
        $this->postJson(self::API."/subscriptions/{$id}/renew", $renew)->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2024-02-29 10:15:00'));
        $this->assertFalse(app(CompanyAccess::class)->allowsOperations($company->id));
        $this->getJson(self::API."/subscriptions?company_id={$company->id}&activation_method=manual&billing_cycle=monthly")
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->postJson(self::API."/subscriptions/{$id}/renew", $renew)->assertCreated()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.plan_snapshot.monthly_price', '45.25');
        $this->assertSame('29.15', Subscription::query()->findOrFail($id)->plan_snapshot['monthly_price']);
        $this->assertSame('29.15', Payment::query()->firstOrFail()->amount);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_stripe_managed_and_ineligible_subscriptions_cannot_be_manually_activated(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create(), 'web');
        $company = $this->company();
        $subscription = $this->subscribe($company, ['status' => 'pending', 'activation_method' => 'stripe', 'starts_at' => null, 'expires_at' => null]);
        $this->postJson(self::API."/subscriptions/{$subscription->id}/activate", ['payment_confirmed' => true])->assertConflict();
        $pending = $this->company(CompanyStatus::Pending);
        $this->postJson(self::API.'/subscriptions', ['company_id' => $pending->id, 'plan_id' => $subscription->plan_id, 'billing_cycle' => 'monthly'])
            ->assertConflict()->assertJsonPath('code', 'company_inactive');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_new_demo_pending_subscription_is_manual_and_waits_for_approval_and_confirmation(): void
    {
        $platform = User::factory()->superAdmin()->create();
        config(['stockmind_seed.admin_email' => $platform->email, 'stockmind_seed.demo_password' => Str::random(24)]);
        $this->seed([PlanSeeder::class, StockmindDemoSeeder::class]);
        $this->actingAs($platform, 'web');
        $company = Company::query()->where('email', 'orbit@stockmind-demo.test')->firstOrFail();
        $subscription = $company->subscriptions()->sole();
        $payment = $subscription->payments()->sole();
        $activation = self::API."/subscriptions/{$subscription->id}/activate";

        $this->assertSame('manual', $subscription->activation_method->value);
        $this->assertNull($subscription->starts_at);
        $this->assertNull($payment->paid_at);
        $this->postJson($activation, ['payment_confirmed' => true])->assertConflict()->assertJsonPath('code', 'company_inactive');
        $this->patchJson(self::API."/companies/{$company->id}/approve")->assertOk();
        $this->postJson($activation, ['payment_confirmed' => false])->assertUnprocessable();
        $this->postJson($activation, ['payment_confirmed' => true])->assertOk()->assertJsonPath('data.status', 'active');

        $updated = $subscription->payments()->sole();
        $this->assertSame($payment->id, $updated->id);
        $this->assertSame($payment->amount, $updated->amount);
        $this->assertSame('paid', $updated->status->value);
        $this->assertSame($subscription->plan_snapshot, $subscription->fresh()->plan_snapshot);
    }

    public function test_legacy_activation_method_and_gateway_event_require_review(): void
    {
        $platform = User::factory()->superAdmin()->create();
        $this->actingAs($platform, 'web');
        $subscription = $this->subscribe($this->company(), ['status' => 'pending', 'starts_at' => null, 'expires_at' => null]);
        $subscription->forceFill(['plan_snapshot' => $subscription->plan->only(['monthly_price', 'currency'])])->save();
        $payment = $this->payment($subscription, 'USD', 'pending', '10.00', '0.00', $platform);
        $url = self::API."/subscriptions/{$subscription->id}/activate";

        $this->postJson($url, ['payment_confirmed' => true])->assertConflict()->assertJsonPath('code', 'subscription_activation_invalid');
        $this->assertNull($subscription->fresh()->activation_method);
        $subscription->forceFill(['activation_method' => 'manual'])->save();
        (new PaymentEvent)->forceFill([
            'payment_id' => $payment->id,
            'event_id' => 'phase07-test-event',
            'event_type' => 'checkout.session.completed',
        ])->save();

        $this->postJson($url, ['payment_confirmed' => true])->assertConflict()->assertJsonPath('code', 'subscription_payment_conflict');
        $this->assertSame('pending', $subscription->fresh()->status->value);
        $this->assertSame('pending', $subscription->payments()->sole()->status->value);
        $this->assertNull($payment->fresh()->paid_at);
    }

    public function test_dashboard_and_payment_reads_separate_currency_and_exclude_uncollected_money(): void
    {
        $this->travelTo(CarbonImmutable::parse('2025-04-15 13:00:00'));
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin, 'web');
        $company = $this->company();
        $subscription = $this->subscribe($company);
        $this->subscribe($company);
        $healthy = $this->company();
        $this->subscribe($healthy);
        $expired = $this->company();
        $this->subscribe($expired, ['expires_at' => now()]);
        $usd = $this->payment($subscription, 'USD', 'partially_refunded', '10.21', '0.02', $admin);
        $this->payment($subscription, 'USD', 'paid', '0.10', '0.00', $admin);
        $this->payment($subscription, 'USD', 'failed', '999.99', '0.00', $admin);
        $this->payment($subscription, 'USD', 'pending', '100.00', '0.00', $admin);
        $this->payment($subscription, 'JOD', 'paid', '20.05', '0.00', $admin);

        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.companies.total', 3)
            ->assertJsonPath('data.subscriptions.active', 1)->assertJsonPath('data.subscriptions.expired', 1)
            ->assertJsonPath('data.payments.successful', 3)->assertJsonPath('data.payments.refunded', 1)
            ->assertJsonPath('data.payments.by_currency.0', ['currency' => 'JOD', 'gross' => '20.05', 'refunded' => '0.00', 'net' => '20.05'])
            ->assertJsonPath('data.payments.by_currency.1', ['currency' => 'USD', 'gross' => '10.31', 'refunded' => '0.02', 'net' => '10.29'])
            ->assertJsonCount(6, 'data.charts.company_registrations')->assertJsonPath('data.charts.company_registrations.0.count', 0)
            ->assertJsonCount(12, 'data.charts.monthly_collections');
        $this->getJson(self::API.'/dashboard?from=2020-01-01&to=2025-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson(self::API.'/payments?currency=USD&status=partially_refunded&from=2025-04-15&to=2025-04-15&provider=manual')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $usd->id);
        $this->getJson(self::API."/payments/{$usd->id}")->assertOk()->assertJsonPath('data.amount', '10.21')
            ->assertJsonMissingPath('data.failure_reason')->assertJsonMissingPath('data.stripe_session_id');
        $this->patchJson(self::API."/payments/{$usd->id}", ['amount' => '0.00'])->assertMethodNotAllowed();
    }

    public function test_notifications_are_owned_and_read_updates_are_idempotent(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $other = User::factory()->superAdmin()->create();
        $company = $this->company();
        $tenant = User::factory()->forCompany($company)->create();
        $notifications = app(\App\Services\Platform\NotificationService::class);
        foreach ([[$admin, null], [$other, null], [$tenant, $company->id]] as [$owner, $id]) {
            $notifications->send($owner, $id, 'test.notice', 'Test notification', 'Test message', 'notice', ['secret' => 'fixture']);
        }
        $notifications->send($admin, null, 'test.notice', 'Duplicate', 'Test message', 'notice', []);
        $this->actingAs($admin, 'web');
        $own = $this->getJson(self::API.'/notifications?type=test.notice&read=0')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.data.secret')->json('data.0.id');
        $this->getJson(self::API.'/notifications/unread-count')->assertJsonPath('data.count', 1);
        foreach ([$other, $tenant] as $owner) {
            $id = AppNotification::query()->where('user_id', $owner->id)->firstOrFail()->id;
            $this->patchJson(self::API."/notifications/{$id}/read")->assertNotFound();
        }
        $this->patchJson(self::API."/notifications/{$own}/read")->assertNoContent();
        $first = AppNotification::query()->findOrFail($own)->read_at;
        $this->travel(2)->seconds();
        $this->patchJson(self::API."/notifications/{$own}/read")->assertNoContent();
        $this->assertTrue($first->eq(AppNotification::query()->findOrFail($own)->read_at));
        $this->patchJson(self::API.'/notifications/read-all')->assertNoContent();
        $this->getJson(self::API.'/notifications/unread-count')->assertJsonPath('data.count', 0);
        $this->assertSame(2, AppNotification::query()->whereNull('read_at')->count());
    }

    public function test_profile_password_change_preserves_special_characters_and_other_accounts(): void
    {
        $old = Str::random(20);
        $new = '  '.Str::random(20).'!"'.chr(92).'{{example}}  ';
        $admin = User::factory()->superAdmin()->create(['password' => $old]);
        $other = User::factory()->superAdmin()->create();
        $this->actingAs($admin, 'web')->withSession([]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seedSessions([$admin, $other]);
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonMissingPath('data.password');
        $this->patchJson(self::API.'/profile', ['name' => 'Updated name', 'phone' => '0123'])->assertOk()->assertJsonPath('data.name', 'Updated name');
        $this->patchJson(self::API.'/profile', ['email' => 'other@example.test', 'role' => 'company_admin'])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'role']);
        $data = ['current_password' => $old, 'password' => $new, 'password_confirmation' => $new];
        $this->patchJson(self::API.'/profile/password', array_replace($data, ['current_password' => 'wrong']))->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
        $this->patchJson(self::API.'/profile/password', array_replace($data, ['password_confirmation' => 'wrong']))->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->patchJson(self::API.'/profile/password', $data)->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => 'fixture-'.$admin->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'fixture-'.$other->id]);
        $this->assertTrue(Hash::check($new, $admin->fresh()->password));
        $this->assertFalse(Hash::check($old, $admin->fresh()->password));
        $this->assertSame($other->password, $other->fresh()->password);
        $this->getJson(self::API.'/profile')->assertOk();
        $this->patchJson(self::API.'/profile/password', $data)->assertUnprocessable();
        $this->patchJson(self::API.'/profile/password', $data)->assertUnprocessable();
        $this->patchJson(self::API.'/profile/password', $data)->assertTooManyRequests()
            ->assertHeader('Retry-After')->assertHeader('Access-Control-Expose-Headers', 'Retry-After');
    }

    private function seedSessions(array $users): void
    {
        config(['session.driver' => 'database']);
        foreach ($users as $user) {
            DB::table('sessions')->insert(['id' => 'fixture-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        }
    }

    private function planPayload(): array
    {
        return ['name' => 'Platform Fixture Plan', 'monthly_price' => '29.15', 'annual_price' => null,
            'currency' => 'USD', 'part_limit' => null, 'has_forecasting' => true];
    }

    private function payment(Subscription $subscription, string $currency, string $status, string $amount, string $refund, User $admin): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'company_id' => $subscription->company_id, 'subscription_id' => $subscription->id, 'provider' => 'manual',
            'currency' => $currency, 'status' => $status, 'amount' => $amount, 'refunded_amount' => $refund,
            'recorded_by' => $admin->id, 'paid_at' => in_array($status, ['pending', 'failed'], true) ? null : now(),
        ])->save();

        return $payment;
    }
}
