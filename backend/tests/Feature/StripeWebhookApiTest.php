<?php

namespace Tests\Feature;

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, Payment, Subscription, User};
use App\Services\Platform\NotificationService;
use App\Services\StripePaymentService;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;
use Tests\AuthorizationTestCase;

class StripeWebhookApiTest extends AuthorizationTestCase
{
    private const SECRET = 'whsec_'.'synthetic';
    private const URL = '/api/webhooks/stripe';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.stripe.secret' => 'sk_test_'.'synthetic',
            'services.stripe.account_id' => 'acct_synthetic',
            'services.stripe.webhook_secret' => self::SECRET,
            'services.stripe.checkout_enabled' => false,
            'sanctum.stateful' => ['localhost:5173'],
        ]);
    }

    public function test_signature_raw_bytes_account_mode_and_body_limit(): void
    {
        [, , $payment] = $this->pending();
        $body = $this->body('evt_signed', $this->stripeSession($payment));
        $this->partialMock(StripePaymentService::class)->shouldNotReceive('retrieveCheckout');
        $this->send($body, 't=0,v1=wrong')->assertBadRequest()->assertJsonPath('code', 'stripe_signature_invalid');
        $this->send($body.' ', $this->signature($body))->assertBadRequest()->assertJsonPath('code', 'stripe_signature_invalid');
        $this->send($body, $this->signature($body, time() - 301))->assertBadRequest()->assertJsonPath('code', 'stripe_signature_invalid');
        $this->send('null')->assertBadRequest()->assertJsonPath('code', 'stripe_event_invalid');
        $this->send(str_repeat(' ', 262145))->assertStatus(413);
        foreach ([['livemode' => true], ['account' => 'acct_foreign'], ['context' => 'ctx_other']] as $change) {
            $this->send($this->body('evt_invalid', $this->stripeSession($payment), envelope: $change))->assertBadRequest()
                ->assertJsonPath('code', 'stripe_event_invalid');
        }
        config(['services.stripe.webhook_secret' => null]);
        $this->send($body)->assertServiceUnavailable();
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertSame('pending', $payment->fresh()->status->value);
    }

    public function test_paid_event_recovers_unlinked_session_and_activates_once_using_purchased_annual_terms(): void
    {
        $this->travelTo(now()->setDate(2024, 2, 29)->setTime(10, 30));
        [$company, $term, $payment] = $this->pending(cycle: 'annual', linked: false);
        User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $term->plan->forceFill(['annual_price' => '999.00'])->save();
        $session = $this->stripeSession($payment);
        $this->mockSession($session, 2);
        $body = $this->body('evt_first', $session);
        $this->send($body)->assertNoContent()->assertCookieMissing(config('session.cookie'));
        $this->send($body)->assertNoContent();
        $this->send($this->body('evt_different', $session, 'checkout.session.async_payment_succeeded'))->assertNoContent();
        $active = $term->fresh();
        $this->assertSame('2025-02-28 10:30:00', $active->expires_at->toDateTimeString());
        $this->assertSame('129.95', $active->price);
        $this->assertSame($term->plan_snapshot, $active->plan_snapshot);
        $this->assertNull($active->activated_by);
        $this->assertDatabaseHas('subscriptions', ['id' => $term->id, 'status' => 'active', 'activation_method' => 'stripe']);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id, 'status' => 'paid', 'amount' => '129.95',
            'stripe_session_id' => 'cs_test_synthetic', 'stripe_payment_intent_id' => 'pi_synthetic',
        ]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_first', 'status' => 'processed', 'payment_id' => $payment->id]);
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_different', 'status' => 'ignored']);
    }

    public function test_signed_and_retrieved_identity_and_price_mismatches_are_quarantined(): void
    {
        [, $term, $payment] = $this->pending();
        $valid = $this->stripeSession($payment);
        $this->mockSession($valid, 5);
        foreach ([
            ['metadata' => array_replace($valid['metadata'], ['company_id' => '999'])],
            ['metadata' => array_replace($valid['metadata'], ['subscription_id' => '999'])],
            ['amount_total' => 10],
            ['currency' => 'jod'],
            ['payment_intent' => 'pi_other'],
        ] as $i => $patch) {
            $id = 'evt_mismatch_'.$i;
            $this->send($this->body($id, array_replace($valid, $patch)))->assertNoContent();
            $this->assertDatabaseHas('payment_events', ['event_id' => $id, 'status' => 'failed', 'error_message' => 'checkout_identity_or_amount_mismatch']);
        }
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertSame('pending', $payment->fresh()->status->value);
    }

    public function test_retrieved_intent_amount_mismatch_cannot_record_a_payment(): void
    {
        [, , $payment] = $this->pending();
        $session = $this->stripeSession($payment);
        $changed = $session;
        $changed['payment_intent']['amount_received'] = 12994;
        $this->mockSession($changed);
        $this->send($this->body('evt_bad_intent', $session))->assertNoContent();
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_bad_intent', 'status' => 'failed',
            'error_message' => 'payment_intent_amount_or_currency_mismatch']);
        $this->assertSame('pending', $payment->fresh()->status->value);
    }

    public function test_delayed_then_out_of_order_delivery_never_downgrades_payment(): void
    {
        [, $term, $payment] = $this->pending();
        $paid = $this->stripeSession($payment);
        $unpaid = array_replace($paid, ['payment_status' => 'unpaid', 'payment_intent' => null]);
        $this->partialMock(StripePaymentService::class)->shouldReceive('retrieveCheckout')->times(3)
            ->andReturn(Session::constructFrom($unpaid), Session::constructFrom($paid), Session::constructFrom($paid));
        $this->send($this->body('evt_unpaid', $unpaid))->assertNoContent();
        $this->assertSame('pending', $payment->fresh()->status->value);
        $this->send($this->body('evt_async', $paid, 'checkout.session.async_payment_succeeded'))->assertNoContent();
        $this->send($this->body('evt_stale', array_replace($unpaid, ['status' => 'expired']), 'checkout.session.expired'))->assertNoContent();
        $this->assertSame('paid', $payment->fresh()->status->value);
        $this->assertSame('active', $term->fresh()->status->value);
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_stale', 'status' => 'ignored']);
    }

    public function test_failure_keeps_reservation_until_unpaid_expiry_is_proven(): void
    {
        [, $term, $payment] = $this->pending(linked: false);
        $open = array_replace($this->stripeSession($payment), ['status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null]);
        $expired = array_replace($open, ['status' => 'expired']);
        $this->partialMock(StripePaymentService::class)->shouldReceive('retrieveCheckout')->twice()
            ->andReturn(Session::constructFrom($open), Session::constructFrom($expired));
        $this->send($this->body('evt_failed', $open, 'checkout.session.async_payment_failed'))->assertNoContent();
        $this->assertSame('pending', $payment->fresh()->status->value);
        $this->send($this->body('evt_expired', $expired, 'checkout.session.expired'))->assertNoContent();
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'cancelled', 'stripe_session_id' => 'cs_test_synthetic']);
    }

    public function test_provider_timeout_and_mid_transaction_failure_both_allow_clean_retry(): void
    {
        [$company, $term, $payment] = $this->pending();
        User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $session = $this->stripeSession($payment);
        $this->partialMock(StripePaymentService::class)->shouldReceive('retrieveCheckout')->once()
            ->andThrow(new ApiConnectionException('synthetic transient detail'));
        $body = $this->body('evt_retry', $session);
        $this->send($body)->assertServiceUnavailable()->assertJsonPath('code', 'stripe_unavailable');
        $this->mockSession($session, 2);
        $this->partialMock(NotificationService::class)->shouldReceive('companyAdmins')->once()
            ->andThrow(new RuntimeException('synthetic notification failure'));
        $this->send($body)->assertServiceUnavailable();
        $this->assertSame('pending', $payment->fresh()->status->value);
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->app->forgetInstance(NotificationService::class);
        $this->send($body)->assertNoContent();
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_retry', 'status' => 'processed']);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_verified_money_can_be_recorded_without_granting_access(): void
    {
        $operator = User::factory()->superAdmin()->create();
        [$company, $term, $payment] = $this->pending();
        $this->subscribe($company);
        $session = $this->stripeSession($payment);
        $this->mockSession($session, 2);
        $this->actingAs($operator, 'web')->postJson('/api/platform/subscriptions/'.$term->id.'/activate', ['payment_confirmed' => true])
            ->assertConflict();
        $this->send($this->body('evt_overlap', $session))->assertNoContent();
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_overlap', 'status' => 'failed', 'error_message' => 'subscription_overlap']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'paid']);
        $this->assertDatabaseHas('notifications', ['user_id' => $operator->id, 'type' => 'payment.stripe_review']);
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $this->send($this->body('evt_after_conflict', $session))->assertNoContent();
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_unrelated_and_unsupported_events_do_not_read_gateway_or_change_billing(): void
    {
        [, , $payment] = $this->pending(linked: false);
        $session = $this->stripeSession($payment);
        $session['metadata'] = [];
        $this->partialMock(StripePaymentService::class)->shouldNotReceive('retrieveCheckout');
        $this->send($this->body('evt_other', $session, 'charge.refunded'))->assertNoContent();
        $this->send($this->body('evt_unrelated', $session))->assertNoContent();
        $this->assertDatabaseCount('payment_events', 2);
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_unrelated', 'status' => 'ignored', 'payment_id' => null]);
        $this->assertSame('pending', $payment->fresh()->status->value);
    }

    public function test_existing_manual_payment_blocks_stripe_activation_without_rewriting_manual_history(): void
    {
        [, $term, $payment] = $this->pending();
        $manual = new Payment;
        $manual->forceFill([
            'company_id' => $term->company_id, 'subscription_id' => $term->id, 'amount' => $term->price,
            'currency' => 'USD', 'status' => 'paid', 'provider' => 'manual', 'paid_at' => now(),
        ])->save();
        $before = $manual->refresh()->getAttributes();
        $session = $this->stripeSession($payment);
        $this->mockSession($session);
        $this->send($this->body('evt_manual_conflict', $session))->assertNoContent();
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_manual_conflict', 'status' => 'failed',
            'error_message' => 'subscription_payment_conflict']);
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertSame('paid', $payment->fresh()->status->value);
        $this->assertSame($before, $manual->fresh()->getAttributes());
    }

    public function test_a_success_event_retries_until_stripe_corroborates_payment(): void
    {
        [$company, $term, $payment] = $this->pending();
        $company->forceFill(['status' => CompanyStatus::Suspended])->save();
        $paid = $this->stripeSession($payment);
        $lagging = array_replace($paid, ['status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null]);
        $this->partialMock(StripePaymentService::class)->shouldReceive('retrieveCheckout')->twice()
            ->andReturn(Session::constructFrom($lagging), Session::constructFrom($paid));
        $body = $this->body('evt_lag', $paid);
        $this->send($body)->assertServiceUnavailable();
        $this->assertDatabaseCount('payment_events', 0);
        $this->send($body)->assertNoContent();
        $this->assertDatabaseHas('payment_events', ['event_id' => 'evt_lag', 'status' => 'failed', 'error_message' => 'company_inactive']);
        $this->assertSame('pending', $term->fresh()->status->value);
        $this->assertSame('paid', $payment->fresh()->status->value);
    }

    private function pending(string $cycle = 'monthly', bool $linked = true): array
    {
        $company = $this->company();
        $term = $this->subscribe($company, [
            'status' => 'pending', 'activation_method' => 'manual', 'price' => '129.95', 'currency' => 'USD',
            'billing_cycle' => $cycle, 'starts_at' => null, 'expires_at' => null,
            'plan_snapshot' => ['name' => 'Purchased', 'monthly_price' => '129.95', 'annual_price' => '129.95', 'currency' => 'USD'],
        ]);
        $payment = new Payment;
        $payment->forceFill([
            'company_id' => $company->id, 'subscription_id' => $term->id, 'provider' => 'stripe', 'status' => 'pending',
            'amount' => $term->price, 'currency' => 'USD', 'stripe_session_id' => $linked ? 'cs_test_synthetic' : null,
        ])->save();

        return [$company, $term, $payment];
    }

    private function stripeSession(Payment $payment): array
    {
        return [
            'object' => 'checkout.session', 'id' => 'cs_test_synthetic', 'mode' => 'payment', 'livemode' => false,
            'status' => 'complete', 'payment_status' => 'paid', 'currency' => 'usd', 'amount_total' => 12995,
            'expires_at' => $payment->created_at->getTimestamp() + 7200, 'client_reference_id' => (string) $payment->id,
            'metadata' => [
                'payment_id' => (string) $payment->id, 'company_id' => (string) $payment->company_id,
                'subscription_id' => (string) $payment->subscription_id,
            ],
            'payment_intent' => [
                'object' => 'payment_intent', 'id' => 'pi_synthetic', 'livemode' => false,
                'status' => 'succeeded', 'currency' => 'usd', 'amount' => 12995, 'amount_received' => 12995,
            ],
        ];
    }

    private function mockSession(array $session, int $times = 1): void
    {
        $this->partialMock(StripePaymentService::class)->shouldReceive('retrieveCheckout')->times($times)
            ->with('cs_test_synthetic')->andReturn(Session::constructFrom($session));
    }

    private function body(string $id, array $session, string $type = 'checkout.session.completed', array $envelope = []): string
    {
        if (is_array($session['payment_intent'])) {
            $session['payment_intent'] = $session['payment_intent']['id'];
        }

        return json_encode(array_replace([
            'id' => $id, 'object' => 'event', 'livemode' => false, 'type' => $type, 'created' => now()->timestamp,
            'data' => ['object' => $session],
        ], $envelope), JSON_THROW_ON_ERROR);
    }

    private function signature(string $body, ?int $when = null): string
    {
        $when ??= time();

        return 't='.$when.',v1='.hash_hmac('sha256', $when.'.'.$body, self::SECRET);
    }

    private function send(string $body, ?string $signature = null): TestResponse
    {
        return $this->call('POST', self::URL, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_ORIGIN' => 'http://localhost:5173', 'HTTP_STRIPE_SIGNATURE' => $signature ?? $this->signature($body),
        ], $body);
    }
}
