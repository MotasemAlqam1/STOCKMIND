<?php

namespace App\Http\Requests\Company;

use App\Enums\IssueReason;
use App\Http\Requests\StrictJsonRequest;
use App\Services\Company\Inventory\InventoryCommand;
use Illuminate\Validation\Rule;

class InventoryMutation extends StrictJsonRequest
{
    public function rules(): array
    {
        $id = ['required', 'integer:strict', 'min:1'];
        $notes = ['string', 'max:2000'];
        $operation = match ($this->route()->getName()) {
            'company.inventory.receipts' => ['shelf_id' => $id, 'notes' => ['required', ...$notes]],
            'company.inventory.issues' => [
                'shelf_id' => $id, 'issue_reason' => ['required', Rule::enum(IssueReason::class)],
                'notes' => ['required_if:issue_reason,other', 'nullable', ...$notes],
            ],
            'company.inventory.transfers' => [
                'from_shelf_id' => $id, 'to_shelf_id' => [...$id, 'different:from_shelf_id'],
                'notes' => ['nullable', ...$notes],
            ],
            'company.inventory.adjustments' => [
                'shelf_id' => $id, 'direction' => ['required', Rule::in(['in', 'out'])], 'notes' => ['required', ...$notes],
            ],
            default => ['shelf_id' => $id, 'notes' => ['nullable', ...$notes]],
        };

        return [
            'idempotency_key' => ['required', 'string', 'uuid:4'],
            'part_id' => $id,
            'quantity' => ['required', 'integer:strict', 'between:1,'.InventoryCommand::MAX_QUANTITY],
            ...$operation,
        ];
    }

    public function validationData(): array
    {
        $input = parent::validationData();
        $keys = $this->headers->all('Idempotency-Key');
        $input['idempotency_key'] = count($keys) === 1 ? strtolower($keys[0]) : null;
        if (is_string($input['notes'] ?? null)) {
            $input['notes'] = trim(str_replace(["\r\n", "\r"], "\n", $input['notes']));
            $input['notes'] = $input['notes'] === '' ? null : $input['notes'];
        }

        return $input;
    }

    protected function allowedFields(): array
    {
        return array_diff(parent::allowedFields(), ['idempotency_key']);
    }
}
