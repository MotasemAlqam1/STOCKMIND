<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\StrictJsonRequest;
use App\Services\EmployeeCapacity;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyMutation extends StrictJsonRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
        if ($this->routeIs('company.permissions.destroy')
            && !in_array($this->route('permission'), config('permissions.company'), true)) {
            throw ValidationException::withMessages(['permission' => 'The selected company permission is invalid.']);
        }

        $body = json_decode($this->getContent());
        foreach (['overrides', 'warehouse_ids'] as $field) {
            if (isset($body->{$field}) && !is_array($body->{$field})) {
                throw ValidationException::withMessages([$field => 'Send a JSON list.']);
            }
        }
    }

    public function rules(): array
    {
        $name = ['required', 'string', 'max:255'];
        $email = ['required', 'email', 'max:255'];
        $phone = ['nullable', 'string', 'max:255'];
        $role = ['required', Rule::in(EmployeeCapacity::roles())];

        return match ($this->route()->getName()) {
            'company.employees.store' => [
                'name' => $name, 'email' => [...$email, Rule::unique('users')], 'phone' => $phone, 'role' => $role,
                ...ChangePasswordRequest::newPasswordRules(),
            ],
            'company.employees.update' => [
                'name' => ['sometimes', ...$name], 'email' => ['sometimes', ...$email], 'phone' => $phone,
            ],
            'company.employees.role' => ['role' => $role],
            'company.employees.password' => ChangePasswordRequest::newPasswordRules(),
            'company.permissions.update' => [
                'overrides' => ['required', 'array', 'list', 'between:1,31'],
                'overrides.*' => ['required', 'array:permission,effect'],
                'overrides.*.permission' => ['required', 'string', 'distinct:strict', Rule::in(config('permissions.company'))],
                'overrides.*.effect' => ['required', Rule::in(['grant', 'revoke'])],
            ],
            'company.warehouses.update' => [
                'warehouse_ids' => ['present', 'array', 'list'],
                'warehouse_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct', function ($attribute, $value, $fail): void {
                    if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
                        $fail('The :attribute must contain a positive integer ID.');
                    }
                }],
            ],
            'company.settings.update' => [
                'name' => ['sometimes', ...$name], 'email' => ['sometimes', ...$email],
                'phone' => ['sometimes', ...$name], 'address' => $phone,
            ],
            'company.profile.update' => ['name' => ['sometimes', ...$name], 'phone' => $phone],
            default => [],
        };
    }

    public function after(): array
    {
        return [...parent::after(), function ($validator): void {
            if ($this->routeIs('company.employees.update', 'company.settings.update', 'company.profile.update')
                && array_intersect_key($this->all(), array_flip($this->allowedFields())) === []) {
                $validator->errors()->add('body', 'Send at least one supported field.');
            }
        }];
    }
}
