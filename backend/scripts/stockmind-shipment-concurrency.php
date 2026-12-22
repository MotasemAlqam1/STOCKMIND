<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan, Shipment};
use App\Services\Company\Procurement\ProcurementRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/stockmind-operations-test-support.php';
require_once __DIR__.'/stockmind-concurrency-check.php';

try {
    $mode = $argv[1] ?? '--phase03';
    if (!in_array($mode, ['--phase03', '--phase04'], true)) {
        throw new InvalidArgumentException('Select --phase03 or --phase04.');
    }
    [, $proof] = companyTestBoot();
    operationsEmpty();
    echo json_encode(['isolation' => $proof], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Shipment contention preflight failed: '.get_class($error).PHP_EOL);
    exit(1);
}

$failed = false;
try {
    $plan = Plan::create(['name' => 'Disposable shipment contention', 'monthly_price' => '10.00', 'currency' => 'USD']);
    $password = bin2hex(random_bytes(24));
    $worker = __DIR__.'/stockmind-warehouse-contention-worker.php';
    $scenarios = $mode === '--phase04' ? ['confirmation-vs-opening-stock', 'confirmation-vs-permission-revocation']
        : ['duplicate-confirmation', 'competing-reservations', 'confirmation-vs-competing-inspection', 'confirmation-vs-inspection',
        'confirmation-vs-allocation', 'confirmation-vs-cancellation', 'confirmation-vs-shelf-deactivation',
        'confirmation-vs-part-deactivation', 'confirmation-vs-manual-receipt'];
    foreach ($scenarios as $scenario) {
        $company = companyTestCompany($scenario);
        $actor = operationsUser($company, UserRole::CompanyAdmin, $password);
        operationsSubscription($company, $plan, ['warehouse_limit' => 10, 'part_limit' => 100]);
        $warehouse = operationsWarehouse($company, 'RECEIVING');
        $floor = operationsFloor($company, $warehouse);
        $shelf = operationsShelf($company, $floor);
        $openingShelf = $scenario === 'confirmation-vs-opening-stock' ? operationsShelf($company, $floor, 'UNTOUCHED') : null;
        if ($scenario === 'confirmation-vs-permission-revocation') {
            $manager = operationsUser($company, UserRole::WarehouseManager, $password);
            DB::table('warehouse_users')->insert(['company_id' => $company->id, 'warehouse_id' => $warehouse,
                'user_id' => $manager->id, 'assigned_by' => $actor->id]);
        }
        $part = operationsPart($company, operationsCategory($company));
        $supplier = operationsSupplier($company, 'RECEIVING');
        [$order, $line] = operationsProcurement($company, $actor, $warehouse, $part, $supplier, 'ordered');
        $newDraft = fn (string $number) => DB::table('shipments')->insertGetId([
            'company_id' => $company->id, 'purchase_order_id' => $order, 'shipment_number' => $number,
            'status' => 'draft', 'arrived_at' => now(), 'received_by' => $actor->id,
        ]);
        $shipment = $newDraft('FIRST');
        $otherShipment = $newDraft('SECOND');
        if ($scenario !== 'competing-reservations') {
            $item = DB::table('shipment_items')->insertGetId(['company_id' => $company->id, 'shipment_id' => $shipment,
                'purchase_order_item_id' => $line, 'received_quantity' => 6]);
            DB::table('shipment_allocations')->insert(['company_id' => $company->id, 'shipment_item_id' => $item, 'shelf_id' => $shelf, 'quantity' => 6]);
        }
        $command = function (string $method, int $id, array $fields = []) use ($actor): array {
            $model = Shipment::query()->with('shipmentItems.shipmentAllocations')->findOrFail($id);

            return ['shipment.'.$method, $actor->id, ['id' => $id, 'data' => $fields + ['revision' => ProcurementRevision::shipment($model)]]];
        };
        $inspection = fn (int $id, int $quantity) => $command('inspect', $id, ['items' => [
            ['purchase_order_item_id' => (string) $line, 'received_quantity' => $quantity, 'rejected_quantity' => 0],
        ]]);
        $first = $scenario === 'competing-reservations' ? $inspection($shipment, 6) : $command('confirm', $shipment);
        if ($scenario === 'confirmation-vs-permission-revocation') {
            $first[1] = $manager->id;
        }
        $second = match ($scenario) {
            'duplicate-confirmation' => $first,
            'competing-reservations' => $inspection($otherShipment, 6),
            'confirmation-vs-competing-inspection' => $inspection($otherShipment, 5),
            'confirmation-vs-inspection' => $inspection($shipment, 7),
            'confirmation-vs-allocation' => $command('allocate', $shipment, ['allocations' => [
                ['shipment_item_id' => (string) $item, 'shelf_id' => (string) $shelf, 'quantity' => 5],
            ]]),
            'confirmation-vs-cancellation' => $command('cancel', $shipment),
            'confirmation-vs-shelf-deactivation' => ['shelf.deactivate', $actor->id,
                ['warehouse_id' => $warehouse, 'floor_id' => $floor, 'shelf_id' => $shelf]],
            'confirmation-vs-part-deactivation' => ['part.deactivate', $actor->id, ['part_id' => $part]],
            'confirmation-vs-opening-stock' => ['inventory.opening-stock', $actor->id, [
                'part_id' => $part, 'shelf_id' => $openingShelf, 'quantity' => 2, 'idempotency_key' => Str::uuid()->toString(),
            ]],
            'confirmation-vs-permission-revocation' => ['shipment.revoke-confirm', $actor->id, ['employee_id' => $manager->id]],
            default => ['inventory.receipt', $actor->id, ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 5,
                'notes' => 'Disposable manual receipt', 'idempotency_key' => Str::uuid()->toString()]],
        };
        $results = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id), [$first, $second], $worker);
        $outcomes = array_column($results, 'status');
        $codes = array_column(array_filter($results, fn ($result) => $result['status'] === 409), 'value');
        $status = DB::table('shipments')->where('id', $shipment)->value('status');
        $quantity = (int) DB::table('inventory')->where('company_id', $company->id)->sum('quantity');
        $movements = DB::table('stock_movements')->where('company_id', $company->id)->orderBy('id')->get();
        $accepted = (int) DB::table('purchase_order_items')->where('id', $line)->value('received_quantity');
        $orderStatus = DB::table('purchase_orders')->where('id', $order)->value('status');
        $totalMatchesOrder = $quantity === $accepted && $movements->count() === $movements->whereNotNull('shipment_allocation_id')->count();
        $confirmed = $scenario !== 'competing-reservations' && $outcomes[0] === 200;
        $valid = match ($scenario) {
            'duplicate-confirmation' => $outcomes === [200, 200] && count(array_unique(array_column($results, 'replayed'), SORT_REGULAR)) === 2,
            'competing-reservations' => in_array($outcomes, [[200, 409], [409, 200]], true)
                && $codes === ['shipment_receiving_limit_exceeded']
                && (int) DB::table('shipment_items')->where('company_id', $company->id)->sum('received_quantity') === 6,
            'confirmation-vs-competing-inspection' => $outcomes === [200, 409] && $codes === ['shipment_receiving_limit_exceeded'],
            'confirmation-vs-inspection', 'confirmation-vs-allocation', 'confirmation-vs-cancellation' =>
                ($outcomes === [200, 409] && $codes === ['shipment_status_conflict'])
                || ($outcomes === [409, 200] && $codes === [$scenario === 'confirmation-vs-cancellation' ? 'shipment_status_conflict' : 'procurement_revision_conflict']),
            'confirmation-vs-shelf-deactivation' => $outcomes === [200, 409]
                && in_array($codes, [['location_has_stock'], ['location_has_draft_shipments']], true)
                && (bool) DB::table('shelves')->where('id', $shelf)->value('is_active'),
            // Confirmation first creates stock; deactivation first sees the unfinished order.
            'confirmation-vs-part-deactivation' => $outcomes === [200, 409]
                && in_array($codes, [['part_has_stock'], ['part_has_open_purchase_orders']], true)
                && (bool) DB::table('parts')->where('id', $part)->value('is_active'),
            'confirmation-vs-manual-receipt' => $outcomes === [200, 201] && $quantity === 11 && $movements->count() === 2
                && $movements->first()->destination_quantity_before === 0
                && $movements->last()->destination_quantity_before === $movements->first()->destination_quantity_after
                && $movements->last()->destination_quantity_after === 11,
            'confirmation-vs-opening-stock' => ($outcomes === [200, 409] && $codes === ['inventory_opening_not_allowed'] && $totalMatchesOrder)
                || ($outcomes === [200, 201] && $quantity === 8 && $movements->count() === 2
                    && $movements->first()->movement_type === 'opening_balance' && $movements->first()->to_shelf_id === $openingShelf),
            'confirmation-vs-permission-revocation' => ($outcomes === [200, 200] || ($outcomes === [403, 200] && $results[0]['value'] === 'permission_denied'))
                && DB::table('user_permissions')->where('user_id', $manager->id)->where('permission', 'company.shipments.confirm')->value('effect') === 'revoke',
        };
        $linked = $movements->whereNotNull('shipment_allocation_id');
        echo json_encode(compact('scenario', 'outcomes', 'codes', 'status', 'orderStatus', 'accepted', 'quantity')
            + ['movements' => $movements->count(), 'linked' => $linked->count(),
                'replays' => array_column($results, 'replayed'), 'observed_lock_waits' => 2], JSON_THROW_ON_ERROR).PHP_EOL;
        check($valid && $accepted === ($confirmed ? 6 : 0) && $orderStatus === ($confirmed ? 'partially_received' : 'ordered')
            && $status === ($confirmed ? 'confirmed' : ($scenario === 'confirmation-vs-cancellation' ? 'cancelled' : 'draft'))
            && $linked->count() === ($confirmed ? 1 : 0)
            && (!$confirmed || $linked->first()->quantity === 6)
            && (in_array($scenario, ['confirmation-vs-manual-receipt', 'confirmation-vs-opening-stock'], true) || $totalMatchesOrder),
            'Shipment contention invariant failed for '.$scenario.'.');
    }
} catch (Throwable $error) {
    $failed = true;
    fwrite(STDERR, ($error instanceof RuntimeException && get_class($error) === RuntimeException::class
        ? $error->getMessage() : 'Shipment contention failed: '.get_class($error)).PHP_EOL);
} finally {
    operationsCleanup();
    echo 'Verified disposable shipment contention fixtures removed.'.PHP_EOL;
}
exit($failed ? 1 : 0);
