<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\StrictJsonRequest;

class ChangePasswordRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return self::changeRules();
    }

    public static function changeRules(): array
    {
        $rules = self::newPasswordRules();
        $rules['password'][] = 'different:current_password';
        $rules['current_password'] = self::formatRules();

        return $rules;
    }

    public static function newPasswordRules(): array
    {
        return [
            'password' => [...self::formatRules(), 'confirmed', 'min:12'],
            'password_confirmation' => self::formatRules(),
        ];
    }

    private static function formatRules(): array
    {
        return ['bail', 'required', 'string', function ($attribute, $value, $fail): void {
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail('Passwords must be at most 72 bytes and cannot contain null bytes.');
            }
        }];
    }
}
