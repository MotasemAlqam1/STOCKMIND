<?php

namespace App\Http\Requests\Company;

use App\Enums\MovementType;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class InventoryQuery extends CompanyQuery
{
    public function rules(): array
    {
        $id = ['sometimes', 'bail', 'required', 'string', function (string $field, string $value, Closure $fail): void {
            if (!self::validId($value)) {
                $fail('The :attribute must be a positive decimal identifier within range.');
            }
        }];

        $location = array_fill_keys(['warehouse_id', 'shelf_id', 'part_id'], $id);
        $balance = [...$location, 'include_zero' => [Rule::in(['0', '1'])]];
        $date = ['sometimes', 'required', 'date_format:Y-m-d\TH:i:s\Z'];

        return match ($this->route()->getName()) {
            'company.inventory.index' => [...$balance, ...$this->pagination(['id', 'quantity', 'updated_at'])],
            'company.inventory.summary' => $balance,
            'company.inventory.movements.index' => [
                ...$location,
                'movement_type' => [Rule::enum(MovementType::class)],
                'since' => $date,
                'until' => $date,
                ...$this->pagination(['id', 'occurred_at']),
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $since = $this->query('since');
            $until = $this->query('until');
            if (is_string($since) && is_string($until) && !$validator->errors()->hasAny(['since', 'until'])
                && strcmp($since, $until) >= 0) {
                $validator->errors()->add('until', 'The until timestamp must be later than since.');
            }
        }];
    }

    public function detailId(string $parameter): int
    {
        $id = $this->route($parameter);
        abort_unless(is_string($id) && self::validId($id), 404);

        return (int) $id;
    }

    private static function validId(string $value): bool
    {
        if (!preg_match('/\A[0-9]+\z/', $value)) {
            return false;
        }
        $value = ltrim($value, '0');
        $max = (string) PHP_INT_MAX;

        return $value !== '' && (strlen($value) < strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) <= 0));
    }

    private function pagination(array $sorts): array
    {
        return [
            'page' => ['integer', 'between:1,1000000'],
            'per_page' => ['integer', 'between:1,100'],
            'sort' => [Rule::in($sorts)],
            'direction' => [Rule::in(['asc', 'desc'])],
        ];
    }
}
