<?php

namespace App\Services\Platform;

use App\Enums\{CompanyStatus, SubscriptionStatus, UserRole};
use App\Http\Resources\Platform\{CompanyResource, PaymentResource, SubscriptionResource};
use App\Models\{Company, Payment, Plan, Subscription, User};
use App\Services\CompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class DashboardService
{
    public function __construct(
        private readonly CompanyAccess $companies,
        private readonly PaymentSummary $payments,
    ) {}

    public function data(array $filters): array
    {
        $today = CarbonImmutable::today();
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to'])->endOfDay() : $today->endOfDay();
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'])->startOfDay() : $to->startOfMonth()->subMonths(5);

        if ($from > $to || $to >= $from->startOfMonth()->addMonths(24)) {
            throw ValidationException::withMessages(['to' => 'Select an ordered range spanning at most 24 calendar months.']);
        }

        $now = now();
        $healthy = $this->companies->healthySubscriptions($now);
        $expiring = (clone $healthy)->where('expires_at', '<=', $now->copy()->addDays(30));
        $companyStatuses = $this->counts(Company::query(), 'status', array_column(CompanyStatus::cases(), 'value'));
        $subscriptionStatuses = $this->counts(Subscription::query(), 'status', array_column(SubscriptionStatus::cases(), 'value'));
        $planFlags = $this->counts(Plan::query(), 'is_active', [0, 1]);
        $companyUsers = User::query()->whereNotNull('company_id')->whereIn('role', [
            UserRole::CompanyAdmin->value, UserRole::WarehouseManager->value, UserRole::WarehouseEmployee->value, UserRole::PurchasingOfficer->value,
        ]);
        $userFlags = $this->counts(clone $companyUsers, 'is_active', [0, 1]);
        $administrators = (clone $companyUsers)->where('role', UserRole::CompanyAdmin->value)->count();
        $paymentStatuses = $this->counts(Payment::query(), 'status', ['paid', 'pending', 'failed', 'refunded', 'partially_refunded', 'cancelled']);

        $registrations = Company::query()->whereBetween('created_at', [$from, $to])
            ->selectRaw('SUBSTR(created_at, 1, 7) AS month, COUNT(*) AS total')->groupByRaw('SUBSTR(created_at, 1, 7)')
            ->pluck('total', 'month');
        $monthlyPayments = collect($this->payments->byCurrency(Payment::query()->whereBetween('paid_at', [$from, $to]), true))
            ->keyBy(fn (array $row) => $row['month'].'|'.$row['currency']);
        $currencies = $monthlyPayments->pluck('currency')->merge(['USD', 'JOD'])->unique()->sort()->values();
        $registrationSeries = $paymentSeries = [];
        for ($month = $from->startOfMonth(); $month <= $to; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $registrationSeries[] = ['month' => $key, 'count' => (int) ($registrations[$key] ?? 0)];
            foreach ($currencies as $currency) {
                $paymentSeries[] = $monthlyPayments[$key.'|'.$currency] ?? [
                    'month' => $key, 'currency' => $currency, 'gross' => '0.00', 'refunded' => '0.00', 'net' => '0.00',
                ];
            }
        }
        $byPlan = Subscription::query()->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->select('plans.id as plan_id', 'plans.name')->selectRaw('COUNT(*) AS total')
            ->groupBy('plans.id', 'plans.name')->orderBy('plans.id')->toBase()->get()
            ->map(fn ($row) => ['plan_id' => (int) $row->plan_id, 'name' => $row->name, 'count' => (int) $row->total]);

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'timezone' => config('app.timezone')],
            'companies' => ['total' => Company::query()->count(), ...$companyStatuses],
            'users' => ['total' => array_sum($userFlags), 'active' => $userFlags[1], 'inactive' => $userFlags[0],
                'administrators' => $administrators, 'employees' => array_sum($userFlags) - $administrators,
                'platform_administrators' => User::query()->whereNull('company_id')->where('role', UserRole::SuperAdmin->value)->count()],
            'plans' => ['total' => array_sum($planFlags), 'active' => $planFlags[1], 'inactive' => $planFlags[0]],
            'subscriptions' => ['total' => Subscription::query()->count(), 'active' => $healthy->count(),
                'pending' => $subscriptionStatuses['pending'], 'cancelled' => $subscriptionStatuses['cancelled'],
                'expired' => $subscriptionStatuses['expired'] + Subscription::query()->where('status', 'active')
                    ->whereNull('cancelled_at')->where('expires_at', '<=', $now)->count(), 'expiring_within_30_days' => $expiring->count()],
            'payments' => ['total' => Payment::query()->count(), 'successful' => Payment::query()
                    ->whereIn('status', PaymentSummary::COLLECTED)->whereNotNull('paid_at')->count(),
                'pending' => $paymentStatuses['pending'], 'failed' => $paymentStatuses['failed'],
                'refunded' => $paymentStatuses['refunded'] + $paymentStatuses['partially_refunded'],
                'by_currency' => $this->payments->byCurrency(Payment::query())],
            'charts' => ['company_registrations' => $registrationSeries, 'company_status' => $companyStatuses,
                'subscription_status' => $subscriptionStatuses, 'subscriptions_by_plan' => $byPlan,
                'monthly_collections' => $paymentSeries],
            'recent' => [
                'companies' => CompanyResource::collection(Company::query()->latest()->orderByDesc('id')->limit(5)->get()),
                'pending_companies' => CompanyResource::collection(Company::query()->where('status', 'pending')->latest()->orderByDesc('id')->limit(5)->get()),
                'payments' => PaymentResource::collection(Payment::query()->with('company:id,name,status')->latest()->orderByDesc('id')->limit(5)->get()),
                'upcoming_expirations' => SubscriptionResource::collection($expiring->select('subscriptions.*')
                    ->selectRaw('1 AS operational_window')->with('company:id,name,status')->orderBy('expires_at')->orderBy('id')->limit(5)->get()),
            ],
        ];
    }

    private function counts(Builder $query, string $column, array $known): array
    {
        return array_replace(array_fill_keys($known, 0), $query->whereIn($column, $known)->select($column)
            ->selectRaw('COUNT(*) AS total')->groupBy($column)->toBase()->pluck('total', $column)
            ->map(fn ($total) => (int) $total)->all());
    }
}
