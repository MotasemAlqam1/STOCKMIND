<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/stockmind-operations-test-support.php';
require_once __DIR__.'/stockmind-concurrency-check.php';

function stockOperationsRaces(Plan $plan, string $password, bool $phase04 = false): void
{
    $worker = __DIR__.'/stockmind-warehouse-contention-worker.php';
    $scenarios = $phase04 ? ['cross-operation-key', 'transfer-and-receipt-missing-destination'] : [
        'competing-issues', 'opposing-transfers', 'competing-transfers', 'competing-adjustments',
        'duplicate-receipt', 'shared-missing-destination', 'receipt-vs-deactivation',
    ];
    foreach ($scenarios as $scenario) {
        $company = companyTestCompany($scenario);
        $actor = operationsUser($company, UserRole::CompanyAdmin, $password);
        operationsSubscription($company, $plan, ['warehouse_limit' => 10, 'part_limit' => 10]);
        $part = operationsPart($company, operationsCategory($company));
        $warehouse = operationsWarehouse($company, 'STOCK');
        $floor = operationsFloor($company, $warehouse);
        $left = operationsShelf($company, $floor, 'LEFT');
        $right = operationsShelf($company, $floor, 'RIGHT');
        $third = operationsShelf($company, $floor, 'THIRD');
        $initial = match ($scenario) {
            'competing-issues', 'competing-transfers' => [$left => 10],
            'opposing-transfers' => [$left => 10, $right => 6],
            'competing-adjustments' => [$left => 2],
            'transfer-and-receipt-missing-destination' => [$left => 8],
            default => [],
        };
        foreach ($initial as $shelf => $quantity) {
            DB::table('inventory')->insert(['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => $quantity]);
        }

        $command = fn (string $op, array $data) => ['inventory.'.$op, $actor->id, $data + [
            'idempotency_key' => Str::uuid()->toString(), 'part_id' => $part,
        ]];
        $issue = fn () => $command('issue', ['shelf_id' => $left, 'quantity' => 7, 'issue_reason' => 'demand']);
        $transfer = fn (int $source, int $destination, int $quantity) => $command('transfer',
            ['from_shelf_id' => $source, 'to_shelf_id' => $destination, 'quantity' => $quantity]);
        $adjust = fn () => $command('adjust', ['shelf_id' => $left, 'quantity' => 2, 'direction' => 'out', 'notes' => 'Disposable count']);
        $receipt = fn () => $command('receipt', ['shelf_id' => $left, 'quantity' => 5, 'notes' => 'Disposable intake']);
        $first = $receipt();
        $commands = match ($scenario) {
            'competing-issues' => [$issue(), $issue()],
            'opposing-transfers' => [$transfer($left, $right, 3), $transfer($right, $left, 2)],
            'competing-transfers' => [$transfer($left, $right, 7), $transfer($left, $third, 7)],
            'competing-adjustments' => [$adjust(), $adjust()],
            'duplicate-receipt' => array_fill(0, 2, $receipt()),
            'shared-missing-destination' => [$receipt(), $receipt()],
            'receipt-vs-deactivation' => [$receipt(), ['shelf.deactivate', $actor->id,
                ['warehouse_id' => $warehouse, 'floor_id' => $floor, 'shelf_id' => $left]]],
            'cross-operation-key' => [$first, $command('adjust', $first[2] + ['direction' => 'in'])],
            'transfer-and-receipt-missing-destination' => [$transfer($left, $right, 3),
                $command('receipt', ['shelf_id' => $right, 'quantity' => 4, 'notes' => 'Disposable intake'])],
        };

        $responses = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id), $commands, $worker);
        $outcomes = array_column($responses, 'status');
        $sorted = $outcomes;
        sort($sorted);
        $conflicts = array_values(array_column(array_filter($responses, fn ($row) => $row['status'] === 409), 'value'));
        $balances = DB::table('inventory')->where('company_id', $company->id)->orderBy('shelf_id')->pluck('quantity', 'shelf_id');
        $ledger = DB::table('stock_movements')->where('company_id', $company->id)->orderBy('id')->get();
        $movements = $ledger->count();
        $quantity = (int) $balances->sum();
        $shelfActive = (bool) DB::table('shelves')->where('id', $left)->value('is_active');
        $electedTarget = $outcomes[0] === 201 ? $right : $third;
        $valid = match ($scenario) {
            'competing-issues' => $sorted === [201, 409] && $conflicts === ['inventory_insufficient_stock']
                && $balances->all() === [$left => 3] && $movements === 1,
            'opposing-transfers' => $sorted === [201, 201] && $balances->all() === [$left => 9, $right => 7] && $movements === 2 && $quantity === 16,
            'competing-transfers' => $sorted === [201, 409] && $conflicts === ['inventory_insufficient_stock']
                && $balances->all() === [$left => 3, $electedTarget => 7] && $movements === 1 && $quantity === 10,
            'competing-adjustments' => $sorted === [201, 409] && $conflicts === ['inventory_insufficient_stock']
                && $balances->all() === [$left => 0] && $movements === 1,
            'duplicate-receipt' => $sorted === [200, 201] && $responses[0]['value'] === $responses[1]['value']
                && $balances->all() === [$left => 5] && $movements === 1,
            'shared-missing-destination' => $sorted === [201, 201] && $balances->all() === [$left => 10]
                && $movements === 2 && $ledger->pluck('destination_quantity_before')->all() === [0, 5],
            'receipt-vs-deactivation' => ($outcomes === [403, 200] && !$shelfActive && $balances->isEmpty() && $movements === 0)
                || ($outcomes === [201, 409] && $conflicts === ['location_has_stock'] && $shelfActive && $balances->all() === [$left => 5] && $movements === 1),
            'cross-operation-key' => $sorted === [201, 409] && $conflicts === ['inventory_idempotency_conflict']
                && $balances->all() === [$left => 5] && $movements === 1
                && $ledger->first()->movement_type === ($outcomes[0] === 201 ? 'receipt' : 'adjustment_in'),
            'transfer-and-receipt-missing-destination' => $sorted === [201, 201] && $balances->all() === [$left => 5, $right => 7]
                && $movements === 2 && $ledger->pluck('destination_quantity_before')->first() === 0
                && in_array($ledger->pluck('destination_quantity_before')->last(), [3, 4], true),
        };
        foreach ($ledger as $row) {
            $valid = $valid && $row->performed_by === $actor->id && $row->part_id === $part
                && ($row->from_shelf_id === null || $row->source_quantity_before - $row->source_quantity_after === $row->quantity)
                && ($row->to_shelf_id === null || $row->destination_quantity_after - $row->destination_quantity_before === $row->quantity);
        }
        check($valid, 'Stock contention invariant failed for '.$scenario.'.');
        $balanceValues = [$balances->get($left), $balances->get($right), $balances->get($third)];
        echo json_encode(compact('scenario', 'outcomes', 'conflicts', 'balanceValues', 'movements', 'quantity', 'shelfActive')
            + ['observed_lock_waits' => 2], JSON_THROW_ON_ERROR).PHP_EOL;
    }
}

try {
    $mode = $argv[1] ?? '--opening-stock';
    if (!in_array($mode, ['--opening-stock', '--stock-operations', '--phase04'], true)) {
        throw new InvalidArgumentException('Select --opening-stock, --stock-operations, or --phase04.');
    }
    [, $proof] = companyTestBoot();
    operationsEmpty();
    echo json_encode(['isolation' => $proof], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Inventory contention preflight failed: '.get_class($error).PHP_EOL);
    exit(1);
}

$failed = false;
try {
    $plan = Plan::create(['name' => 'Disposable inventory contention plan', 'monthly_price' => '10.00', 'currency' => 'USD']);
    $password = bin2hex(random_bytes(24));
    if ($mode !== '--opening-stock') {
        stockOperationsRaces($plan, $password, $mode === '--phase04');
    }
    $openingScenarios = $mode === '--opening-stock'
        ? ['duplicate-key', 'conflicting-key', 'competing-opening', 'different-missing-balances', 'shelf-deactivation']
        : [];
    foreach ($openingScenarios as $scenario) {
        $company = companyTestCompany('inventory-'.$scenario);
        $actor = operationsUser($company, UserRole::CompanyAdmin, $password);
        operationsSubscription($company, $plan, ['warehouse_limit' => 10, 'part_limit' => 10]);
        $part = operationsPart($company, operationsCategory($company));
        $warehouse = operationsWarehouse($company, 'RACE');
        $floor = operationsFloor($company, $warehouse);
        $shelf = operationsShelf($company, $floor, 'FIRST');
        $other = operationsShelf($company, $floor, 'SECOND');
        $data = ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 7, 'idempotency_key' => Str::uuid()->toString()];
        $command = fn (array $change = []) => ['inventory.opening-stock', $actor->id, array_replace($data, $change)];
        $commands = [$command(), match ($scenario) {
            'duplicate-key' => $command(),
            'conflicting-key' => $command(['quantity' => 9]),
            'competing-opening' => $command(['idempotency_key' => Str::uuid()->toString()]),
            'different-missing-balances' => $command(['shelf_id' => $other, 'idempotency_key' => Str::uuid()->toString()]),
            'shelf-deactivation' => ['shelf.deactivate', $actor->id,
                ['warehouse_id' => $warehouse, 'floor_id' => $floor, 'shelf_id' => $shelf]],
        }];

        $responses = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id),
            $commands, __DIR__.'/stockmind-warehouse-contention-worker.php');
        $outcomes = array_column($responses, 'status');
        $sorted = $outcomes;
        sort($sorted);
        $conflict = array_values(array_column(array_filter($responses, fn ($result) => $result['status'] === 409), 'value'));
        $balanceQuery = DB::table('inventory')->where('company_id', $company->id);
        $movementQuery = DB::table('stock_movements')->where('company_id', $company->id);
        $balances = $balanceQuery->count();
        $movements = $movementQuery->count();
        $quantity = (int) $balanceQuery->sum('quantity');
        $shelfActive = (bool) DB::table('shelves')->where('id', $shelf)->value('is_active');
        $validOutcome = match ($scenario) {
            'duplicate-key' => $sorted === [200, 201] && $responses[0]['value'] === $responses[1]['value']
                && $balances === 1 && $quantity === 7,
            'conflicting-key' => $sorted === [201, 409] && $conflict === ['inventory_idempotency_conflict']
                && $balances === 1 && $quantity === ($outcomes[0] === 201 ? 7 : 9),
            'competing-opening' => $sorted === [201, 409] && $conflict === ['inventory_opening_not_allowed']
                && $balances === 1 && $quantity === 7,
            'different-missing-balances' => $sorted === [201, 201] && $balances === 2 && $quantity === 14,
            'shelf-deactivation' => ($outcomes === [403, 200] && !$shelfActive && $balances === 0 && $quantity === 0)
                || ($outcomes === [201, 409] && $conflict === ['location_has_stock'] && $shelfActive && $balances === 1 && $quantity === 7),
        };
        check($validOutcome && $balances === $movements && $quantity === (int) $movementQuery->sum('quantity'),
            'Inventory contention invariant failed for '.$scenario.'.');
        echo json_encode(compact('scenario', 'outcomes', 'conflict', 'balances', 'movements', 'quantity', 'shelfActive')
            + ['observed_lock_waits' => 2], JSON_THROW_ON_ERROR).PHP_EOL;
    }
} catch (Throwable $error) {
    $failed = true;
    $message = get_class($error) === RuntimeException::class ? $error->getMessage() : get_class($error);
    fwrite(STDERR, 'Inventory contention failed: '.$message.PHP_EOL);
} finally {
    operationsCleanup();
    echo 'Verified contention fixture cleanup.'.PHP_EOL;
}

exit($failed ? 1 : 0);
