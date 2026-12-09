<?php

namespace App\Http\Requests\Company;

use App\Enums\{PurchaseOrderStatus, ShipmentStatus};
use Closure;
use Illuminate\Validation\Rule;

class ProcurementQuery extends CompanyQuery
{
    public const NUMBER = 'regex:/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/';

    public function rules(): array
    {
        $pagination = ['page' => ['integer', 'between:1,1000000'], 'per_page' => ['integer', 'between:1,100']];
        $order = ['sometimes', ...self::idRules()];
        if ($this->routeIs('company.purchasing.shipments.orderOptions')) {
            return [...$pagination, 'purchase_order_id' => $order];
        }
        if ($this->routeIs('company.purchasing.shipments.index')) {
            return [
                ...$pagination, 'purchase_order_id' => $order, 'status' => [Rule::enum(ShipmentStatus::class)],
                'shipment_number' => ['sometimes', 'required', 'string', self::NUMBER],
                'search' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
                'sort' => [Rule::in(['id', 'status', 'arrived_at'])], 'direction' => [Rule::in(['asc', 'desc'])],
            ];
        }
        if (!$this->routeIs('company.purchasing.orders.index')) {
            return [];
        }

        return [
            'status' => [Rule::enum(PurchaseOrderStatus::class)],
            'warehouse_id' => ['sometimes', ...self::idRules()],
            'supplier_id' => ['sometimes', ...self::idRules()],
            'order_number' => ['sometimes', 'required', 'string', self::NUMBER],
            'search' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'page' => ['integer', 'between:1,1000000'],
            'per_page' => ['integer', 'between:1,100'],
            'sort' => [Rule::in(['id', 'status', 'created_at', 'expected_delivery_date'])],
            'direction' => [Rule::in(['asc', 'desc'])],
        ];
    }

    public function validationData(): array
    {
        $filters = parent::validationData();
        foreach (['order_number', 'shipment_number', 'search'] as $field) {
            if (is_string($filters[$field] ?? null)) {
                $filters[$field] = strtoupper(trim($filters[$field]));
            }
        }

        return $filters;
    }

    public static function idRules(): array
    {
        return ['bail', 'required', 'string', function (string $field, string $id, Closure $fail): void {
            if (!self::validId($id)) {
                $fail('The :attribute must be a canonical positive decimal identifier within range.');
            }
        }];
    }

    public static function orderId(mixed $id): int
    {
        $normalized = is_string($id) ? ltrim($id, '0') : '';
        abort_unless(self::validId($normalized), 404);

        return (int) $normalized;
    }

    private static function validId(string $id): bool
    {
        $max = (string) PHP_INT_MAX;

        return preg_match('/\A[1-9][0-9]*\z/', $id)
            && (strlen($id) < strlen($max) || (strlen($id) === strlen($max) && strcmp($id, $max) <= 0));
    }
}
