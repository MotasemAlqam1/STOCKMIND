<?php

namespace App\Services\Company\Procurement;

use App\Enums\{PurchaseOrderStatus as Status, ShipmentStatus, UserRole};
use App\Models\{Category, Company, Part, PurchaseOrder, PurchaseOrderItem, Supplier, SupplierPart, User, Warehouse};
use App\Services\Company\Inventory\InventoryCommand;
use App\Services\Company\OperationalWrite;
use App\Services\WarehouseAccessService;
use App\Support\Platform\Conflict;
use App\Support\UniqueKey;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    private const VIEW = 'company.purchase_orders.view';
    private const CREATE = 'company.purchase_orders.create';
    private const MANAGE = 'company.purchase_orders.manage';
    private const APPROVE = 'company.purchase_orders.approve';
    private const EDITABLE_HEADER = ['supplier_id', 'warehouse_id', 'expected_delivery_date', 'notes'];

    public function __construct(
        private readonly OperationalWrite $writer,
        private readonly ProcurementReadService $reads,
        private readonly ReceivingQuantities $receiving,
        private readonly WarehouseAccessService $warehouses,
    ) {}

    public function create(Request $request, array $input): PurchaseOrder
    {
        try {
            return $this->writer->runForOperations($request, [UserRole::CompanyAdmin, UserRole::PurchasingOfficer], [self::VIEW, self::CREATE],
                function (Company $company, User $actor) use ($input): PurchaseOrder {
                    $this->lockWarehouses($actor, [(int) $input['warehouse_id']]);
                    $terms = $this->eligibleTerms($actor, (int) $input['supplier_id'], $input['items']);
                    $this->requirePricingCurrency($company->currency, $company->currency);
                    if (PurchaseOrder::query()->forTenant()->whereRaw('UPPER(TRIM(order_number)) = ?', [$input['order_number']])
                        ->lockForUpdate()->first(['id'])) {
                        $this->duplicateNumber();
                    }

                    $order = (new PurchaseOrder)->forceFill([
                        ...Arr::only($input, self::EDITABLE_HEADER), 'company_id' => $company->id,
                        'order_number' => $input['order_number'], 'currency' => $company->currency, 'created_by' => $actor->id,
                    ]);
                    $order->save();
                    $this->saveDraftItems($order, $input['items'], new Collection, $terms, true);

                    return $this->reads->detail($actor, $order->refresh());
                });
        } catch (UniqueConstraintViolationException $error) {
            if (UniqueKey::matches($error, 'purchase_orders_company_id_order_number_unique', 'purchase_orders.company_id, purchase_orders.order_number')) {
                $this->duplicateNumber();
            }

            throw $error;
        }
    }

    public function update(Request $request, int $id, array $input): PurchaseOrder
    {
        return $this->existing($request, $id, $input['revision'], self::MANAGE, [Status::Draft],
            function (Company $company, User $actor, PurchaseOrder $order, Collection $current, Collection $shipments) use ($input): void {
                $this->requirePreReceivingOrder($current, $shipments);
                $supplier = (int) ($input['supplier_id'] ?? $order->supplier_id);
                $warehouse = (int) ($input['warehouse_id'] ?? $order->warehouse_id);
                $replacePrices = $supplier !== $order->supplier_id;
                $lines = $input['items'] ?? $this->orderedLines($current);

                $this->lockWarehouses($actor, [$order->warehouse_id, $warehouse]);
                $terms = $this->eligibleTerms($actor, $supplier, $lines);
                if ($replacePrices || array_diff(array_column($lines, 'part_id'), $current->pluck('part_id')->all())) {
                    $this->requirePricingCurrency($company->currency, $order->currency);
                }
                $order->forceFill(Arr::only($input, self::EDITABLE_HEADER))->save();
                if (isset($input['items']) || $replacePrices) {
                    $this->saveDraftItems($order, $lines, $current, $terms, $replacePrices);
                    $order->touch();
                }
            });
    }

    public function transition(Request $request, int $id, Status $target, array $input): PurchaseOrder
    {
        [$permission, $from] = match ($target) {
            Status::PendingApproval => [self::CREATE, [Status::Draft]],
            Status::Approved, Status::Rejected => [self::APPROVE, [Status::PendingApproval]],
            Status::Ordered => [self::MANAGE, [Status::Approved]],
            Status::Cancelled => [self::MANAGE, array_map(Status::from(...), ReceivingQuantities::openOrderStates())],
            default => throw new \InvalidArgumentException('Unsupported purchase order transition.'),
        };

        return $this->existing($request, $id, $input['revision'], $permission, $from,
            function (Company $company, User $actor, PurchaseOrder $order, Collection $items, Collection $shipments) use ($target, $input): void {
                $this->lockWarehouses($actor, [$order->warehouse_id]);
                if ($target === Status::Cancelled) {
                    if ($shipments->contains(fn ($shipment) => !in_array($shipment->getRawOriginal('status'),
                        [ShipmentStatus::Confirmed->value, ShipmentStatus::Cancelled->value], true))) {
                        throw new Conflict('purchase_order_has_unfinished_shipments', 'Resolve unfinished shipments before cancelling this order.');
                    }
                } else {
                    $this->requirePreReceivingOrder($items, $shipments);
                }
                if ($target === Status::PendingApproval) {
                    abort_unless($actor->role === UserRole::CompanyAdmin || $order->created_by === $actor->id, 403);
                }
                if (in_array($target, [Status::PendingApproval, Status::Approved], true)) {
                    $this->eligibleTerms($actor, $order->supplier_id, $this->orderedLines($items));
                }
                if ($target === Status::Ordered) {
                    if ($order->approved_by === null || $order->approved_at === null || $order->ordered_at !== null) {
                        throw new Conflict('procurement_integrity_conflict', 'The stored purchase order approval is inconsistent.');
                    }
                    $this->requireActiveParts($actor, $items->pluck('part_id')->all());
                    $this->activeSupplier($order->supplier_id);
                }
                $changes = match ($target) {
                    Status::Approved => ['approved_by' => $actor->id, 'approved_at' => now()],
                    Status::Rejected => ['rejection_reason' => $input['rejection_reason']],
                    Status::Ordered => ['ordered_at' => now()],
                    Status::Cancelled => ['cancellation_reason' => $input['cancellation_reason']],
                    default => [],
                };
                $order->forceFill(['status' => $target, ...$changes])->save();
            });
    }

    private function existing(Request $request, int $id, string $revision, string $permission, array $from, Closure $operation): PurchaseOrder
    {
        $roles = $permission === self::APPROVE ? [UserRole::CompanyAdmin] : [UserRole::CompanyAdmin, UserRole::PurchasingOfficer];

        return $this->writer->runForOperations($request, $roles, [self::VIEW, $permission],
            function (Company $company, User $actor) use ($id, $revision, $from, $operation): PurchaseOrder {
                $order = $this->reads->visibleOrders($actor)->lockForUpdate()->findOrFail($id);
                $status = Status::tryFrom($order->getRawOriginal('status'));
                if ($status === null) {
                    throw new Conflict('procurement_integrity_conflict', 'The stored purchase order status is invalid.');
                }
                if (!in_array($status, $from, true)) {
                    throw new Conflict('purchase_order_status_conflict', 'The action is unavailable in the current order state.');
                }
                $items = $order->purchaseOrderItems()->forTenant()->orderBy('id')->lockForUpdate()->get();
                if (!hash_equals(ProcurementRevision::order($order, $items), $revision)) {
                    throw new Conflict('procurement_revision_conflict', 'The purchase order changed. Review the current order first.');
                }
                $shipments = $this->receiving->lockShipments($order);
                $this->receiving->assertCounters($order, $items);
                $operation($company, $actor, $order, $items, $shipments);

                return $this->reads->detail($actor, $order->refresh());
            });
    }

    private function eligibleTerms(User $actor, int $supplierId, array $lines): Collection
    {
        foreach ($lines as $line) {
            $quantity = $line['ordered_quantity'];
            if (!is_int($quantity) || $quantity < 1 || $quantity > InventoryCommand::MAX_QUANTITY) {
                throw ValidationException::withMessages(['items' => 'Order quantities must be positive integers within range.']);
            }
        }
        $ids = array_map('intval', array_column($lines, 'part_id'));
        $this->requireActiveParts($actor, $ids);
        $this->activeSupplier($supplierId);
        $terms = SupplierPart::query()->forTenant()->where('supplier_id', $supplierId)->whereIn('part_id', $ids)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('part_id');
        foreach ($lines as $line) {
            $term = $terms->get((int) $line['part_id']);
            if (!$term?->is_active) {
                throw new Conflict('supplier_part_ineligible', 'An active supplier-part relationship is required for every line.');
            }
            if ($term->minimum_order_quantity < 1) {
                throw new Conflict('procurement_integrity_conflict', 'A stored supplier minimum is invalid.');
            }
            if ($line['ordered_quantity'] < $term->minimum_order_quantity) {
                throw new Conflict('purchase_minimum_not_met', 'The order quantity is below the supplier minimum.');
            }
        }

        return $terms;
    }

    private function requireActiveParts(User $actor, array $ids): void
    {
        $parts = Part::query()->forTenant()->whereKey($ids);
        $categories = Category::query()->forTenant()->whereIn('id', (clone $parts)->select('category_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $parts = $parts->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($parts->count() === count($ids), 404);
        foreach ($parts as $part) {
            $category = $categories->get($part->category_id);
            abort_unless($category, 404);
            abort_if($actor->role !== UserRole::CompanyAdmin && (!$category->is_active || !$part->is_active), 404);
            if (!$category->is_active) {
                throw new Conflict('category_inactive', 'An active part category is required.');
            }
            if (!$part->is_active) {
                throw new Conflict('part_inactive', 'An active part is required.');
            }
        }
    }

    private function activeSupplier(int $id): void
    {
        if (!Supplier::query()->forTenant()->lockForUpdate()->findOrFail($id)->is_active) {
            throw new Conflict('supplier_inactive', 'An active supplier is required.');
        }
    }

    private function lockWarehouses(User $actor, array $ids): void
    {
        $ids = array_unique($ids);
        $warehouses = Warehouse::query()->forTenant()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        abort_unless($warehouses->count() === count($ids), 404);
        foreach ($warehouses as $warehouse) {
            $this->warehouses->authorizeAccess($actor, $warehouse);
        }
    }

    private function saveDraftItems(PurchaseOrder $order, array $lines, Collection $current, Collection $terms, bool $replacePrices): void
    {
        usort($lines, fn (array $left, array $right) => (int) $left['part_id'] <=> (int) $right['part_id']);
        $current = $current->keyBy('part_id');
        foreach ($lines as $line) {
            $part = (int) $line['part_id'];
            $item = $current->pull($part);
            $cost = $replacePrices || !$item
                ? PurchaseOrderAmounts::unitCost($terms->get($part)->getRawOriginal('unit_cost'), positive: true)
                : PurchaseOrderAmounts::unitCost($item->getRawOriginal('unit_cost'));
            $item ??= (new PurchaseOrderItem)->forceFill(['company_id' => $order->company_id, 'purchase_order_id' => $order->id, 'part_id' => $part]);
            $item->forceFill(['ordered_quantity' => $line['ordered_quantity'], 'unit_cost' => $cost])->save();
        }
        foreach ($current as $removed) {
            $removed->delete();
        }
    }

    private function orderedLines(Collection $items): array
    {
        return $items->map(fn ($item) => ['part_id' => (string) $item->part_id, 'ordered_quantity' => $item->ordered_quantity])->all();
    }

    private function requirePreReceivingOrder(Collection $items, Collection $shipments): void
    {
        if ($items->isEmpty() || $items->count() > 100 || $shipments->isNotEmpty()
            || $items->contains(fn ($item) => $item->received_quantity !== 0)) {
            throw new Conflict('procurement_integrity_conflict', 'The order has inconsistent lines or receiving history.');
        }
    }

    private function requirePricingCurrency(string $current, string $snapshot): void
    {
        if ($current !== $snapshot || !preg_match('/\A[A-Z]{3}\z/', $current)) {
            throw new Conflict('purchase_currency_conflict', 'The company currency is incompatible with this order.');
        }
    }

    private function duplicateNumber(): never
    {
        throw new Conflict('purchase_order_number_exists', 'This purchase order number already exists.');
    }
}
