<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

abstract class StrictJsonRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $body = $this->getContent();
        if ($this->query() !== [] || ($body !== '' && (!$this->isJson() || !(json_decode($body) instanceof \stdClass)))) {
            throw ValidationException::withMessages(['body' => 'Send a JSON object without query parameters.']);
        }
    }

    public function after(): array
    {
        return [function ($validator): void {
            foreach (array_diff(array_keys($this->all()), $this->allowedFields()) as $field) {
                $validator->errors()->add($field, 'This field is not supported.');
            }
        }];
    }

    protected function allowedFields(): array
    {
        return array_filter(array_keys($this->rules()), fn (string $key) => !str_contains($key, '.'));
    }
}
