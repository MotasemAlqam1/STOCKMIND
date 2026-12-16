<?php

namespace App\Http\Requests\Platform;

use App\Enums\{ActivationMethod, BillingCycle, CompanyStatus, PaymentProvider, PaymentStatus, SubscriptionStatus, UserRole};
use App\Http\Requests\CalendarDateRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlatformQuery extends FormRequest
{
    public const CURRENCIES = ['USD', 'JOD'];

    public function rules(): array
    {
        if ($this->route()->named('platform.companies.show')) {
            return ['administrators_page' => ['integer', 'min:1', 'max:1000000']];
        }
        $id = ['integer', 'min:1'];
        $search = ['string', 'max:100'];
        $section = explode('.', $this->route()->getName())[1];
        $dates = CalendarDateRange::rules($this->has('from'), in_array($section, ['dashboard', 'companies', 'payments'], true));
        $flags = ['boolean'];

        [$filters, $sorts] = match ($section) {
            'dashboard' => [$dates, []],
            'companies' => [[...$dates, 'search' => $search, 'status' => [Rule::enum(CompanyStatus::class)],
                'plan_id' => $id, 'subscription_status' => [Rule::enum(SubscriptionStatus::class)]], ['id', 'name', 'created_at', 'status']],
            'users' => [['search' => $search, 'role' => [Rule::enum(UserRole::class)],
                'company_id' => $id, 'is_active' => $flags], ['id', 'name', 'email', 'created_at', 'is_active']],
            'plans' => [['search' => $search, 'is_active' => $flags, 'currency' => [Rule::in(self::CURRENCIES)]],
                ['id', 'name', 'monthly_price', 'created_at', 'is_active']],
            'subscriptions' => [[...$dates, 'search' => $search, 'status' => [Rule::enum(SubscriptionStatus::class)],
                'company_id' => $id, 'plan_id' => $id, 'billing_cycle' => [Rule::enum(BillingCycle::class)],
                'activation_method' => [Rule::enum(ActivationMethod::class)]], ['id', 'created_at', 'expires_at', 'status', 'price']],
            'payments' => [[...$dates, 'company_id' => $id, 'subscription_id' => $id, 'provider' => [Rule::enum(PaymentProvider::class)],
                'status' => [Rule::enum(PaymentStatus::class)], 'currency' => [Rule::in(self::CURRENCIES)]],
                ['id', 'created_at', 'paid_at', 'amount', 'status']],
            'notifications' => [['read' => $flags, 'type' => ['string', 'max:100']], ['id', 'created_at']],
        };

        if ($sorts === []) {
            return $filters;
        }

        return [...$filters, 'page' => ['integer', 'min:1', 'max:1000000'], 'per_page' => ['integer', 'between:1,100'],
            'sort' => [Rule::in($sorts)], 'direction' => [Rule::in(['asc', 'desc'])]];
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function messages(): array
    {
        return CalendarDateRange::messages();
    }

    public function after(): array
    {
        return [function ($validator): void {
            foreach (array_diff(array_keys($this->query()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This query parameter is not supported.');
            }
        }];
    }
}
