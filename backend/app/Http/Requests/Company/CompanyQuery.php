<?php

namespace App\Http\Requests\Company;

use App\Enums\{BillingCycle, PaymentProvider, PaymentStatus, SubscriptionStatus};
use App\Services\EmployeeCapacity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyQuery extends FormRequest
{
    public function rules(): array
    {
        $dates = ['from' => ['date_format:Y-m-d'], 'to' => ['date_format:Y-m-d']];
        if ($this->query('from') !== null) {
            $dates['to'][] = 'after_or_equal:from';
        }
        $search = ['string', 'max:100'];
        $flag = [Rule::in(['0', '1'])];

        [$filters, $sorts] = match ($this->route()->getName()) {
            'company.employees.index' => [
                ['search' => $search, 'role' => [Rule::in(EmployeeCapacity::roles())], 'is_active' => $flag],
                ['id', 'name', 'email', 'created_at', 'is_active'],
            ],
            'company.warehouses.options' => [['search' => $search], ['name', 'id']],
            'company.subscriptions.index' => [
                [...$dates, 'status' => [Rule::enum(SubscriptionStatus::class)], 'billing_cycle' => [Rule::enum(BillingCycle::class)]],
                ['id', 'created_at', 'expires_at', 'status'],
            ],
            'company.payments.index' => [
                [...$dates, 'subscription_id' => ['integer', 'min:1'], 'provider' => [Rule::enum(PaymentProvider::class)],
                    'status' => [Rule::enum(PaymentStatus::class)], 'currency' => ['regex:/\A[A-Z]{3}\z/']],
                ['id', 'created_at', 'paid_at', 'status'],
            ],
            'company.notifications.index' => [['read' => $flag, 'type' => ['sometimes', 'required', 'string', 'max:100']], ['id', 'created_at']],
            default => [[], []],
        };

        return $sorts === [] ? [] : [
            ...$filters, 'page' => ['integer', 'between:1,1000000'], 'per_page' => ['integer', 'between:1,100'],
            'sort' => [Rule::in($sorts)], 'direction' => [Rule::in(['asc', 'desc'])],
        ];
    }

    public function validationData(): array
    {
        return $this->query();
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->getContent() !== '') {
                $validator->errors()->add('body', 'GET requests do not accept a body.');
            }
            foreach (array_diff(array_keys($this->query()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This query parameter is not supported.');
            }
        }];
    }
}
