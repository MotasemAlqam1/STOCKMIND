<?php

namespace App\Services\Platform;

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, PaymentProvider, PaymentStatus, SubscriptionStatus};
use App\Models\{Company, Payment, Plan, Subscription, User};
use App\Support\Platform\Conflict;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    private const SNAPSHOT = ['name', 'monthly_price', 'annual_price', 'currency', 'warehouse_limit',
        'employee_limit', 'part_limit', 'has_forecasting', 'has_ai_chatbot'];

    public function __construct(private readonly NotificationService $notifications) {}

    public function create(User $actor, int $companyId, int $planId, BillingCycle $cycle): Subscription
    {
        Gate::forUser($actor)->authorize('platform.subscriptions.manage');

        return DB::transaction(function () use ($companyId, $planId, $cycle) {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);

            return $this->pending($company, $planId, $cycle);
        }, 3);
    }

    public function activate(User $actor, string $id, bool $confirmed): Subscription
    {
        return $this->withLockedSubscription($actor, $id, function (Company $company, Subscription $subscription) use ($actor, $confirmed) {
            $start = now()->startOfSecond();
            $this->requireActiveCompany($company);
            if ($subscription->status !== SubscriptionStatus::Pending || $subscription->activation_method !== ActivationMethod::Manual
                || $subscription->cancelled_at !== null || $subscription->starts_at !== null || $subscription->expires_at !== null
                || $subscription->activated_by !== null) {
                throw new Conflict('subscription_activation_invalid', 'Only an unactivated manual subscription can be activated.');
            }
            $this->requireNoOverlap($company, $start);
            if (!$confirmed) {
                throw ValidationException::withMessages(['payment_confirmed' => 'Confirm manual payment collection.']);
            }
            $this->requireValidSnapshot($subscription);

            $payment = $this->confirmedPayment($subscription);
            $subscription->forceFill([
                'status' => SubscriptionStatus::Active, 'starts_at' => $start,
                'expires_at' => $this->expiration($start, $subscription->billing_cycle),
                'activated_by' => $actor->id,
            ])->save();

            if ($subscription->price !== '0.00') {
                $payment->forceFill([
                    'company_id' => $company->id, 'subscription_id' => $subscription->id,
                    'amount' => $subscription->price, 'currency' => $subscription->currency,
                    'provider' => PaymentProvider::Manual, 'status' => PaymentStatus::Paid,
                    'paid_at' => $start, 'recorded_by' => $actor->id,
                ])->save();
            }

            $this->notify($company, $subscription, 'activated');

            return $subscription;
        });
    }

    private function requireValidSnapshot(Subscription $subscription): void
    {
        $snapshot = $subscription->plan_snapshot;
        $price = $snapshot[$subscription->billing_cycle === BillingCycle::Annual ? 'annual_price' : 'monthly_price'] ?? null;
        if (!is_scalar($price) || !preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/D', (string) $price)
            || !BigDecimal::of((string) $price)->isEqualTo($subscription->price)
            || ($snapshot['currency'] ?? null) !== $subscription->currency) {
            throw new Conflict('subscription_snapshot_invalid', 'The subscription pricing snapshot requires review.');
        }
    }

    public function cancel(User $actor, string $id): Subscription
    {
        return $this->withLockedSubscription($actor, $id, function (Company $company, Subscription $subscription) {
            if (!in_array($subscription->status, [SubscriptionStatus::Pending, SubscriptionStatus::Active], true)
                || $subscription->cancelled_at !== null
                || ($subscription->status === SubscriptionStatus::Active && $subscription->expires_at?->lte(now()))) {
                throw new Conflict('subscription_cancellation_invalid', 'The subscription cannot be cancelled.');
            }
            if ($subscription->status === SubscriptionStatus::Pending && $subscription->payments()
                ->where('provider', PaymentProvider::Stripe)->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Paid])
                ->orderBy('id')->lockForUpdate()->first(['id'])) {
                throw new Conflict('subscription_payment_conflict', 'The Stripe payment attempt requires resolution before cancellation.');
            }
            $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->notify($company, $subscription, 'cancelled');

            return $subscription;
        });
    }

    public function renew(User $actor, string $id, int $planId, BillingCycle $cycle): Subscription
    {
        return $this->withLockedSubscription($actor, $id, function (Company $company, Subscription $subscription) use ($planId, $cycle) {
            if (!in_array($subscription->status, [SubscriptionStatus::Expired, SubscriptionStatus::Active], true)
                || $subscription->cancelled_at !== null || !$subscription->expires_at?->lte(now())) {
                throw new Conflict('subscription_renewal_invalid', 'Only an expired subscription can be renewed.');
            }
            $this->requireNoOverlap($company, now());

            return $this->pending($company, $planId, $cycle);
        });
    }

    public function expiration(CarbonInterface $start, BillingCycle $cycle): CarbonInterface
    {
        return match ($cycle) {
            BillingCycle::Monthly => $start->copy()->addMonthNoOverflow(),
            BillingCycle::Annual => $start->copy()->addYearNoOverflow(),
        };
    }

    private function withLockedSubscription(User $actor, string $id, callable $operation): Subscription
    {
        Gate::forUser($actor)->authorize('platform.subscriptions.manage');

        return DB::transaction(function () use ($id, $operation) {
            $companyId = Subscription::query()->findOrFail($id, ['company_id'])->company_id;
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $subscription = $company->subscriptions()->lockForUpdate()->findOrFail($id);

            return $operation($company, $subscription);
        }, 3);
    }

    private function pending(Company $company, int $planId, BillingCycle $cycle): Subscription
    {
        $this->requireActiveCompany($company);
        if ($company->subscriptions()->where('status', SubscriptionStatus::Pending->value)->lockForUpdate()->first(['id'])) {
            throw new Conflict('subscription_pending_exists', 'The company already has a pending subscription.');
        }

        $plan = Plan::query()->lockForUpdate()->findOrFail($planId);
        if (!$plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'The selected plan is inactive.']);
        }
        $price = $cycle === BillingCycle::Annual ? $plan->annual_price : $plan->monthly_price;
        if ($price === null) {
            throw ValidationException::withMessages(['billing_cycle' => 'Annual pricing is not available for this plan.']);
        }

        $subscription = new Subscription;
        $subscription->forceFill([
            'company_id' => $company->id, 'plan_id' => $plan->id, 'price' => $price,
            'currency' => $plan->currency, 'billing_cycle' => $cycle, 'status' => SubscriptionStatus::Pending,
            'activation_method' => ActivationMethod::Manual, 'plan_snapshot' => $plan->only(self::SNAPSHOT),
        ])->save();

        return $subscription;
    }

    private function requireActiveCompany(Company $company): void
    {
        if ($company->status !== CompanyStatus::Active) {
            throw new Conflict('company_inactive', 'An active company is required.');
        }
    }

    private function requireNoOverlap(Company $company, CarbonInterface $start): void
    {
        // Locking reads see the latest committed rows even if a previous lookup opened a repeatable-read snapshot.
        if ($company->subscriptions()->where('status', SubscriptionStatus::Active->value)
            ->whereNull('cancelled_at')->where('expires_at', '>', $start)->lockForUpdate()->first(['id'])) {
            throw new Conflict('subscription_overlap', 'The company already has a current or scheduled active subscription.');
        }
    }

    private function confirmedPayment(Subscription $subscription): Payment
    {
        $payments = $subscription->payments()->lockForUpdate();
        $unsafe = (clone $payments)->where(function ($query) {
            $query->where('provider', PaymentProvider::Stripe->value)
                ->orWhereNotNull('stripe_session_id')->orWhereNotNull('stripe_payment_intent_id')
                ->orWhereHas('paymentEvents')
                ->orWhereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value, PaymentStatus::PartiallyRefunded->value]);
        })->first(['id']);
        $pending = $payments->where('status', PaymentStatus::Pending->value)->limit(2)->get();
        $payment = $pending->first() ?? new Payment;

        if ($unsafe || $pending->count() > 1 || ($payment->exists && (
            $payment->provider !== PaymentProvider::Manual || $payment->amount !== $subscription->price
            || $payment->currency !== $subscription->currency || $payment->paid_at !== null
            || $payment->refunded_amount !== '0.00' || $subscription->price === '0.00'
        ))) {
            throw new Conflict('subscription_payment_conflict', 'Existing payment records require financial review.');
        }

        return $payment;
    }

    private function notify(Company $company, Subscription $subscription, string $action): void
    {
        $this->notifications->companyAdmins($company, "subscription.{$action}", "Subscription {$action}",
            "Your subscription was {$action}.", "subscription:{$subscription->id}:{$action}", ['subscription_id' => $subscription->id]);
    }
}
