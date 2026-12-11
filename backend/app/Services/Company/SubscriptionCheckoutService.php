<?php

namespace App\Services\Company;

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, PaymentEventStatus, PaymentProvider, PaymentStatus, SubscriptionStatus, UserRole};
use App\Models\{Company, Payment, Subscription, User};
use App\Services\{PermissionService, StripePaymentService, TenantSessionCredentials};
use App\Support\Platform\Conflict;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\PaymentIntent;

class SubscriptionCheckoutService
{
    private const CREATE_WINDOW = 85 * 60;
    public const SESSION_LIFETIME = 2 * 3600;

    public function __construct(
        private readonly StripePaymentService $stripe,
        private readonly PermissionService $permissions,
        private readonly TenantSessionCredentials $credentials,
        private readonly TenantContext $tenant,
    ) {}

    public function start(Request $request, Subscription $subscription, string $origin): array
    {
        // A single explicit request can replace a verified expired attempt once.
        for ($try = 0; $try < 2; $try++) {
            [$attempt, $term, $minor] = $this->locked($request, $subscription, function (Company $company, Subscription $term, User $actor) {
                $minor = $this->minorUnits($term);

                return [$this->reserve($company, $term, $actor, $minor), $term, $minor];
            });

            $reference = (string) $attempt->id;
            $metadata = [
                'payment_id' => $reference,
                'company_id' => (string) $attempt->company_id,
                'subscription_id' => (string) $attempt->subscription_id,
            ];
            $expires = $attempt->created_at->getTimestamp() + self::SESSION_LIFETIME;
            $existing = $attempt->stripe_session_id;
            if ($existing !== null) {
                $session = $this->stripe->retrieveCheckout($existing);
            } else {
                if ($this->createWindowClosed($attempt)) {
                    throw new Conflict('checkout_reconciliation_required', 'The previous Checkout attempt requires review.');
                }

                $return = $origin.'/company/subscriptions/'.$subscription->id;
                $session = $this->stripe->createCheckout([
                    'mode' => 'payment', 'ui_mode' => 'hosted_page', 'allowed_payment_method_types' => ['card'],
                    'adaptive_pricing' => ['enabled' => false],
                    'line_items' => [[
                        'price_data' => [
                            'currency' => 'usd',
                            'unit_amount' => $minor,
                            'product_data' => ['name' => 'STOCKMIND '.($term->billing_cycle === BillingCycle::Annual ? 'annual' : 'monthly').' subscription'],
                        ],
                        'quantity' => 1,
                    ]],
                    'client_reference_id' => $reference, 'metadata' => $metadata, 'expires_at' => $expires,
                    'success_url' => $return.'?checkout=returned', 'cancel_url' => $return.'?checkout=cancelled',
                ], 'stockmind-checkout-v1-'.hash('sha256', implode(':', [
                    $reference, $attempt->company_id, $attempt->subscription_id, $attempt->created_at->getTimestamp(),
                ])));
            }

            $result = $this->link($request, $subscription, $attempt, $session, $metadata, $expires);
            if ($result !== null) {
                if (!isset($result['data'])) {
                    throw new Conflict('checkout_in_progress', 'Checkout is awaiting payment verification.');
                }

                return $result;
            }
        }

        throw new Conflict('checkout_reconciliation_required', 'The previous Checkout attempt requires review.');
    }

    public function status(Subscription $subscription): array
    {
        $payment = $subscription->payments()->forTenant()->where('provider', PaymentProvider::Stripe)
            ->latest('id')->first();
        $flagged = $payment?->paymentEvents()->where('status', PaymentEventStatus::Failed)->exists();
        $state = match ($payment?->status) {
            null => 'none',
            PaymentStatus::Paid => $flagged || !$subscription->starts_at ? 'needs_review' : 'paid',
            PaymentStatus::Pending => match (true) {
                $flagged, $payment->stripe_session_id === null && $this->createWindowClosed($payment),
                now()->getTimestamp() >= $payment->created_at->getTimestamp() + self::SESSION_LIFETIME => 'needs_review',
                $payment->stripe_session_id === null, $payment->stripe_payment_intent_id !== null => 'processing',
                default => 'awaiting_payment',
            },
            default => $flagged ? 'needs_review' : 'closed',
        };

        return [
            'subscription_id' => $subscription->id, 'subscription_status' => $subscription->status->value,
            'payment_id' => $payment?->id, 'payment_status' => $payment?->status->value,
            'amount' => $subscription->price, 'currency' => $subscription->currency,
            'starts_at' => $subscription->starts_at?->toISOString(), 'expires_at' => $subscription->expires_at?->toISOString(),
            'checkout_state' => $state,
        ];
    }

    private function locked(Request $request, Subscription $subscription, Closure $operation): mixed
    {
        $companyId = $this->tenant->requireCompanyId();

        return DB::transaction(function () use ($request, $subscription, $operation, $companyId) {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $actor = $company->users()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->is_active && $actor->role === UserRole::CompanyAdmin && !$actor->must_change_password
                && $this->permissions->hasPermission($actor, 'company.subscription.manage'), 403);
            abort_unless($this->credentials->matches($request, $actor), 401);
            abort_unless($company->status === CompanyStatus::Active, 403);

            $terms = $company->subscriptions()->where(fn ($query) => $query->whereKey($subscription->id)
                ->orWhere(fn ($active) => $active->where('status', SubscriptionStatus::Active)
                    ->whereNull('cancelled_at')->where('expires_at', '>', now())))
                ->orderBy('id')->lockForUpdate()->get();
            $term = $terms->find($subscription->id);
            abort_unless($term, 404);
            if ($term->status !== SubscriptionStatus::Pending || $term->activation_method !== ActivationMethod::Manual
                || $term->cancelled_at !== null || $term->starts_at !== null || $term->expires_at !== null || $term->activated_by !== null) {
                throw new Conflict('checkout_subscription_ineligible', 'Only an eligible pending subscription can use Checkout.');
            }
            if ($terms->count() > 1) {
                throw new Conflict('subscription_overlap', 'The company already has a current or scheduled subscription.');
            }

            return $operation($company, $term, $actor);
        }, 3);
    }

    private function reserve(Company $company, Subscription $term, User $actor, int $minor): Payment
    {
        $payments = $company->payments()->where(function ($query) use ($term) {
            $query->where('subscription_id', $term->id)
                ->orWhere(fn ($other) => $other->where('provider', PaymentProvider::Stripe)
                    ->where(fn ($unresolved) => $unresolved->where('status', PaymentStatus::Pending)
                        ->orWhere(fn ($paid) => $paid->where('status', PaymentStatus::Paid)
                            ->whereHas('subscription', fn ($subscription) => $subscription->whereNull('starts_at')))));
        })->orderBy('id')->lockForUpdate()->get();

        $pending = null;
        foreach ($payments as $payment) {
            if ($payment->subscription_id !== $term->id) {
                throw new Conflict('subscription_payment_conflict', 'Another Checkout attempt requires review.');
            }
            if ($payment->status === PaymentStatus::Paid) {
                throw new Conflict('checkout_already_paid', 'Payment has already been recorded for this subscription.');
            }
            if ($payment->provider === PaymentProvider::Stripe && $payment->status === PaymentStatus::Pending
                && $pending === null && $payment->currency === $term->currency
                && $this->toMinor($payment->amount) === $minor && $payment->paid_at === null
                && $payment->refunded_amount === '0.00') {
                $pending = $payment;
                continue;
            }
            if ($payment->provider !== PaymentProvider::Stripe
                || !in_array($payment->status, [PaymentStatus::Cancelled, PaymentStatus::Failed], true)
                || $payment->paid_at !== null || $payment->refunded_amount !== '0.00') {
                throw new Conflict('subscription_payment_conflict', 'Existing payment records require review.');
            }
        }

        if ($pending) {
            return $pending;
        }

        $payment = new Payment;
        $payment->forceFill([
            'company_id' => $company->id, 'subscription_id' => $term->id, 'provider' => PaymentProvider::Stripe,
            'status' => PaymentStatus::Pending, 'amount' => $term->price, 'currency' => $term->currency, 'recorded_by' => $actor->id,
        ])->save();

        return $payment;
    }

    private function link(Request $request, Subscription $subscription, Payment $attempt, Session $session, array $metadata, int $expires): ?array
    {
        $remote = array_intersect_key($session->metadata?->toArray() ?? [], $metadata);
        ksort($remote);
        ksort($metadata);
        $intent = $session->payment_intent;
        $intentId = $intent instanceof PaymentIntent ? $intent->id : $intent;
        if (!is_string($session->id) || !preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session->id)
            || ($attempt->stripe_session_id !== null && $attempt->stripe_session_id !== $session->id)
            || $session->livemode !== false || $session->mode !== 'payment' || $session->currency !== 'usd'
            || $session->amount_total !== $this->toMinor($attempt->amount) || $session->expires_at !== $expires
            || $session->client_reference_id !== (string) $attempt->id || $remote !== $metadata
            || !in_array($session->status, ['open', 'complete', 'expired'], true)
            || ($session->status === 'complete' && $session->payment_status === 'paid' && $intentId === null)
            || ($intentId !== null && (!is_string($intentId) || !preg_match('/\Api_[A-Za-z0-9]+\z/', $intentId)))) {
            throw new Conflict('checkout_reconciliation_required', 'The Checkout attempt requires review.');
        }

        $expired = $session->status === 'expired' && $session->payment_status === 'unpaid'
            && ($intent === null || ($intent instanceof PaymentIntent && $intent->status === 'canceled'
                && $intent->amount_received === 0));
        $open = $session->status === 'open' && $session->payment_status === 'unpaid' && $expires > now()->getTimestamp()
            && ($intent === null || ($intent instanceof PaymentIntent
                && in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)));
        if ($open && !$this->trustedCheckoutUrl($session->url)) {
            throw new Conflict('checkout_reconciliation_required', 'The Checkout attempt requires review.');
        }

        return $this->locked($request, $subscription, function (Company $company, Subscription $term) use ($attempt, $session, $intentId, $expired, $open) {
            $payment = $company->payments()->where('subscription_id', $term->id)->lockForUpdate()->findOrFail($attempt->id);
            if ($payment->status !== PaymentStatus::Pending || $payment->provider !== PaymentProvider::Stripe
                || $payment->amount !== $attempt->amount || $payment->currency !== $attempt->currency
                || $term->currency !== $attempt->currency || $this->minorUnits($term) !== $this->toMinor($attempt->amount)
                || ($payment->stripe_session_id !== null && $payment->stripe_session_id !== $session->id)
                || ($payment->stripe_payment_intent_id !== null && $payment->stripe_payment_intent_id !== $intentId)) {
                throw new Conflict('checkout_reconciliation_required', 'The Checkout attempt changed and requires review.');
            }

            $newlyLinked = $payment->stripe_session_id === null;
            $payment->forceFill(['stripe_session_id' => $session->id, 'stripe_payment_intent_id' => $intentId]);
            if ($expired) {
                $payment->status = PaymentStatus::Cancelled;
            }
            $payment->save();
            if ($expired) {
                return null;
            }
            if (!$open || $session->expires_at <= now()->getTimestamp()) {
                return [];
            }

            return ['status' => $newlyLinked ? 201 : 200, 'data' => [
                'subscription_id' => $term->id, 'payment_id' => $payment->id,
                'checkout_url' => $session->url, 'expires_at' => $payment->created_at->addSeconds(self::SESSION_LIFETIME)->toISOString(),
            ]];
        });
    }

    private function minorUnits(Subscription $term): int
    {
        $snapshot = $term->plan_snapshot;
        $price = $snapshot[$term->billing_cycle === BillingCycle::Annual ? 'annual_price' : 'monthly_price'] ?? null;
        if ((!is_string($price) && !is_int($price))
            || !preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', (string) $price)
            || !BigDecimal::of((string) $price)->isEqualTo($term->price)
            || ($snapshot['currency'] ?? null) !== $term->currency) {
            throw new Conflict('subscription_snapshot_invalid', 'The subscription pricing snapshot requires review.');
        }

        $minor = $this->toMinor($term->price);
        if ($term->currency !== 'USD' || $minor < 50 || $minor > 99999999) {
            $code = $term->currency !== 'USD' ? 'stripe_currency_unsupported' : 'stripe_amount_unsupported';
            throw ValidationException::withMessages(['subscription' => [$code]]);
        }

        return $minor;
    }

    private function toMinor(string $amount): int
    {
        return BigDecimal::of($amount)->multipliedBy(100)->toInt();
    }

    private function createWindowClosed(Payment $payment): bool
    {
        return now()->getTimestamp() >= $payment->created_at->getTimestamp() + self::CREATE_WINDOW;
    }

    private function trustedCheckoutUrl(mixed $url): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? null) === 'checkout.stripe.com'
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port']);
    }
}
