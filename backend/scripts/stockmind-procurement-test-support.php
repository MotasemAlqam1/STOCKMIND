<?php

use App\Models\{Company, User};
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

require_once __DIR__.'/stockmind-operations-test-support.php';

const PROCUREMENT_LEDGER_TRIGGER = 'stockmind_procurement_fixture_failure';
const PROCUREMENT_HISTORY = ['inventory', 'stock_movements', 'purchase_orders', 'purchase_order_items',
    'shipments', 'shipment_items', 'shipment_allocations'];

function procurementFixtures(string $password): array
{
    $fixtures = operationsFixtures($password);
    $actor = User::query()->where('email', $fixtures['admin_email'])->firstOrFail();
    $company = Company::query()->findOrFail($actor->company_id);
    $tails = [];
    foreach (PROCUREMENT_HISTORY as $table) {
        $tails[$table] = (int) DB::table($table)->max('id');
    }
    $supplier = operationsSupplier($company, 'PROCUREMENT');
    $inactiveSupplier = operationsSupplier($company, 'PROCUREMENT-INACTIVE');
    DB::table('suppliers')->where('id', $inactiveSupplier)->update(['is_active' => false]);
    $main = operationsPart($company, $fixtures['base_category'], 'Procurement HTTP part');
    $rollback = operationsPart($company, $fixtures['base_category'], 'Procurement rollback part');
    foreach ([$main, $rollback, $fixtures['inactive_part']] as $part) {
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'supplier_id' => $supplier, 'part_id' => $part,
            'unit_cost' => '19.450', 'minimum_order_quantity' => 2]);
    }
    $inactive = operationsShelf($company, $fixtures['assigned_floor'], 'PROCUREMENT-INACTIVE', false);
    $unused = operationsShelf($company, $fixtures['assigned_floor'], 'PROCUREMENT-UNUSED');

    $result = [...$fixtures, 'procurement_supplier' => $supplier, 'inactive_supplier' => $inactiveSupplier, 'procurement_part' => $main,
        'rollback_part' => $rollback, 'inactive_shelf' => $inactive, 'unused_shelf' => $unused, 'original_tails' => $tails,
        'manual_key' => Uuid::uuid4()->toString(), 'opening_key' => Uuid::uuid4()->toString()];

    return $result;
}

function procurementState(array $tails): array
{
    $protected = [];
    foreach (PROCUREMENT_HISTORY as $table) {
        if (!isset($tails[$table]) || !is_int($tails[$table]) || $tails[$table] < 0) {
            throw new InvalidArgumentException('Missing valid fixture row boundary.');
        }
        $protected[$table] = hash('sha256', json_encode(DB::table($table)->where('id', '<=', $tails[$table])->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }
    foreach (['warehouse_users', 'replenishment_settings'] as $table) {
        $protected[$table] = hash('sha256', json_encode(DB::table($table)->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }
    $orders = DB::table('purchase_orders')->where('id', '>', $tails['purchase_orders'])->orderBy('id')->get()
        ->map(function ($order) {
            $lines = DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->orderBy('id')
                ->get(['ordered_quantity', 'received_quantity', 'unit_cost']);

            return ['number' => $order->order_number, 'status' => $order->status, 'lines' => $lines];
        });
    $shipments = DB::table('shipments')->where('id', '>', $tails['shipments'])->orderBy('id')->get()
        ->map(function ($shipment) {
            $items = DB::table('shipment_items')->where('shipment_id', $shipment->id)->orderBy('id')->get()
                ->map(function ($item) {
                    $allocated = DB::table('shipment_allocations')->where('shipment_item_id', $item->id)->sum('quantity');

                    return [$item->received_quantity, $item->rejected_quantity, (int) $allocated];
                });

            return ['number' => $shipment->shipment_number, 'status' => $shipment->status, 'items' => $items];
        });
    $balances = DB::table('inventory')->where('id', '>', $tails['inventory'])->orderBy('part_id')->orderBy('shelf_id')
        ->get(['part_id', 'shelf_id', 'quantity']);
    $movements = DB::table('stock_movements')->where('id', '>', $tails['stock_movements'])->orderBy('id')->get()->map(function ($row) {
        $linked = $row->shipment_allocation_id !== null;
        $validIdentity = !$linked || $row->idempotency_key === Uuid::uuid5(Uuid::NAMESPACE_URL,
            'urn:stockmind:shipment-allocation:v1:'.$row->company_id.':'.$row->shipment_allocation_id)->toString();

        return [$row->part_id, $row->to_shelf_id, $row->movement_type, $row->quantity,
            $row->destination_quantity_before, $row->destination_quantity_after, $linked, $validIdentity];
    });

    return compact('protected', 'orders', 'shipments', 'balances', 'movements');
}

try {
    [, $proof] = companyTestBoot();
    $action = $argv[1] ?? 'verify';
    $result = match ($action) {
        'verify' => $proof,
        'seed' => (function () {
            operationsEmpty();
            $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            $fixture = DB::transaction(fn () => procurementFixtures($input['fixture_password']));
            try {
                $partId = (int) $fixture['rollback_part'];
                DB::unprepared('CREATE TRIGGER '.PROCUREMENT_LEDGER_TRIGGER.' BEFORE INSERT ON stock_movements FOR EACH ROW BEGIN
                    IF NEW.shipment_allocation_id IS NOT NULL AND NEW.part_id = '.$partId.' AND NEW.quantity = 3 THEN
                        SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'Disposable procurement ledger failure\';
                    END IF;
                END');
            } catch (Throwable $error) {
                operationsCleanup();
                throw $error;
            }

            return $fixture;
        })(),
        'state' => procurementState(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR)),
        'cleanup' => (function () {
            DB::unprepared('DROP TRIGGER IF EXISTS '.PROCUREMENT_LEDGER_TRIGGER);
            operationsCleanup();

            return ['clean' => true];
        })(),
        default => throw new InvalidArgumentException('Unknown procurement fixture action.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Isolated procurement fixture action failed: '.get_class($error).PHP_EOL);
    exit(1);
}
