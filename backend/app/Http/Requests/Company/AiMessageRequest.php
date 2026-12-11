<?php

namespace App\Http\Requests\Company;

use App\Enums\AiIntent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AiMessageRequest extends FormRequest
{
    private const FIELDS = ['conversation_key', 'locale', 'intent', 'args', 'question'];

    public function rules(): array
    {
        $intent = AiIntent::tryFrom(is_string($this->input('intent')) ? $this->input('intent') : '');
        $subject = $intent?->subject() ?? 'part_id';
        $keys = ['warehouse_id', $subject];
        $optional = match ($intent) {
            AiIntent::Demand => ['window_days' => 'between:7,90'],
            AiIntent::Forecast => ['window_days' => 'between:7,90', 'horizon_days' => 'between:1,30'],
            default => [],
        };
        $rules = [
            'conversation_key' => ['sometimes', 'required', 'uuid'],
            'locale' => ['required', Rule::in(['en', 'ar'])],
            'intent' => ['required', Rule::enum(AiIntent::class)],
            'args' => ['required', 'array:'.implode(',', [...$keys, ...array_keys($optional)])],
            'question' => ['required', 'string', 'max:500'],
        ];
        foreach ($keys as $key) {
            $rules['args.'.$key] = ['required', 'integer:strict', 'between:1,9007199254740991'];
        }
        foreach ($optional as $key => $range) {
            $rules['args.'.$key] = ['sometimes', 'required', 'integer:strict', $range];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (!$this->isJson() || strlen($this->getContent()) > 8192 || $this->query->count() > 0
                || array_diff(array_keys($this->json()->all()), self::FIELDS)) {
                $validator->errors()->add('request', 'Send only the supported JSON fields.');
            }
            $question = $this->input('question');
            if (is_string($question)) {
                // Prevent common secret formats from being stored or sent to the provider.
                $normalized = strtr($question, array_combine(
                    preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789'),
                ));
                if (preg_match('/(?:\b(?:sk[-_]|rk_(?:test|live)_|whsec_|eyJ[A-Za-z0-9_-]+\.)[A-Za-z0-9_-]{8,}|\b(?:\d[ -]?){13,19}\b|-----BEGIN [A-Z ]*PRIVATE KEY-----)/i', $normalized)) {
                    $validator->errors()->add('question', 'Remove credentials and payment details before submitting.');
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('question'))) {
            $this->merge(['question' => trim(preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $this->input('question')) ?? '')]);
        }
        if (is_string($this->input('conversation_key'))) {
            $this->merge(['conversation_key' => strtolower($this->input('conversation_key'))]);
        }
    }
}
