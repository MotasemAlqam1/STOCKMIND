<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan, PurchaseOrder};
use App\Services\Company\Procurement\ProcurementRevision;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/stockmind-operations-test-support.php';
require_once __DIR__.'/stockmind-concurrency-check.php';

try {
    [, $proof] = companyTestBoot();
    operationsEmpty();
    echo json_encode(['isolation' => $proof], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Purchase order contention preflight failed: '.get_class($error).PHP_EOL);
    exit(1);
}

$failed = false;
try {
    $plan = Plan::create(['name' => 'Disposable purchase order contention', 'monthly_price' => '10.00', 'currency' => 'USD']);
    $password = bin2hex(random_bytes(24));
    $worker = __DIR__.'/stockmind-warehouse-contention-worker.php';
    foreach (['approval-vs-approval', 'approval-vs-edit', 'approval-vs-cancellation', 'approval-vs-supplier-deactivation',
        'approval-vs-part-deactivation', 'create-vs-supplier-deactivation', 'create-vs-part-deactivation'] as $scenario) {
        $company = companyTestCompany($scenario);
        $actor = operationsUser($company, UserRole::CompanyAdmin, $password);
        $second = operationsUser($company, UserRole::CompanyAdmin, $password);
        operationsSubscription($company, $plan, ['warehouse_limit' => 10, 'part_limit' => 100]);
        $warehouse = operationsWarehouse($company, 'PO');
        $part = operationsPart($company, operationsCategory($company));
        $supplier = operationsSupplier($company, 'PO');
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'supplier_id' => $supplier, 'part_id' => $part, 'unit_cost' => '17.015']);

        $removeSupplier = ['supplier.deactivate', $second->id, ['supplier_id' => $supplier]];
        $removePart = ['part.deactivate', $second->id, ['part_id' => $part]];
        if (str_starts_with($scenario, 'create-')) {
            $first = ['purchase-order.create', $actor->id, [
                'warehouse_id' => (string) $warehouse, 'supplier_id' => (string) $supplier, 'order_number' => 'CREATE-RACE',
                'items' => [['part_id' => (string) $part, 'ordered_quantity' => 10]],
            ]];
        } else {
            [$id] = operationsProcurement($company, $actor, $warehouse, $part, $supplier, 'pending_approval');
            $order = PurchaseOrder::query()->with('purchaseOrderItems')->findOrFail($id);
            $revision = ProcurementRevision::order($order, $order->purchaseOrderItems);
            $first = ['purchase-order.approve', $actor->id, ['id' => $id, 'data' => ['revision' => $revision]]];
        }
        $other = match ($scenario) {
            'approval-vs-approval' => [$first[0], $second->id, $first[2]],
            'approval-vs-edit' => ['purchase-order.update', $second->id, ['id' => $id, 'data' => ['revision' => $revision, 'notes' => 'Concurrent edit']]],
            'approval-vs-cancellation' => ['purchase-order.cancel', $second->id,
                ['id' => $id, 'data' => ['revision' => $revision, 'cancellation_reason' => 'Concurrent cancellation']]],
            'approval-vs-supplier-deactivation', 'create-vs-supplier-deactivation' => $removeSupplier,
            default => $removePart,
        };
        $orders = PurchaseOrder::query()->where('company_id', $company->id);
        $results = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id), [$first, $other], $worker);
        $outcomes = array_column($results, 'status');
        $codes = array_column(array_filter($results, fn ($result) => $result['status'] === 409), 'value');
        $supplierActive = (bool) DB::table('suppliers')->where('id', $supplier)->value('is_active');
        $partActive = (bool) DB::table('parts')->where('id', $part)->value('is_active');
        $stored = $orders->with('purchaseOrderItems')->first();
        $valid = match ($scenario) {
            'approval-vs-approval' => ($outcomes === [200, 409] || $outcomes === [409, 200])
                && $codes === ['purchase_order_status_conflict']
                && $stored?->approved_by === ($outcomes[0] === 200 ? $actor->id : $second->id)
                && $stored->getRawOriginal('status') === 'approved',
            'approval-vs-edit' => $outcomes === [200, 409] && $codes === ['purchase_order_status_conflict']
                && $stored?->getRawOriginal('status') === 'approved' && $stored->notes === null,
            'approval-vs-cancellation' => ($outcomes === [200, 409] && $codes === ['procurement_revision_conflict']
                && $stored?->getRawOriginal('status') === 'approved' && $stored->cancellation_reason === null)
                || ($outcomes === [409, 200] && $codes === ['purchase_order_status_conflict']
                    && $stored?->getRawOriginal('status') === 'cancelled' && $stored->approved_by === null
                    && $stored->cancellation_reason === 'Concurrent cancellation'),
            'approval-vs-supplier-deactivation' => $outcomes === [200, 409] && $codes === ['supplier_has_open_purchase_orders']
                && $supplierActive && $stored?->getRawOriginal('status') === 'approved',
            'approval-vs-part-deactivation' => $outcomes === [200, 409] && $codes === ['part_has_open_purchase_orders']
                && $partActive && $stored?->getRawOriginal('status') === 'approved',
            'create-vs-supplier-deactivation' => ($outcomes === [201, 409] && $codes === ['supplier_has_open_purchase_orders'] && $supplierActive)
                || ($outcomes === [409, 200] && $codes === ['supplier_inactive'] && !$supplierActive),
            'create-vs-part-deactivation' => ($outcomes === [201, 409] && $codes === ['part_has_open_purchase_orders'] && $partActive)
                || ($outcomes === [409, 200] && $codes === ['part_inactive'] && !$partActive),
        };
        $expectedStatus = str_starts_with($scenario, 'create-') ? ($outcomes[0] === 201 ? 'draft' : null) : $stored?->getRawOriginal('status');
        check($valid && $stored?->getRawOriginal('status') === $expectedStatus && $orders->count() === ($stored ? 1 : 0)
            && !DB::table('inventory')->where('company_id', $company->id)->exists()
            && !DB::table('stock_movements')->where('company_id', $company->id)->exists()
            && (!$stored || ($stored->purchaseOrderItems->count() === 1
                && $stored->purchaseOrderItems->first()->unit_cost === '17.015'
                && $stored->purchaseOrderItems->first()->ordered_quantity === 10
                && $stored->purchaseOrderItems->first()->received_quantity === 0
                && ($stored->getRawOriginal('status') !== 'approved' || ($stored->approved_at && $stored->approved_by)))),
            'PO contention invariant failed for '.$scenario.'.');
        echo json_encode(compact('scenario', 'outcomes', 'codes', 'supplierActive', 'partActive', 'expectedStatus')
            + ['observed_lock_waits' => 2], JSON_THROW_ON_ERROR).PHP_EOL;
    }
} catch (Throwable $error) {
    $failed = true;
    fwrite(STDERR, ($error instanceof RuntimeException && get_class($error) === RuntimeException::class
        ? $error->getMessage() : 'PO contention check failed: '.get_class($error)).PHP_EOL);
} finally {
    operationsCleanup();
    echo 'Verified disposable purchase order contention fixtures removed.'.PHP_EOL;
}
exit($failed ? 1 : 0);
