<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan};
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/stockmind-operations-test-support.php';
require_once __DIR__.'/stockmind-concurrency-check.php';

try {
    [, $proof] = companyTestBoot();
    operationsEmpty();
} catch (Throwable $error) {
    fwrite(STDERR, 'Operations contention preflight failed: '.get_class($error).PHP_EOL);
    exit(1);
}

echo json_encode(['isolation' => $proof], JSON_THROW_ON_ERROR).PHP_EOL;
$errors = 0;
try {
    $password = bin2hex(random_bytes(24));
    $plan = Plan::create(['name' => 'Operations race plan', 'monthly_price' => '29.15', 'currency' => 'USD']);
    $platform = operationsUser(null, UserRole::SuperAdmin, $password);

    foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'] as $scenario) {
        try {
            $company = companyTestCompany('race-'.strtolower($scenario));
            $admin = operationsUser($company, UserRole::CompanyAdmin, $password);
            $subscription = operationsSubscription($company, $plan, ['warehouse_limit' => $scenario === 'H' ? 2 : 1,
                'part_limit' => in_array($scenario, ['D', 'G'], true) ? 2 : 1]);
            $category = operationsCategory($company);
            $command = fn (string $name, array $input): array => [$name, $admin->id, $input];
            $createdWarehouse = fn (string $code) => $command('warehouse.create', ['code' => $code]);
            $createdPart = $command('part.create', ['category_id' => $category]);
            $first = $second = $warehouse = $supplier = $part = null;
            $commands = match ($scenario) {
                'A' => [$createdWarehouse('FIRST'), $createdWarehouse('SECOND')],
                'B' => [$command('warehouse.activate', ['warehouse_id' => $first = operationsWarehouse($company, 'FIRST', false)]),
                    $command('warehouse.activate', ['warehouse_id' => $second = operationsWarehouse($company, 'SECOND', false)])],
                'C', 'D' => [$createdPart, $createdPart],
                'E' => [$createdPart, $command('part.activate', ['part_id' => $part = operationsPart($company, $category, active: false)])],
                'F' => [['subscription.cancel', $platform->id, ['subscription_id' => $subscription->id]], $createdPart],
                'G' => array_fill(0, 2, $command('supplier-part.create', ['supplier_id' => $supplier = operationsSupplier($company, 'PAIR'),
                    'part_id' => $part = operationsPart($company, $category)])),
                'H' => [$command('warehouse.deactivate', ['warehouse_id' => $warehouse = operationsWarehouse($company, 'PARENT')]),
                    $command('floor.create', ['warehouse_id' => $warehouse, 'floor_number' => -1])],
                'I' => [$command('category.deactivate', ['category_id' => $category]),
                    $command('part.activate', ['part_id' => $part = operationsPart($company, $category, active: false)])],
            };

            $results = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id),
                $commands, __DIR__.'/stockmind-warehouse-contention-worker.php');
            $activeWarehouses = DB::table('warehouses')->where('company_id', $company->id)->where('is_active', true)->count();
            $warehouses = DB::table('warehouses')->where('company_id', $company->id)->count();
            $activeParts = DB::table('parts')->where('company_id', $company->id)->where('is_active', true)->count();
            $parts = DB::table('parts')->where('company_id', $company->id)->count();
            $outcomes = array_column($results, 'status');
            $sorted = $outcomes;
            sort($sorted);
            $conflicts = array_column(array_filter($results, fn ($result) => $result['status'] === 409), 'value');
            $final = [];
            $ordering = 'Both workers waited for the coordinator to release the company row.';

            switch ($scenario) {
                case 'A':
                case 'B':
                    check($sorted === [$scenario === 'A' ? 201 : 200, 409] && $conflicts === ['warehouse_limit_reached']
                        && $activeWarehouses === 1 && $warehouses === ($scenario === 'A' ? 1 : 2), 'Warehouse capacity invariant failed.');
                    $final = compact('activeWarehouses', 'warehouses');
                    break;
                case 'C':
                case 'E':
                    check(($scenario === 'C' ? $sorted === [201, 409] : in_array($sorted, [[201, 409], [200, 409]], true))
                        && $conflicts === ['part_limit_reached'] && $activeParts === 1 && $parts === ($scenario === 'C' || $outcomes[0] === 409 ? 1 : 2), 'Part capacity invariant failed.');
                    $final = compact('activeParts', 'parts');
                    break;
                case 'D':
                    $skus = DB::table('parts')->where('company_id', $company->id)->pluck('sku');
                    $validUniqueSkus = $skus->unique()->count() === 2 && $skus->every(fn ($sku) => preg_match('/\APART-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/', $sku) === 1);
                    check($outcomes === [201, 201] && $activeParts === 2 && $validUniqueSkus, 'SKU invariant failed.');
                    $final = compact('activeParts', 'validUniqueSkus');
                    break;
                case 'F':
                    $cancelled = $subscription->fresh()->status->value === 'cancelled';
                    $cancelFirst = $outcomes === [200, 403] && $results[1]['value'] === 'subscription_inactive' && $parts === 0;
                    $createFirst = $outcomes === [200, 201] && $activeParts === 1 && $parts === 1;
                    check($cancelled && ($cancelFirst || $createFirst), 'Subscription ordering invariant failed.');
                    $ordering = $cancelFirst ? 'Cancellation committed before the part writer checked eligibility.' : 'Part creation committed before cancellation.';
                    $final = compact('cancelled', 'activeParts', 'parts');
                    break;
                case 'G':
                    $links = DB::table('supplier_parts')->where('company_id', $company->id)->get();
                    $oneCorrectLink = $links->count() === 1 && $links->first()->supplier_id === $supplier && $links->first()->part_id === $part
                        && $links->first()->unit_cost === '1.000';
                    check($sorted === [201, 409] && $conflicts === ['supplier_part_exists'] && $oneCorrectLink, 'Supplier pair invariant failed.');
                    $final = ['links' => $links->count(), 'unit_cost' => $links->first()->unit_cost];
                    break;
                case 'H':
                    $parentActive = (bool) DB::table('warehouses')->where('id', $warehouse)->value('is_active');
                    $childCount = DB::table('warehouse_floors')->where('warehouse_id', $warehouse)->where('is_active', true)->count();
                    check(($outcomes === [200, 409] && $conflicts === ['warehouse_inactive'] && !$parentActive && $childCount === 0)
                        || ($outcomes === [409, 201] && $conflicts === ['location_has_active_children'] && $parentActive && $childCount === 1), 'Hierarchy invariant failed.');
                    $final = compact('parentActive', 'childCount');
                    break;
                case 'I':
                    $parentActive = (bool) DB::table('categories')->where('id', $category)->value('is_active');
                    check(($outcomes === [200, 409] && $conflicts === ['category_inactive'] && !$parentActive && $activeParts === 0)
                        || ($outcomes === [409, 200] && $conflicts === ['category_has_active_parts'] && $parentActive && $activeParts === 1), 'Category invariant failed.');
                    $final = compact('parentActive', 'activeParts');
                    break;
            }

            foreach ($results as &$result) {
                if (is_int($result['value'])) {
                    $result['value'] = 'record';
                }
            }
            unset($result);
            echo json_encode(['scenario' => $scenario, 'workers' => 2, 'observed_lock_waits' => 2, 'operations' => array_column($commands, 0),
                'ordering' => $ordering, 'responses' => $results, 'final' => $final, 'status' => 'PASS'], JSON_THROW_ON_ERROR).PHP_EOL;
        } catch (Throwable $error) {
            $errors++;
            $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : get_class($error);
            fwrite(STDERR, json_encode(['scenario' => $scenario, 'status' => 'FAIL', 'reason' => $reason], JSON_THROW_ON_ERROR).PHP_EOL);
        }
    }
} finally {
    operationsCleanup();
    echo 'Verified contention fixture cleanup.'.PHP_EOL;
}

exit($errors ? 1 : 0);
