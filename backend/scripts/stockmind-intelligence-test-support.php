<?php

use App\Enums\UserRole;
use App\Models\Plan;
use App\Services\Company\Intelligence\InventoryIntelligenceAlertService;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/stockmind-operations-test-support.php';

function intelligenceFixtures(string $password): array
{
    $company = companyTestCompany('intelligence');
    $foreign = companyTestCompany('intelligence-foreign');
    $expired = companyTestCompany('intelligence-expired');
    $unentitled = companyTestCompany('intelligence-unentitled');
    $plan = Plan::create(['name' => 'Disposable Intelligence plan', 'monthly_price' => '20.00', 'has_forecasting' => true]);
    $subscription = companyTestSubscription($company, $plan);
    companyTestSubscription($foreign, $plan);
    companyTestSubscription($expired, $plan, state: 'expired');
    $disabled = companyTestSubscription($unentitled, $plan);
    $disabled->forceFill(['plan_snapshot' => [...$disabled->plan_snapshot, 'has_forecasting' => 'true']])->save();

    $admin = operationsUser($company, UserRole::CompanyAdmin, $password);
    $officer = operationsUser($company, UserRole::PurchasingOfficer, $password);
    $revoked = operationsUser($company, UserRole::PurchasingOfficer, $password);
    $manager = operationsUser($company, UserRole::WarehouseManager, $password);
    $forced = operationsUser($company, UserRole::CompanyAdmin, $password, forced: true);
    $assigned = operationsWarehouse($company, 'INTELLIGENCE');
    $other = operationsWarehouse($company, 'OTHER');
    $inactive = operationsWarehouse($company, 'INACTIVE', active: false);
    $shelf = operationsShelf($company, operationsFloor($company, $assigned));
    foreach ([$officer, $revoked, $manager] as $employee) {
        DB::table('warehouse_users')->insert(['company_id' => $company->id, 'user_id' => $employee->id,
            'warehouse_id' => $assigned, 'assigned_by' => $admin->id]);
    }
    app(PermissionService::class)->revoke($admin, $revoked, 'company.suppliers.view');
    $category = operationsCategory($company);
    $part = operationsPart($company, $category, 'Demand part');
    $zero = operationsPart($company, $category, 'Zero demand part');
    $new = operationsPart($company, $category, 'New part');
    $alert = operationsPart($company, $category, 'Alert part');
    $inactivePart = operationsPart($company, $category, 'Inactive part', active: false);
    $today = now('UTC')->startOfDay();
    DB::table('parts')->where('id', $new)->update(['created_at' => $today]);
    DB::table('parts')->whereIn('id', [$part, $zero, $alert])->update(['created_at' => $today->copy()->subDays(110)]);
    DB::table('warehouses')->where('id', $assigned)->update(['created_at' => $today->copy()->subDays(110)]);
    foreach ([$part, $zero] as $observed) {
        DB::table('stock_movements')->insert(['company_id' => $company->id, 'part_id' => $observed,
            'to_shelf_id' => $shelf, 'movement_type' => 'receipt', 'quantity' => 1, 'performed_by' => $admin->id,
            'idempotency_key' => (string) Str::uuid(), 'occurred_at' => $today->copy()->subDays(101)]);
    }
    foreach (range(0, 90) as $age) {
        DB::table('stock_movements')->insert(['company_id' => $company->id, 'part_id' => $part,
            'from_shelf_id' => $shelf, 'movement_type' => 'issue', 'issue_reason' => 'demand',
            'quantity' => $age === 0 ? 99 : 2, 'source_quantity_before' => 110, 'source_quantity_after' => 108,
            'performed_by' => $admin->id, 'idempotency_key' => (string) Str::uuid(), 'occurred_at' => $today->copy()->subDays($age)]);
    }
    foreach (['internal_use', 'other'] as $reason) {
        DB::table('stock_movements')->insert(['company_id' => $company->id, 'part_id' => $part,
            'from_shelf_id' => $shelf, 'movement_type' => 'issue', 'issue_reason' => $reason, 'quantity' => 32,
            'performed_by' => $admin->id, 'idempotency_key' => (string) Str::uuid(), 'occurred_at' => $today->copy()->subDay()]);
    }
    DB::table('inventory')->insert(['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 5]);
    $supplier = operationsSupplier($company, 'PRIMARY');
    $blank = operationsSupplier($company, 'UNLINKED');
    foreach ([[$supplier, '19.450', 4], [operationsSupplier($company, 'LATER'), '19.449', 5]] as [$source, $price, $lead]) {
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'part_id' => $part, 'supplier_id' => $source,
            'unit_cost' => $price, 'lead_time_days' => $lead, 'minimum_order_quantity' => 25]);
    }
    DB::table('replenishment_settings')->insert([
        ['company_id' => $company->id, 'warehouse_id' => $assigned, 'part_id' => $part, 'target_coverage_days' => 10,
            'minimum_stock' => 4, 'safety_stock' => 3, 'preferred_supplier_id' => $supplier],
        ['company_id' => $company->id, 'warehouse_id' => $assigned, 'part_id' => $alert, 'target_coverage_days' => 10,
            'minimum_stock' => 1, 'safety_stock' => 0, 'preferred_supplier_id' => null],
    ]);
    [$order, $line] = operationsProcurement($company, $admin, $assigned, $part, $supplier, 'partially_received', 'draft');
    DB::table('purchase_orders')->where('id', $order)->update(['expected_delivery_date' => $today->copy()->addDays(2)->toDateString()]);
    DB::table('purchase_order_items')->where('id', $line)->update(['ordered_quantity' => 14, 'received_quantity' => 8]);
    DB::table('shipment_items')->where('purchase_order_item_id', $line)->update(['received_quantity' => 4, 'rejected_quantity' => 1]);
    [$overdue, $overdueLine] = operationsProcurement($company, $admin, $assigned, $part, $supplier, 'ordered');
    DB::table('purchase_orders')->where('id', $overdue)->update(['expected_delivery_date' => $today->copy()->subDay()->toDateString()]);
    DB::table('purchase_order_items')->where('id', $overdueLine)->update(['ordered_quantity' => 6]);
    operationsProcurement($company, $admin, $other, $part, $supplier, 'ordered');
    app(InventoryIntelligenceAlertService::class)->run(false);
    $notice = DB::table('notifications')->where('user_id', $admin->id)->where('type', InventoryIntelligenceAlertService::TYPE)->sole();
    $unentitledWarehouse = operationsWarehouse($unentitled, 'NO-FEATURE');
    $unentitledPart = operationsPart($unentitled, operationsCategory($unentitled));
    DB::table('warehouses')->where('id', $unentitledWarehouse)->update(['created_at' => $today]);
    DB::table('parts')->where('id', $unentitledPart)->update(['created_at' => $today]);

    return [
        'admin_email' => $admin->email, 'officer_email' => $officer->email, 'revoked_email' => $revoked->email,
        'manager_email' => $manager->email, 'forced_email' => $forced->email,
        'foreign_email' => operationsUser($foreign, UserRole::CompanyAdmin, $password)->email,
        'expired_email' => operationsUser($expired, UserRole::CompanyAdmin, $password)->email,
        'unentitled_email' => operationsUser($unentitled, UserRole::CompanyAdmin, $password)->email,
        'platform_email' => operationsUser(null, UserRole::SuperAdmin, $password)->email,
        'main_subscription' => $subscription->id, 'warehouse_id' => $assigned, 'other_warehouse' => $other,
        'inactive_warehouse' => $inactive, 'foreign_warehouse' => operationsWarehouse($foreign, 'FOREIGN'),
        'own_part' => $part, 'zero_part' => $zero, 'new_part' => $new, 'inactive_part' => $inactivePart,
        'foreign_part' => operationsPart($foreign, operationsCategory($foreign)), 'supplier_id' => $supplier,
        'unlinked_supplier' => $blank, 'foreign_supplier' => operationsSupplier($foreign, 'FOREIGN'),
        'unentitled_warehouse' => $unentitledWarehouse, 'unentitled_part' => $unentitledPart,
        'alert_id' => $notice->id, 'company_id' => $company->id, 'admin_id' => $admin->id,
    ];
}

function intelligenceState(array $ids): array
{
    $protected = operationsHistoryState();
    unset($protected['replenishment_settings']);
    $settings = DB::table('replenishment_settings')->where(['warehouse_id' => $ids['warehouse_id'], 'part_id' => $ids['zero_part']])
        ->first(['minimum_stock', 'safety_stock', 'target_coverage_days', 'preferred_supplier_id']);
    $alert = DB::table('notifications')->find($ids['alert_id']);

    return [
        'protected' => $protected, 'settings' => $settings, 'alert_read' => $alert->read_at !== null,
        'alert_count' => DB::table('notifications')->where('type', InventoryIntelligenceAlertService::TYPE)->count(),
        'alert_id' => $alert->id, 'alert_resolved' => $alert->resolved_at !== null,
        'settings_count' => DB::table('replenishment_settings')->where(['warehouse_id' => $ids['warehouse_id'], 'part_id' => $ids['zero_part']])->count(),
        'new_part_settings' => isset($ids['new_part'])
            ? DB::table('replenishment_settings')->where(['warehouse_id' => $ids['warehouse_id'], 'part_id' => $ids['new_part']])->count() : null,
        'subscription_status' => DB::table('subscriptions')->where('id', $ids['main_subscription'])->value('status'),
    ];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        [, $proof] = companyTestBoot();
        $result = match ($argv[1] ?? 'verify') {
            'verify' => $proof,
            'seed' => DB::transaction(function () {
                operationsEmpty();
                $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

                return intelligenceFixtures($input['fixture_password']);
            }),
            'state' => intelligenceState(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR)),
            'cleanup' => (function () {
                operationsCleanup();

                return ['clean' => true];
            })(),
            default => throw new InvalidArgumentException('Unknown Intelligence fixture action.'),
        };
        echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Isolated Intelligence fixture command failed: '.get_class($error).PHP_EOL);
        exit(1);
    }
}
