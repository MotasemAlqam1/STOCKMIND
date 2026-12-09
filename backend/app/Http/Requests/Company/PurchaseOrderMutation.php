<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\StrictJsonRequest;
use App\Services\Company\Inventory\InventoryCommand;
use Illuminate\Validation\Validator;

class PurchaseOrderMutation extends StrictJsonRequest
{
    public function rules(): array
    {
        $revision = ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'];
        $text = ['string', 'max:2000'];
        $editable = [
            'supplier_id' => ProcurementQuery::idRules(),
            'warehouse_id' => ProcurementQuery::idRules(),
            'expected_delivery_date' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'notes' => ['nullable', ...$text],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
        ];
        $lines = [
            'items.*' => ['required', 'array:part_id,ordered_quantity'],
            'items.*.part_id' => [...ProcurementQuery::idRules(), 'distinct:strict'],
            'items.*.ordered_quantity' => ['required', 'integer:strict', 'between:1,'.InventoryCommand::MAX_QUANTITY],
        ];

        return match ($this->route()->getActionMethod()) {
            'store' => ['order_number' => ['required', 'string', ProcurementQuery::NUMBER], ...$editable, ...$lines],
            'update' => ['revision' => $revision, ...array_map(fn ($rules) => ['sometimes', ...$rules], $editable), ...$lines],
            'reject' => ['revision' => $revision, 'rejection_reason' => ['required', ...$text]],
            'cancel' => ['revision' => $revision, 'cancellation_reason' => ['required', ...$text]],
            default => ['revision' => $revision],
        };
    }

    public function validationData(): array
    {
        $input = parent::validationData();
        foreach (['notes', 'rejection_reason', 'cancellation_reason'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $normalized = trim(str_replace(["\r\n", "\r"], "\n", $input[$field]));
                $input[$field] = $normalized === '' ? null : $normalized;
            }
        }
        if (is_string($input['order_number'] ?? null)) {
            $input['order_number'] = strtoupper(trim($input['order_number']));
        }

        return $input;
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($this->routeIs('*.update') && array_diff(array_keys($this->all()), ['revision']) === []) {
                $validator->errors()->add('body', 'Provide at least one field to update.');
            }
            if ($this->has('items') && !is_array(json_decode($this->getContent())->items ?? null)) {
                $validator->errors()->add('items', 'Send items as a JSON list.');
            }
        }];
    }
}
