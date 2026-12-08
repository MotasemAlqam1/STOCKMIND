<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan, Subscription, User};
use App\Services\Company\Operations\PartSku;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/stockmind-company-test-support.php';

function operationsTables(): array
{
    return [
        'stock_movements', 'shipment_allocations', 'shipment_items', 'shipments', 'purchase_order_items', 'purchase_orders',
        'inventory', 'replenishment_settings', 'supplier_parts', 'suppliers', 'parts', 'categories', 'shelves', 'warehouse_floors',
    ];
}

function operationsEmpty(): void
{
    companyTestEmpty();
    foreach (operationsTables() as $table) {
        if (DB::table($table)->exists()) {
            throw new RuntimeException('Expected empty operations fixture tables.');
        }
    }
}

function operationsCleanup(): void
{
    DB::transaction(function () {
        foreach (operationsTables() as $table) {
            DB::table($table)->delete();
        }
        companyTestCleanup();
    });
    operationsEmpty();
}

function operationsUser(?Company $company, UserRole $role, string $password, bool $active = true, bool $forced = false): User
{
    $factory = $company ? User::factory()->forCompany($company, $role) : User::factory()->superAdmin();

    return $factory->create(['email' => bin2hex(random_bytes(12)).'@example.test', 'password' => $password,
        'is_active' => $active, 'must_change_password' => $forced]);
}

function operationsSubscription(Company $company, Plan $plan, array $limits, string $state = 'active'): Subscription
{
    $subscription = companyTestSubscription($company, $plan, 20, $state);
    $snapshot = array_diff_key($subscription->plan_snapshot, array_flip(['warehouse_limit', 'part_limit']));
    $subscription->forceFill(['plan_snapshot' => [...$snapshot, ...$limits]])->save();

    return $subscription;
}

function operationsWarehouse(Company $company, string $code, bool $active = true): int
{
    return DB::table('warehouses')->insertGetId(['company_id' => $company->id, 'name' => 'Fixture '.$code,
        'code' => $code, 'address' => 'Fixture address', 'is_active' => $active]);
}

function operationsFloor(Company $company, int $warehouse, int $number = 0, bool $active = true): int
{
    return DB::table('warehouse_floors')->insertGetId(['company_id' => $company->id, 'warehouse_id' => $warehouse,
        'floor_number' => $number, 'name' => 'Fixture floor', 'is_active' => $active]);
}

function operationsShelf(Company $company, int $floor, string $code = 'FIXTURE', bool $active = true): int
{
    return DB::table('shelves')->insertGetId(['company_id' => $company->id, 'warehouse_floor_id' => $floor,
        'code' => $code, 'is_active' => $active]);
}

function operationsCategory(Company $company, string $name = 'Fixture category'): int
{
    return DB::table('categories')->insertGetId(['company_id' => $company->id, 'name' => $name]);
}

function operationsPart(Company $company, int $category, string $name = 'Fixture part', bool $active = true): int
{
    return DB::table('parts')->insertGetId(['company_id' => $company->id, 'category_id' => $category, 'name' => $name,
        'sku' => (new PartSku)->generate(), 'is_active' => $active]);
}

function operationsSupplier(Company $company, string $code): int
{
    return DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Supplier '.$code, 'code' => $code, 'phone' => '00000000']);
}

function operationsProcurement(Company $company, User $admin, int $warehouse, int $part, int $supplier, string $status, ?string $shipmentStatus = null, array $shelves = []): array
{
    $order = DB::table('purchase_orders')->insertGetId(['company_id' => $company->id, 'warehouse_id' => $warehouse,
        'supplier_id' => $supplier, 'created_by' => $admin->id, 'order_number' => (string) Str::uuid(), 'currency' => 'JOD', 'status' => $status]);
    $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
        'part_id' => $part, 'ordered_quantity' => 10, 'unit_cost' => '17.015']);
    if ($shipmentStatus !== null) {
        $shipment = DB::table('shipments')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'shipment_number' => (string) Str::uuid(), 'status' => $shipmentStatus, 'arrived_at' => now(), 'received_by' => $admin->id]);
        $item = DB::table('shipment_items')->insertGetId(['company_id' => $company->id, 'shipment_id' => $shipment,
            'purchase_order_item_id' => $line, 'received_quantity' => 10]);
        foreach ($shelves as $shelf) {
            DB::table('shipment_allocations')->insert(['company_id' => $company->id, 'shipment_item_id' => $item, 'shelf_id' => $shelf, 'quantity' => 1]);
        }
    }

    return [$order, $line];
}

function operationsHistoryState(): array
{
    $state = [];
    foreach (['inventory', 'stock_movements', 'purchase_orders', 'purchase_order_items', 'shipments', 'shipment_items',
        'shipment_allocations', 'warehouse_users', 'replenishment_settings'] as $table) {
        $state[$table] = hash('sha256', json_encode(DB::table($table)->orderBy('id')->get(), JSON_THROW_ON_ERROR));
    }

    return $state;
}

function operationsFixtures(string $password): array
{
    $a = companyTestCompany('operations-a');
    $b = companyTestCompany('operations-b');
    $plan = Plan::create(['name' => 'Operations fixture plan', 'monthly_price' => '29.15', 'currency' => 'USD',
        'warehouse_limit' => 1000, 'part_limit' => 1000]);
    $admin = operationsUser($a, UserRole::CompanyAdmin, $password);
    $actors = ['admin' => $admin, 'foreign' => operationsUser($b, UserRole::CompanyAdmin, $password),
        'platform' => operationsUser(null, UserRole::SuperAdmin, $password),
        'assigned' => operationsUser($a, UserRole::WarehouseManager, $password), 'unassigned' => operationsUser($a, UserRole::WarehouseManager, $password),
        'employee' => operationsUser($a, UserRole::WarehouseEmployee, $password), 'officer' => operationsUser($a, UserRole::PurchasingOfficer, $password),
        'revoked' => operationsUser($a, UserRole::PurchasingOfficer, $password), 'forced' => operationsUser($a, UserRole::CompanyAdmin, $password, forced: true),
        'inactive' => operationsUser($a, UserRole::WarehouseManager, $password, active: false)];

    $ids = [];
    $ids['assigned_warehouse'] = operationsWarehouse($a, 'ASSIGNED');
    $ids['other_warehouse'] = operationsWarehouse($a, 'OTHER');
    $ids['inactive_warehouse'] = operationsWarehouse($a, 'STANDBY', false);
    $ids['assigned_floor'] = operationsFloor($a, $ids['assigned_warehouse']);
    $ids['other_floor'] = operationsFloor($a, $ids['other_warehouse']);
    $ids['assigned_shelf'] = operationsShelf($a, $ids['assigned_floor']);
    $ids['other_shelf'] = operationsShelf($a, $ids['other_floor']);
    foreach (['assigned', 'employee', 'officer', 'revoked'] as $role) {
        DB::table('warehouse_users')->insert(['company_id' => $a->id, 'user_id' => $actors[$role]->id,
            'warehouse_id' => $ids['assigned_warehouse'], 'assigned_by' => $admin->id]);
    }

    $ids['foreign_warehouse'] = operationsWarehouse($b, 'ASSIGNED');
    $ids['foreign_floor'] = operationsFloor($b, $ids['foreign_warehouse']);
    $ids['foreign_shelf'] = operationsShelf($b, $ids['foreign_floor']);
    $ids['foreign_category'] = operationsCategory($b);
    $ids['foreign_part'] = operationsPart($b, $ids['foreign_category']);
    $ids['foreign_supplier'] = operationsSupplier($b, 'HISTORY');
    operationsSubscription($b, $plan, ['warehouse_limit' => 10, 'part_limit' => 10]);

    $ids['base_category'] = operationsCategory($a);
    foreach (['stock', 'order', 'draft', 'history', 'inactive'] as $kind) {
        $ids[$kind.'_part'] = operationsPart($a, $ids['base_category'], ucfirst($kind).' fixture part', $kind !== 'inactive');
    }
    foreach (['order', 'draft', 'history'] as $kind) {
        $ids[$kind.'_warehouse'] = operationsWarehouse($a, strtoupper($kind));
        $ids[$kind.'_supplier'] = operationsSupplier($a, strtoupper($kind));
    }
    $ids['stock_warehouse'] = operationsWarehouse($a, 'STOCK');
    $stockFloor = operationsFloor($a, $ids['stock_warehouse'], active: false);
    $stockWarehouseShelf = operationsShelf($a, $stockFloor, active: false);
    $ids['stock_floor'] = operationsFloor($a, $ids['assigned_warehouse'], 1);
    $stockFloorShelf = operationsShelf($a, $ids['stock_floor'], active: false);
    $ids['stock_shelf'] = operationsShelf($a, $ids['assigned_floor'], 'POSITIVE');
    foreach ([$stockWarehouseShelf, $stockFloorShelf, $ids['stock_shelf']] as $shelf) {
        DB::table('inventory')->insert(['company_id' => $a->id, 'part_id' => $ids['stock_part'], 'shelf_id' => $shelf, 'quantity' => 4]);
    }
    $ids['draft_floor'] = operationsFloor($a, $ids['assigned_warehouse'], 2);
    $draftFloorShelf = operationsShelf($a, $ids['draft_floor'], active: false);
    $ids['draft_shelf'] = operationsShelf($a, $ids['assigned_floor'], 'DRAFT');
    operationsProcurement($a, $admin, $ids['order_warehouse'], $ids['order_part'], $ids['order_supplier'], 'partially_received');
    operationsProcurement($a, $admin, $ids['draft_warehouse'], $ids['draft_part'], $ids['draft_supplier'], 'received', 'draft', [$draftFloorShelf, $ids['draft_shelf']]);
    $ids['history_floor'] = operationsFloor($a, $ids['history_warehouse']);
    $ids['history_shelf'] = operationsShelf($a, $ids['history_floor']);
    operationsProcurement($a, $admin, $ids['history_warehouse'], $ids['history_part'], $ids['history_supplier'], 'received', 'confirmed', [$ids['history_shelf']]);
    DB::table('inventory')->insert(['company_id' => $a->id, 'part_id' => $ids['history_part'], 'shelf_id' => $ids['history_shelf'], 'quantity' => 0]);
    DB::table('stock_movements')->insert(['company_id' => $a->id, 'part_id' => $ids['history_part'], 'to_shelf_id' => $ids['history_shelf'],
        'movement_type' => 'receipt', 'quantity' => 1, 'performed_by' => $admin->id, 'idempotency_key' => (string) Str::uuid(), 'occurred_at' => now()]);
    DB::table('replenishment_settings')->insert(['company_id' => $a->id, 'warehouse_id' => $ids['history_warehouse'], 'part_id' => $ids['history_part'],
        'preferred_supplier_id' => $ids['history_supplier'], 'target_coverage_days' => 5]);
    DB::table('supplier_parts')->insert(['company_id' => $a->id, 'supplier_id' => $ids['history_supplier'], 'part_id' => $ids['history_part'], 'unit_cost' => '9.250']);

    $ids['warehouse_limit'] = DB::table('warehouses')->where('company_id', $a->id)->where('is_active', true)->count() + 1;
    $ids['part_limit'] = DB::table('parts')->where('company_id', $a->id)->where('is_active', true)->count() + 1;
    operationsSubscription($a, $plan, ['warehouse_limit' => $ids['warehouse_limit'], 'part_limit' => $ids['part_limit']]);
    app(PermissionService::class)->revoke($admin, $actors['revoked'], 'company.parts.view');
    app(PermissionService::class)->revoke($admin, $actors['revoked'], 'company.warehouses.view');

    foreach (['unlimited' => ['warehouse_limit' => null, 'part_limit' => null], 'missing' => [],
        'invalid' => ['warehouse_limit' => '2', 'part_limit' => 0], 'above' => ['warehouse_limit' => 1, 'part_limit' => 1],
        'expired' => ['warehouse_limit' => 10, 'part_limit' => 10], 'restricted' => ['warehouse_limit' => 10, 'part_limit' => 10]] as $key => $limits) {
        $company = companyTestCompany($key, $key === 'restricted' ? 'suspended' : 'active');
        $actors[$key] = operationsUser($company, UserRole::CompanyAdmin, $password);
        operationsSubscription($company, $plan, $limits, $key === 'expired' ? 'expired' : 'active');
        $ids[$key.'_category'] = operationsCategory($company);
        if ($key === 'above') {
            $ids['above_warehouse'] = operationsWarehouse($company, 'ABOVE-1');
            operationsWarehouse($company, 'ABOVE-2');
            $ids['above_part'] = operationsPart($company, $ids[$key.'_category']);
            operationsPart($company, $ids[$key.'_category']);
        }
    }

    return [...$ids, ...array_combine(array_map(fn ($role) => $role.'_email', array_keys($actors)), array_map(fn ($actor) => $actor->email, $actors))];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        [, $proof] = companyTestBoot();
        $action = $argv[1] ?? 'verify';
        $result = match ($action) {
            'verify' => $proof,
            'seed' => DB::transaction(function () {
                operationsEmpty();
                $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

                return operationsFixtures($input['fixture_password']);
            }),
            'state' => operationsHistoryState(),
            'cleanup' => (function () {
                operationsCleanup();

                return ['clean' => true];
            })(),
            default => throw new InvalidArgumentException('Unknown operations fixture command.'),
        };
        echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Isolated operations fixture command failed: '.get_class($error).PHP_EOL);
        exit(1);
    }
}
