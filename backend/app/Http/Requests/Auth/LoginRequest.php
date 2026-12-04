<?php
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;
class LoginRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) $this->merge(['email' => strtolower(trim($this->input('email')))]);
    }
    public function rules(): array
    {
        return ['email' => ['required','string','email','max:255'], 'password' => ['bail','required','string', function ($attribute, $value, $fail) { if (strlen($value) > 72 || str_contains($value, "\0")) $fail('Invalid password format.'); }]];
    }
}
