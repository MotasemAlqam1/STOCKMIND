<?php

namespace App\Services;

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, PaymentEventStatus, PaymentProvider, PaymentStatus, SubscriptionStatus};
use App\Models\{Company, Payment, PaymentEvent, Subscription};
use App\Services\Company\SubscriptionCheckoutService;
use App\Services\Platform\{NotificationService, SubscriptionService};
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\PaymentIntent;
use UnexpectedValueException;

class StripeWebhookService
{
    private const COMPLETED = 'checkout.session.completed';
    private const SUCCEEDED = 'checkout.session.async_payment_succeeded';
    private const FAILED = 'checkout.session.async_payment_failed';
    private const EXPIRED = 'checkout.session.expired';

    public function __construct(
        private readonly StripePaymentService $stripe,
        private readonly SubscriptionService $subscriptions,
        private readonly NotificationService $notifications,
    ) {}

    public function handle(Event $event): void
    {
        $supported = in_array($event->type, [self::COMPLETED, self::SUCCEEDED, self::FAILED, self::EXPIRED], true);
        $snapshot = $event->data->object ?? null;
        if ($supported && (!$snapshot instanceof Session || ($snapshot->livemode ?? null) !== false
            || !is_string($snapshot->id ?? null) || !preg_match('/\Acs_test_[A-Za-z0-9]{1,200}\z/', $snapshot->id))) {
            throw new UnexpectedValueException('Invalid Stripe Checkout event.');
        }
        if (PaymentEvent::query()->where('event_id', $event->id)->where('status', '!=', PaymentEventStatus::Pending)->exists()) {
            return;
        }
        if (!$supported) {
            $this->ignore($event);

            return;
        }

        $linked = Payment::query()->where('stripe_session_id', $snapshot->id)->first();
        $paymentId = filter_var($snapshot->metadata->payment_id ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $candidate = $linked ?? ($paymentId === false ? null : Payment::query()->find($paymentId));
        if ($candidate === null || $candidate->provider !== PaymentProvider::Stripe) {
            $this->ignore($event);

            return;
        }

        // Resolve current provider state outside the database transaction.
        $session = $this->stripe->retrieveCheckout($snapshot->id);
        DB::transaction(function () use ($event, $snapshot, $session, $candidate, $linked) {
            $company = Company::query()->lockForUpdate()->findOrFail($candidate->company_id);
            $start = now()->startOfSecond();
            $terms = $company->subscriptions()->where(fn ($query) => $query->whereKey($candidate->subscription_id)
                ->orWhere(fn ($active) => $active->where('status', SubscriptionStatus::Active)
                    ->whereNull('cancelled_at')->where('expires_at', '>', $start)))
                ->orderBy('id')->lockForUpdate()->get();
            $term = $terms->find($candidate->subscription_id);
            $payments = $company->payments()->where('subscription_id', $candidate->subscription_id)
                ->orderBy('id')->lockForUpdate()->get();
            $payment = $payments->find($candidate->id);
            $receipt = $this->claim($event);
            if ($receipt->status !== PaymentEventStatus::Pending) {
                return;
            }
            if (!$payment || !$term || !$this->matches($snapshot, $session, $payment, $event)) {
                $this->finish($receipt, PaymentEventStatus::Failed, $linked ? $payment : null, 'checkout_identity_or_amount_mismatch');

                return;
            }

            $this->apply($event, $session, $snapshot, $receipt, $company, $term, $payment, $payments, $terms->count() > 1, $start);
        }, 3);
    }

    private function apply(Event $event, Session $session, Session $snapshot, PaymentEvent $receipt, Company $company,
        Subscription $term, Payment $payment, Collection $payments, bool $overlap, CarbonInterface $start): void
    {
        if (in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true)) {
            $this->finish($receipt, PaymentEventStatus::Ignored, $payment);

            return;
        }

        $intent = $session->payment_intent ?? null;
        $intentId = $intent instanceof PaymentIntent ? $intent->id : $intent;
        if ($intentId !== null && Payment::query()->where('stripe_payment_intent_id', $intentId)->whereKeyNot($payment->id)->exists()) {
            $this->finish($receipt, PaymentEventStatus::Failed, $payment, 'payment_intent_already_linked');

            return;
        }
        if (Payment::query()->where('stripe_session_id', $session->id)->whereKeyNot($payment->id)->exists()) {
            $this->finish($receipt, PaymentEventStatus::Failed, null, 'checkout_session_already_linked');

            return;
        }

        if ($event->type === self::SUCCEEDED && $snapshot->payment_status !== 'paid') {
            $this->finish($receipt, PaymentEventStatus::Failed, $payment, 'unexpected_async_success_snapshot');

            return;
        }
        if (in_array($event->type, [self::COMPLETED, self::SUCCEEDED], true) && $snapshot->payment_status === 'paid') {
            if ($session->status !== 'complete' || $session->payment_status !== 'paid' || !$intent instanceof PaymentIntent
                || $intent->status !== 'succeeded') {
                // A signed success may arrive before the authenticated read has caught up.
                throw new RuntimeException('Stripe payment status is not yet confirmed.');
            }
            if ($intent->amount_received !== $session->amount_total || $intent->amount !== $session->amount_total
                || $intent->currency !== 'usd' || $intent->livemode !== false) {
                $this->finish($receipt, PaymentEventStatus::Failed, $payment, 'payment_intent_amount_or_currency_mismatch');

                return;
            }

            $blocked = $this->activationBlock($company, $term, $payment, $payments, $overlap);
            $payment->forceFill([
                'status' => PaymentStatus::Paid, 'stripe_session_id' => $session->id, 'stripe_payment_intent_id' => $intentId,
                'paid_at' => CarbonImmutable::createFromTimestampUTC($event->created),
            ])->save();
            if ($blocked !== null) {
                $this->finish($receipt, PaymentEventStatus::Failed, $payment, $blocked);

                return;
            }

            $term->forceFill([
                'status' => SubscriptionStatus::Active, 'activation_method' => ActivationMethod::Stripe,
                'starts_at' => $start, 'expires_at' => $this->subscriptions->expiration($start, $term->billing_cycle),
                'activated_by' => null,
            ])->save();
            $this->notifications->companyAdmins($company, 'subscription.activated', 'Subscription activated',
                'Your subscription was activated.', "subscription:{$term->id}:activated", ['subscription_id' => $term->id]);
            $this->finish($receipt, PaymentEventStatus::Processed, $payment);

            return;
        }

        $expired = in_array($event->type, [self::EXPIRED, self::FAILED], true) && $snapshot->payment_status === 'unpaid'
            && $session->status === 'expired' && $session->payment_status === 'unpaid'
            && (($intent === null && $payment->stripe_payment_intent_id === null && ($snapshot->payment_intent ?? null) === null)
                || ($intent instanceof PaymentIntent && $intent->status === 'canceled'
                    && $intent->livemode === false && $intent->currency === 'usd'
                    && $intent->amount === $session->amount_total && $intent->amount_received === 0));
        if ($expired && $payment->status === PaymentStatus::Pending) {
            $payment->forceFill([
                'status' => PaymentStatus::Cancelled, 'stripe_session_id' => $session->id, 'stripe_payment_intent_id' => $intentId,
            ])->save();
            $this->finish($receipt, PaymentEventStatus::Processed, $payment);

            return;
        }

        $this->finish($receipt, PaymentEventStatus::Ignored, $payment);
    }

    private function matches(Session $snapshot, Session $session, Payment $payment, Event $event): bool
    {
        $minor = BigDecimal::of($payment->amount)->multipliedBy(100)->toInt();
        $expires = $payment->created_at->getTimestamp() + SubscriptionCheckoutService::SESSION_LIFETIME;
        $intent = $session->payment_intent ?? null;
        $intentId = $intent instanceof PaymentIntent ? $intent->id : $intent;
        $signedIntent = $snapshot->payment_intent ?? null;
        if ($signedIntent instanceof PaymentIntent) {
            $signedIntent = $signedIntent->id;
        }
        if ($payment->provider !== PaymentProvider::Stripe || $payment->currency !== 'USD' || $minor < 50 || $minor > 99999999
            || $snapshot->id !== $session->id || ($payment->stripe_session_id !== null && $payment->stripe_session_id !== $session->id)
            || ($intentId !== null && (!is_string($intentId) || !preg_match('/\Api_[A-Za-z0-9]{1,200}\z/', $intentId)))
            || ($signedIntent !== null && (!is_string($signedIntent) || !preg_match('/\Api_[A-Za-z0-9]{1,200}\z/', $signedIntent)))
            || count(array_unique(array_filter([$intentId, $signedIntent, $payment->stripe_payment_intent_id], 'is_string'))) > 1
            || $event->created < $payment->created_at->getTimestamp()) {
            return false;
        }

        foreach ([$snapshot, $session] as $view) {
            if (($view->livemode ?? null) !== false || ($view->mode ?? null) !== 'payment'
                || ($view->currency ?? null) !== 'usd' || ($view->amount_total ?? null) !== $minor
                || ($view->expires_at ?? null) !== $expires || ($view->client_reference_id ?? null) !== (string) $payment->id
                || ($view->metadata->payment_id ?? null) !== (string) $payment->id
                || ($view->metadata->company_id ?? null) !== (string) $payment->company_id
                || ($view->metadata->subscription_id ?? null) !== (string) $payment->subscription_id) {
                return false;
            }
        }

        return true;
    }

    private function activationBlock(Company $company, Subscription $term, Payment $payment, Collection $payments, bool $overlap): ?string
    {
        $snapshot = $term->plan_snapshot;
        $price = $snapshot[$term->billing_cycle === BillingCycle::Annual ? 'annual_price' : 'monthly_price'] ?? null;

        return match (true) {
            $company->status !== CompanyStatus::Active => 'company_inactive',
            $overlap => 'subscription_overlap',
            $payment->status !== PaymentStatus::Pending || $term->status !== SubscriptionStatus::Pending
                || $term->activation_method !== ActivationMethod::Manual || $term->cancelled_at !== null
                || $term->starts_at !== null || $term->expires_at !== null || $term->activated_by !== null => 'subscription_not_eligible',
            $term->price !== $payment->amount || $term->currency !== $payment->currency || ($snapshot['currency'] ?? null) !== $payment->currency
                || (!is_string($price) && !is_int($price)) || !preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', (string) $price)
                || !BigDecimal::of((string) $price)->isEqualTo($payment->amount) => 'subscription_snapshot_invalid',
            $payments->contains(fn (Payment $other) => $other->id !== $payment->id
                && in_array($other->status, [PaymentStatus::Pending, PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true))
                => 'subscription_payment_conflict',
            default => null,
        };
    }

    private function ignore(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $receipt = $this->claim($event);
            if ($receipt->status === PaymentEventStatus::Pending) {
                $this->finish($receipt, PaymentEventStatus::Ignored);
            }
        }, 3);
    }

    private function claim(Event $event): PaymentEvent
    {
        DB::table('payment_events')->upsert([[
            'event_id' => $event->id, 'event_type' => $event->type, 'status' => PaymentEventStatus::Pending->value,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['event_id'], ['event_id']);

        return PaymentEvent::query()->where('event_id', $event->id)->lockForUpdate()->firstOrFail();
    }

    private function finish(PaymentEvent $receipt, PaymentEventStatus $status, ?Payment $payment = null, ?string $reason = null): void
    {
        $receipt->forceFill([
            'status' => $status, 'payment_id' => $payment?->id, 'processed_at' => now(), 'error_message' => $reason,
        ])->save();
        if ($status === PaymentEventStatus::Failed) {
            $this->notifications->stripePaymentReview($receipt->id, $payment?->id);
        }
    }
}
