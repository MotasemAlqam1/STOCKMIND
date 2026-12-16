<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Validator;

class WarehouseCatalogMutation extends StrictJsonRequest
{
    public function rules(): array
    {
        $name = ['required', 'string', 'max:255'];
        $code = ['required', 'string', 'max:64'];
        $description = ['nullable', 'string', 'max:5000'];
        $optionalText = ['nullable', 'string', 'max:255'];
        $identifierText = ['nullable', 'string', 'max:100'];
        $year = ['nullable', 'integer:strict', 'between:1,9999'];
        $terms = [
            'unit_cost' => ['required', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,3})?\z/', 'not_regex:/\A0+(?:\.0+)?\z/'],
            'lead_time_days' => ['integer:strict', 'between:0,4294967295'],
            'minimum_order_quantity' => ['integer:strict', 'between:1,4294967295'],
        ];

        $rules = match ($this->route()->getName()) {
            'company.operations.warehouses.store', 'company.operations.warehouses.update' => [
                'name' => $name, 'code' => $code, 'address' => $name, 'description' => $description,
            ],
            'company.operations.floors.store', 'company.operations.floors.update' => [
                'name' => $name,
                'floor_number' => ['required', 'integer:strict', 'between:-32768,32767'],
            ],
            'company.operations.shelves.store', 'company.operations.shelves.update' => [
                'code' => $code, 'description' => $description,
            ],
            'company.operations.categories.store', 'company.operations.categories.update' => [
                'name' => $name, 'description' => $description,
            ],
            'company.operations.parts.store', 'company.operations.parts.update' => [
                'category_id' => ['required', 'integer:strict', 'min:1'], 'name' => $name,
                'name_ar' => $optionalText,
                'oem_number' => $identifierText, 'barcode' => $identifierText, 'manufacturer' => $optionalText,
                'vehicle_make' => $optionalText, 'vehicle_model' => $optionalText,
                'year_from' => $year, 'year_to' => $year, 'description' => $description,
            ],
            'company.operations.suppliers.store', 'company.operations.suppliers.update' => [
                'name' => $name, 'code' => $code, 'phone' => $name, 'contact_person' => $optionalText,
                'email' => ['nullable', 'string', 'email', 'max:255'], 'address' => $optionalText, 'notes' => $description,
            ],
            'company.operations.supplier-parts.store' => ['part_id' => ['required', 'integer:strict', 'min:1'], ...$terms],
            'company.operations.supplier-parts.update' => $terms,
            default => [],
        };

        return $this->routeIs('*.update')
            ? array_map(fn (array $field) => ['sometimes', ...$field], $rules)
            : $rules;
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->routeIs('*.update') && $this->all() === []) {
                $validator->errors()->add('body', 'Provide at least one field to update.');
            }
        }];
    }
}
