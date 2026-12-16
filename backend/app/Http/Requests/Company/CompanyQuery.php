<?php

namespace App\Http\Requests\Company;

use App\Enums\{BillingCycle, PaymentProvider, PaymentStatus, SubscriptionStatus};
use App\Http\Requests\CalendarDateRange;
use App\Services\EmployeeCapacity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyQuery extends FormRequest
{
    public function rules(): array
    {
        $route = $this->route()->getName();
        $dates = CalendarDateRange::rules($this->query('from') !== null, $route === 'company.payments.index');
        $search = ['string', 'max:100'];
        $flag = [Rule::in(['0', '1'])];
        $locationFilters = ['search' => ['sometimes', 'required', 'string', 'min:2', 'max:100'], 'is_active' => $flag];

        [$filters, $sorts] = match ($route) {
            'company.employees.index' => [
                ['search' => $search, 'role' => [Rule::in(EmployeeCapacity::roles())], 'is_active' => $flag],
                ['id', 'name', 'email', 'created_at', 'is_active'],
            ],
            'company.warehouses.options' => [['search' => $search], ['name', 'id']],
            'company.operations.warehouses.index' => [$locationFilters, ['id', 'name', 'code', 'created_at', 'is_active']],
            'company.operations.floors.index' => [
                [...$locationFilters, 'floor_number' => ['integer', 'between:-32768,32767']],
                ['id', 'floor_number', 'name', 'created_at', 'is_active'],
            ],
            'company.operations.shelves.index' => [$locationFilters, ['id', 'code', 'created_at', 'is_active']],
            'company.operations.categories.index' => [$locationFilters, ['id', 'name', 'created_at', 'is_active']],
            'company.operations.parts.index' => [
                [...$locationFilters, 'category_id' => ['integer', 'min:1'],
                    'sku' => ['string', 'max:100'], 'barcode' => ['string', 'max:100'], 'oem_number' => ['string', 'max:100']],
                ['id', 'name', 'sku', 'manufacturer', 'created_at', 'is_active'],
            ],
            'company.operations.suppliers.index' => [$locationFilters, ['id', 'name', 'code', 'created_at', 'is_active']],
            'company.operations.supplier-parts.index', 'company.operations.supplier-parts.suppliers' => [
                $locationFilters, ['id', 'unit_cost', 'lead_time_days', 'minimum_order_quantity', 'created_at', 'is_active'],
            ],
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

    public function messages(): array
    {
        return CalendarDateRange::messages();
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
