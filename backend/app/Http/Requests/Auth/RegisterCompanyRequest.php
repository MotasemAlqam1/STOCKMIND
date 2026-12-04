<?php
namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class RegisterCompanyRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    protected function prepareForValidation(): void
    {
        foreach (['company','admin'] as $key) {
            $data = $this->input($key);
            if (is_array($data) && is_string($data['email'] ?? null)) {
                $data['email'] = strtolower(trim($data['email']));
                $this->merge([$key => $data]);
            }
        }
    }
    public function rules(): array
    {
        return [
            'company' => ['required','array:name,email,phone,address'],
            'company.name' => ['required','string','max:255'],
            'company.email' => ['required','email','max:255'],
            'company.phone' => ['required','string','max:255'],
            'company.address' => ['nullable','string','max:255'],
            'admin' => ['required','array:name,email,phone,password,password_confirmation'],
            'admin.name' => ['required','string','max:255'],
            'admin.email' => ['required','email','max:255',Rule::unique('users','email')],
            'admin.phone' => ['nullable','string','max:255'],
            'admin.password' => ['bail','required','string','confirmed','min:12',function ($attribute,$value,$fail) { if (strlen($value)>72 || str_contains($value,"\0")) $fail('Password must not exceed 72 bytes or contain null bytes.'); }],
            'admin.password_confirmation' => ['required','string'],
            'role' => ['prohibited'], 'company_id' => ['prohibited'], 'status' => ['prohibited'], 'is_active' => ['prohibited'], 'approved_by' => ['prohibited'],
        ];
    }
}
