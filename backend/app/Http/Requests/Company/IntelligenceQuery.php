<?php

namespace App\Http\Requests\Company;

use Closure;
use Illuminate\Http\Request;

class IntelligenceQuery extends CompanyQuery
{
    public function rules(): array
    {
        $window = ['window_days' => ['sometimes', 'required', 'integer', 'between:7,180']];
        $id = ['sometimes', 'bail', 'required', 'string', function (string $field, string $value, Closure $fail): void {
            if (self::parseId($value) === false) {
                $fail('The :attribute must be a positive decimal identifier within range.');
            }
        }];

        return match ($this->route()->getName()) {
            'company.inventory-intelligence.overview' => [
                ...$window,
                'part_id' => $id,
                'page' => ['sometimes', 'required', 'integer', 'between:1,1000'],
                'per_page' => ['sometimes', 'required', 'integer', 'between:1,25'],
            ],
            'company.inventory-intelligence.demand' => $window,
            'company.inventory-intelligence.forecast' => [
                ...$window, 'horizon_days' => ['sometimes', 'required', 'integer', 'between:1,90'],
            ],
            'company.inventory-intelligence.recommendations' => [...$window, 'supplier_id' => $id],
            default => [],
        };
    }

    public static function pathId(Request $request, string $parameter): int
    {
        $id = self::parseId($request->route($parameter));
        abort_if($id === false, 404);

        return $id;
    }

    private static function parseId(string $value): int|false
    {
        if (!preg_match('/\A[0-9]+\z/', $value)) {
            return false;
        }

        return filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }
}
