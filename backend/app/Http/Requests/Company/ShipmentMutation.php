<?php

namespace App\Http\Requests\Company;

use App\Http\Requests\StrictJsonRequest;
use App\Services\Company\Inventory\InventoryCommand;
use Illuminate\Validation\Validator;

class ShipmentMutation extends StrictJsonRequest
{
    public function rules(): array
    {
        $revision = ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'];
        $quantity = ['required', 'integer:strict', 'between:1,'.InventoryCommand::MAX_QUANTITY];
        $notes = ['nullable', 'string', 'max:2000'];
        $id = ProcurementQuery::idRules();

        return match ($this->route()->getActionMethod()) {
            'store' => ['purchase_order_id' => $id, 'shipment_number' => ['required', 'string', ProcurementQuery::NUMBER], 'notes' => $notes],
            'update' => ['revision' => $revision, 'notes' => ['present', ...$notes]],
            'inspect' => [
                'revision' => $revision, 'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
                'items.*' => ['array:purchase_order_item_id,received_quantity,rejected_quantity,rejection_reason'],
                'items.*.purchase_order_item_id' => [...$id, 'distinct:strict'],
                'items.*.received_quantity' => $quantity,
                'items.*.rejected_quantity' => ['required', 'integer:strict', 'between:0,'.InventoryCommand::MAX_QUANTITY],
                'items.*.rejection_reason' => $notes,
            ],
            'allocate' => [
                'revision' => $revision, 'allocations' => ['present', 'array', 'list', 'max:400'],
                'allocations.*' => ['array:shipment_item_id,shelf_id,quantity'],
                'allocations.*.shipment_item_id' => $id, 'allocations.*.shelf_id' => $id,
                'allocations.*.quantity' => $quantity,
            ],
            default => ['revision' => $revision],
        };
    }

    public function validationData(): array
    {
        $input = parent::validationData();
        if (is_string($input['shipment_number'] ?? null)) {
            $input['shipment_number'] = strtoupper(trim($input['shipment_number']));
        }
        if (is_string($input['notes'] ?? null)) {
            $input['notes'] = self::note($input['notes']);
        }
        if (is_array($input['items'] ?? null)) {
            foreach ($input['items'] as &$row) {
                if (is_array($row) && is_string($row['rejection_reason'] ?? null)) {
                    $row['rejection_reason'] = self::note($row['rejection_reason']);
                }
            }
        }

        return $input;
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $data = $validator->getData();
            $json = json_decode($this->getContent());
            foreach (['items', 'allocations'] as $field) {
                if (isset($data[$field]) && !is_array($json->{$field} ?? null)) {
                    $validator->errors()->add($field, 'Send a JSON list.');
                }
            }
            foreach ($data['items'] ?? [] as $i => $line) {
                if ($line['rejected_quantity'] > $line['received_quantity']) {
                    $validator->errors()->add("items.$i.rejected_quantity", 'Rejected quantity cannot exceed received quantity.');
                }
                if ($line['rejected_quantity'] > 0 && !isset($line['rejection_reason'])) {
                    $validator->errors()->add("items.$i.rejection_reason", 'A rejection reason is required.');
                }
            }
            $pairs = $counts = [];
            foreach ($data['allocations'] ?? [] as $i => $allocation) {
                $item = $allocation['shipment_item_id'];
                $pair = $item.':'.$allocation['shelf_id'];
                $counts[$item] = ($counts[$item] ?? 0) + 1;
                if (isset($pairs[$pair]) || $counts[$item] > 20) {
                    $validator->errors()->add("allocations.$i.shelf_id", 'Use at most 20 distinct shelves per item.');
                }
                $pairs[$pair] = true;
            }
        }];
    }

    private static function note(string $value): ?string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));

        return $value === '' ? null : $value;
    }
}
