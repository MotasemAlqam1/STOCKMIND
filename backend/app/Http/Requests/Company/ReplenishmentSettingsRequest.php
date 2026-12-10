<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\StrictJsonRequest;
use App\Services\Company\Inventory\InventoryCommand;
use Illuminate\Validation\Validator;

class ReplenishmentSettingsRequest extends StrictJsonRequest
{
    public function validationData(): array
    {
        return json_decode($this->getContent(), true) ?? [];
    }

    public function rules(): array
    {
        $stock = ['required', 'integer:strict', 'between:0,'.InventoryCommand::MAX_QUANTITY];
        $window = ['required', 'integer:strict', 'between:7,180'];

        return [
            'minimum_stock' => $stock,
            'safety_stock' => $stock,
            'demand_window_days' => $window,
            'dead_stock_days' => $window,
            'target_coverage_days' => ['required', 'integer:strict', 'between:1,90'],
            'preferred_supplier_id' => ['present', 'nullable', 'integer:strict', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $supplier = $validator->getData()['preferred_supplier_id'] ?? null;
            if ($supplier !== null && !is_int($supplier) && !$validator->errors()->has('preferred_supplier_id')) {
                $validator->errors()->add('preferred_supplier_id', 'Use a positive integer or explicit null.');
            }
        }];
    }
}
