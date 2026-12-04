<?php

namespace App\Http\Requests\Platform;

use App\Enums\BillingCycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformMutation extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $body = $this->getContent();
        $decoded = $body === '' ? null : json_decode($body);
        if ($this->query() !== [] || ($this->getContent() !== '' &&
            (!$this->isJson() || (!($decoded instanceof \stdClass) && $decoded !== [])))) {
            throw ValidationException::withMessages(['body' => 'Send a JSON object without query parameters.']);
        }
    }

    public function rules(): array
    {
        $money = ['regex:/\A\d{1,10}(?:\.\d{1,2})?\z/D'];
        $limit = ['nullable', 'integer', 'min:1', 'max:4294967295'];
        $subscription = [
            'plan_id' => ['required', 'integer', 'min:1', Rule::exists('plans', 'id')],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
        ];
        $passwordFormat = function ($attribute, $value, $fail): void {
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail('Passwords must be at most 72 bytes and cannot contain null bytes.');
            }
        };

        return match ($this->route()->getName()) {
            'platform.companies.reject' => ['reason' => ['required', 'string', 'max:2000']],
            'platform.companies.suspend' => ['reason' => ['nullable', 'string', 'max:2000']],
            'platform.plans.store', 'platform.plans.update' => [
                'name' => ['required', 'string', 'max:255', Rule::unique('plans')->ignore($this->route('plan'))],
                'description' => ['nullable', 'string', 'max:10000'],
                'monthly_price' => ['required', ...$money],
                'annual_price' => ['nullable', ...$money],
                'currency' => ['required', Rule::in(PlatformQuery::CURRENCIES)],
                'warehouse_limit' => $limit, 'employee_limit' => $limit, 'part_limit' => $limit,
                'has_forecasting' => ['boolean'], 'has_ai_chatbot' => ['boolean'],
            ],
            'platform.subscriptions.store' => [
                ...$subscription, 'company_id' => ['required', 'integer', 'min:1', Rule::exists('companies', 'id')],
            ],
            'platform.subscriptions.renew' => $subscription,
            'platform.subscriptions.activate' => ['payment_confirmed' => ['required', 'accepted']],
            'platform.profile.update' => ['name' => ['sometimes', 'required', 'string', 'max:255'], 'phone' => ['sometimes', 'nullable', 'string', 'max:255']],
            'platform.profile.password' => [
                'current_password' => ['bail', 'required', 'string', $passwordFormat],
                'password' => ['bail', 'required', 'string', 'confirmed', 'min:12', 'different:current_password', $passwordFormat],
                'password_confirmation' => ['bail', 'required', 'string', $passwordFormat],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [function ($validator): void {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This field is not supported.');
            }
        }];
    }
}
