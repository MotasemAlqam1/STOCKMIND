<?php

use App\Models\{Company, User};
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/stockmind-operations-test-support.php';

const INVENTORY_FAILURE_TRIGGER = 'stockmind_test_inventory_ledger_failure';

function inventoryFixtures(string $password): array
{
    $fixtures = operationsFixtures($password);
    $admin = User::query()->where('email', $fixtures['admin_email'])->firstOrFail();
    $manager = User::query()->where('email', $fixtures['assigned_email'])->firstOrFail();
    $revoked = User::query()->where('email', $fixtures['revoked_email'])->firstOrFail();
    $company = Company::query()->findOrFail($admin->company_id);
    $main = operationsPart($company, $fixtures['base_category'], 'Inventory workflow fixture');
    $full = operationsPart($company, $fixtures['base_category'], 'Full balance fixture');
    $rollback = operationsPart($company, $fixtures['base_category'], 'Rollback fixture');
    $unused = operationsShelf($company, $fixtures['assigned_floor'], 'INVENTORY-UNUSED');
    $inactive = operationsShelf($company, $fixtures['assigned_floor'], 'INVENTORY-INACTIVE', false);
    foreach ([$full => 4294967295, $rollback => 8] as $part => $quantity) {
        DB::table('inventory')->insert(['company_id' => $company->id, 'part_id' => $part,
            'shelf_id' => $fixtures['assigned_shelf'], 'quantity' => $quantity]);
    }
    app(PermissionService::class)->revoke($admin, $revoked, 'company.inventory.view');

    return [...$fixtures, 'inventory_part' => $main, 'full_part' => $full, 'rollback_part' => $rollback,
        'unused_shelf' => $unused, 'inactive_shelf' => $inactive, 'manager_id' => $manager->id,
        'rollback_key' => Str::uuid()->toString(),
        'inventory_tail' => (int) DB::table('inventory')->max('id'),
        'movement_tail' => (int) DB::table('stock_movements')->max('id')];
}

function inventoryState(array $tails): array
{
    $protected = operationsHistoryState();
    foreach (['inventory' => 'inventory_tail', 'stock_movements' => 'movement_tail'] as $table => $key) {
        $tail = $tails[$key] ?? null;
        if (!is_int($tail) || $tail < 1) {
            throw new InvalidArgumentException('Missing positive original row boundary.');
        }
        $protected[$table] = hash('sha256', json_encode(
            DB::table($table)->where('id', '<=', $tail)->orderBy('id')->get(), JSON_THROW_ON_ERROR,
        ));
    }

    return ['protected' => $protected,
        'balances' => DB::table('inventory')->where('id', '>', $tails['inventory_tail'])
            ->orderBy('part_id')->orderBy('shelf_id')->get(['part_id', 'shelf_id', 'quantity']),
        'movements' => DB::table('stock_movements')->where('id', '>', $tails['movement_tail'])
            ->orderBy('id')->get(['part_id', 'movement_type', 'quantity', 'issue_reason', 'shipment_allocation_id'])];
}

try {
    [, $proof] = companyTestBoot();
    $action = $argv[1] ?? 'verify';
    $result = match ($action) {
        'verify' => $proof,
        'seed' => (function () {
            operationsEmpty();
            $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            $fixtures = DB::transaction(fn () => inventoryFixtures($input['fixture_password']));
            try {
                $key = DB::connection()->getPdo()->quote($fixtures['rollback_key']);
                DB::unprepared('CREATE TRIGGER '.INVENTORY_FAILURE_TRIGGER.' BEFORE INSERT ON stock_movements
                    FOR EACH ROW BEGIN
                        IF NEW.idempotency_key = '.$key.' THEN
                            SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'Disposable inventory ledger failure\';
                        END IF;
                    END');
            } catch (Throwable $error) {
                operationsCleanup();
                throw $error;
            }

            return $fixtures;
        })(),
        'state' => inventoryState(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR)),
        'cleanup' => (function () {
            DB::unprepared('DROP TRIGGER IF EXISTS '.INVENTORY_FAILURE_TRIGGER);
            operationsCleanup();

            return ['clean' => true];
        })(),
        default => throw new InvalidArgumentException('Unknown inventory fixture command.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Isolated inventory fixture command failed: '.get_class($error).PHP_EOL);
    exit(1);
}
