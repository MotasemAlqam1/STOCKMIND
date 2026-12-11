<?php

namespace Tests\Feature\Company;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, Payment, Subscription, User};
use App\Services\StripePaymentService;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Testing\TestResponse;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;
use Tests\AuthorizationTestCase;

class SubscriptionCheckoutApiTest extends AuthorizationTestCase
{
    private const PASSWORD = 'Disposable checkout password';
    private ?string $cookie = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database',
            'services.stripe.checkout_enabled' => true, 'services.stripe.checkout_origin' => 'http://localhost:5173',
            'services.stripe.secret' => 'sk_test_'.'fixture', 'services.stripe.account_id' => 'acct_fixture',
        ]);
    }

    public function test_billing_authorization_and_tenant_isolation(): void
    {
        $company = $this->company(CompanyStatus::Suspended);
        $term = $this->pending($company);
        $path = $this->path($term);
        $this->send('GET', $path)->assertUnauthorized();
        $this->login($company, UserRole::WarehouseManager);
        $this->send('GET', $path)->assertForbidden()->assertJsonPath('code', 'role_denied');
        $this->login($company, attributes: ['must_change_password' => true]);
        $this->send('POST', $path)->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->login($company);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.checkout_state', 'none');
        $this->send('POST', $path)->assertForbidden()->assertJsonPath('code', 'company_inactive');
        $company->forceFill(['status' => 'active'])->save();
        $foreign = $this->path($this->pending($this->company()));
        $this->send('GET', $foreign)->assertNotFound();
        $this->send('POST', $foreign)->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_exact_purchased_annual_price_and_resume_same_session_without_activation(): void
    {
        $company = $this->company();
        $term = $this->pending($company, '129.95', 'USD', 'annual');
        $term->plan->forceFill(['annual_price' => '900.00'])->save();
        $actor = $this->login($company);
        $path = $this->path($term);
        $stripe = $this->partialMock(StripePaymentService::class);
        $session = null;
        $stripe->shouldReceive('createCheckout')->once()->andReturnUsing(function (array $params, string $key) use (&$session, $term, $actor) {
            $this->assertMatchesRegularExpression('/^stockmind-checkout-v1-[a-f0-9]{64}$/', $key);
            $this->assertSame(12995, $params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('usd', $params['line_items'][0]['price_data']['currency']);
            $this->assertSame('payment', $params['mode']);
            $this->assertSame('hosted_page', $params['ui_mode']);
            $this->assertSame(['card'], $params['allowed_payment_method_types']);
            $this->assertSame(['enabled' => false], $params['adaptive_pricing']);
            $this->assertSame('http://localhost:5173/company/subscriptions/'.$term->id.'?checkout=returned', $params['success_url']);
            $this->assertDatabaseHas('payments', ['status' => 'pending', 'recorded_by' => $actor->id, 'stripe_session_id' => null]);

            return $session = $this->stripeSession($params);
        });
        $stripe->shouldReceive('retrieveCheckout')->with('cs_test_fixture')->once()->andReturnUsing(function () use (&$session) { return $session; });

        $this->send('POST', $path, ['price' => '0.01', 'company_id' => 456, 'payment_status' => 'paid'])
            ->assertUnprocessable();
        $this->send('POST', $path, (object) [])->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/c/pay/fixture');
        $this->send('POST', $path)->assertOk();
        $this->send('GET', $path.'?checkout=returned')->assertOk()->assertJsonPath('data.checkout_state', 'awaiting_payment')
            ->assertJsonPath('data.amount', '129.95')->assertJsonMissingPath('data.checkout_url');
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertDatabaseHas('subscriptions', ['id' => $term->id, 'status' => 'pending', 'starts_at' => null, 'activation_method' => 'manual']);
    }

    public function test_disabled_billing_currency_and_snapshot_validation_leave_no_attempt(): void
    {
        $company = $this->company();
        $this->login($company);
        config(['services.stripe.checkout_enabled' => false]);
        $this->send('POST', $this->path($this->pending($company)))->assertServiceUnavailable()->assertJsonPath('code', 'stripe_unavailable');
        config(['services.stripe.checkout_enabled' => true]);
        $this->send('POST', $this->path($this->pending($company, '10.00', 'JOD')))
            ->assertUnprocessable()->assertJsonPath('errors.subscription.0', 'stripe_currency_unsupported');
        $this->send('POST', $this->path($this->pending($company, '0.49')))
            ->assertUnprocessable()->assertJsonPath('errors.subscription.0', 'stripe_amount_unsupported');
        $this->send('POST', $this->path($this->pending($company, '1000000.00')))
            ->assertUnprocessable()->assertJsonPath('errors.subscription.0', 'stripe_amount_unsupported');
        $term = $this->pending($company);
        $term->forceFill(['price' => '11.00'])->save();
        $this->send('POST', $this->path($term))->assertConflict()->assertJsonPath('code', 'subscription_snapshot_invalid');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_timeout_reuses_original_parameters_and_blocks_platform_cancellation_and_other_term(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $path = $this->path($term);
        $command = null;
        $calls = 0;
        $this->partialMock(StripePaymentService::class)->shouldReceive('createCheckout')->twice()
            ->andReturnUsing(function (array $params, string $key) use (&$command, &$calls) {
                if (++$calls === 1) {
                    $command = [$params, $key];
                    throw new ApiConnectionException('Private provider details');
                }

                $this->assertSame($command, [$params, $key]);

                return $this->stripeSession($params);
            });

        $this->send('POST', $path)->assertServiceUnavailable()->assertExactJson(['message' => 'Stripe Checkout is unavailable.', 'code' => 'stripe_unavailable']);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.checkout_state', 'processing');
        $this->send('POST', $this->path($this->pending($company)))->assertConflict()->assertJsonPath('code', 'subscription_payment_conflict');
        $this->platformCancel($term)->assertConflict()->assertJsonPath('code', 'subscription_payment_conflict');
        $this->login($company);
        $this->send('POST', $path)->assertCreated();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_unlinked_attempt_past_safe_window_remains_reserved(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $path = $this->path($term);
        $this->partialMock(StripePaymentService::class)->shouldReceive('createCheckout')->once()
            ->andThrow(new ApiConnectionException('timeout'));
        $this->send('POST', $path)->assertServiceUnavailable();
        Payment::query()->update(['created_at' => now()->subMinutes(85)]);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.checkout_state', 'needs_review');
        $this->send('POST', $path)->assertConflict()->assertJsonPath('code', 'checkout_reconciliation_required');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_only_verified_expired_unpaid_session_allows_replacement(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $path = $this->path($term);
        $expired = null;
        $stripe = $this->partialMock(StripePaymentService::class);
        $stripe->shouldReceive('createCheckout')->once()->andReturnUsing(function (array $params) use (&$expired) {
            $expired = $this->stripeSession($params, ['status' => 'expired', 'url' => null]);

            return $this->stripeSession($params);
        });
        $stripe->shouldReceive('retrieveCheckout')->once()->with('cs_test_fixture')->andReturnUsing(function () use (&$expired) { return $expired; });
        $stripe->shouldReceive('createCheckout')->once()->andReturnUsing(fn (array $params) =>
            $this->stripeSession($params, ['id' => 'cs_test_replacement']));
        $this->send('POST', $path)->assertCreated();
        $this->send('POST', $path)->assertCreated();
        $this->assertDatabaseHas('payments', ['stripe_session_id' => 'cs_test_fixture', 'status' => 'cancelled']);
        $this->assertDatabaseHas('payments', ['stripe_session_id' => 'cs_test_replacement', 'status' => 'pending']);
    }

    public function test_rejects_mismatching_provider_data_and_overlap(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $path = $this->path($term);
        $this->partialMock(StripePaymentService::class)->shouldReceive('createCheckout')->once()
            ->andReturnUsing(fn (array $params) => $this->stripeSession($params, ['url' => 'https://checkout.stripe.com.example.test/pay']));
        $active = $this->subscribe($company);
        $this->send('POST', $path)->assertConflict()->assertJsonPath('code', 'subscription_overlap');
        $active->forceFill(['expires_at' => now()->subSecond()])->save();
        $this->send('POST', $path)->assertConflict()->assertJsonPath('code', 'checkout_reconciliation_required');
        $this->assertDatabaseHas('payments', ['status' => 'pending', 'stripe_session_id' => null]);
    }

    public function test_provider_paid_session_is_linked_for_fulfillment_without_granting_access(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $path = $this->path($term);
        $this->partialMock(StripePaymentService::class)->shouldReceive('createCheckout')->once()
            ->andReturnUsing(fn (array $params) => $this->stripeSession($params, [
                'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_fixture', 'url' => null,
            ]));

        $this->send('POST', $path)->assertConflict()->assertJsonPath('code', 'checkout_in_progress');
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.checkout_state', 'processing');
        $this->assertDatabaseHas('payments', [
            'stripe_session_id' => 'cs_test_fixture', 'stripe_payment_intent_id' => 'pi_fixture',
            'status' => 'pending', 'paid_at' => null,
        ]);
        $this->assertDatabaseHas('subscriptions', ['id' => $term->id, 'status' => 'pending', 'starts_at' => null]);
    }

    public function test_company_suspension_during_provider_call_prevents_handoff(): void
    {
        $company = $this->company();
        $term = $this->pending($company);
        $this->login($company);
        $this->partialMock(StripePaymentService::class)->shouldReceive('createCheckout')->once()
            ->andReturnUsing(function (array $params) use ($company) {
                $company->forceFill(['status' => CompanyStatus::Suspended])->save();

                return $this->stripeSession($params);
            });
        $this->send('POST', $this->path($term))->assertForbidden()->assertJsonMissingPath('data.checkout_url');
        $this->assertDatabaseHas('payments', ['status' => 'pending', 'stripe_session_id' => null]);
    }

    private function pending(Company $company, string $price = '10.00', string $currency = 'USD', string $cycle = 'monthly'): Subscription
    {
        return $this->subscribe($company, [
            'status' => 'pending', 'activation_method' => 'manual', 'price' => $price, 'currency' => $currency,
            'billing_cycle' => $cycle, 'starts_at' => null, 'expires_at' => null,
            'plan_snapshot' => ['name' => 'Purchased', 'monthly_price' => $price, 'annual_price' => $price, 'currency' => $currency],
        ]);
    }

    private function stripeSession(array $params, array $overrides = []): Session
    {
        return Session::constructFrom(array_replace([
            'id' => 'cs_test_fixture', 'object' => 'checkout.session', 'mode' => 'payment', 'livemode' => false,
            'status' => 'open', 'currency' => 'usd', 'payment_status' => 'unpaid',
            'amount_total' => $params['line_items'][0]['price_data']['unit_amount'], 'expires_at' => $params['expires_at'],
            'client_reference_id' => $params['client_reference_id'], 'metadata' => $params['metadata'],
            'url' => 'https://checkout.stripe.com/c/pay/fixture', 'payment_intent' => null,
        ], $overrides));
    }

    private function platformCancel(Subscription $term): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        return $this->actingAs(User::factory()->superAdmin()->create(), 'web')
            ->postJson('/api/platform/subscriptions/'.$term->id.'/cancel');
    }

    private function login(Company $company, UserRole $role = UserRole::CompanyAdmin, array $attributes = []): User
    {
        $this->cookie = null;
        $actor = User::factory()->forCompany($company, $role)->create($attributes + ['password' => self::PASSWORD]);
        $this->send('POST', '/login', ['email' => $actor->email, 'password' => self::PASSWORD])->assertOk();

        return $actor;
    }

    private function send(string $method, string $path, array|object|null $body = null): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $name = config('session.cookie');
        $response = $this->call($method, $path, [], $this->cookie === null ? [] : [$name => $this->cookie], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:5173', 'CONTENT_TYPE' => 'application/json',
        ], $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
        $this->cookie = $response->getCookie($name, false)?->getValue() ?? $this->cookie;

        return $response;
    }

    private function path(Subscription $term): string
    {
        return '/api/company/subscriptions/'.$term->id.'/checkout';
    }
}
