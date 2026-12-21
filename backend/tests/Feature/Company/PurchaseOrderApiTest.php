<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class PurchaseOrderApiTest extends InventoryApiTestCase
{
    private const PATH = '/api/company/purchase-orders';

    public function test_order_lifecycle_freezes_prices_and_never_posts_stock(): void
    {
        [, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        $body = $this->body($warehouse, $supplier, $part, ' po-104 ');
        $created = $this->send('POST', self::PATH, $body)->assertCreated()
            ->assertJsonPath('data.order_number', 'PO-104')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.currency', 'JOD')->assertJsonPath('data.total', '38.900')
            ->assertJsonPath('data.items.0.unit_cost', '19.450')->assertJsonPath('data.items.0.accepted_quantity', 0);
        $order = $created->json('data');
        $path = self::PATH.'/'.$order['id'];
        $created->assertHeader('Location', url($path));
        $this->send('GET', self::PATH.'?status=draft&order_number=po-104&per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.total', '38.900')->assertJsonMissingPath('data.0.items');
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.revision', $order['revision']);

        DB::table('supplier_parts')->where('supplier_id', $supplier)->update(['unit_cost' => '24.125']);
        $changed = $this->send('PATCH', $path, [
            'revision' => $order['revision'], 'notes' => "  Draft\r\nnote ",
            'items' => [['part_id' => (string) $part, 'ordered_quantity' => 3]],
        ])->assertOk()->assertJsonPath('data.total', '58.350')->assertJsonPath('data.notes', "Draft\nnote")
            ->assertJsonPath('data.items.0.id', $order['items'][0]['id'])->json('data');
        $this->send('PATCH', $path, ['revision' => $order['revision'], 'notes' => 'stale'])->assertConflict()
            ->assertJsonPath('code', 'procurement_revision_conflict');
        $pending = $this->action($changed, 'submit')->assertOk()->assertJsonPath('data.status', 'pending_approval')->json('data');
        $this->send('PATCH', $path, ['revision' => $pending['revision'], 'notes' => 'too late'])->assertConflict();
        $approved = $this->action($pending, 'approve')->assertOk()->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approved_by', (string) $admin->id)->assertJsonPath('data.total', '58.350')->json('data');
        $this->assertNotNull($approved['approved_at']);
        $this->action($pending, 'approve')->assertConflict()->assertJsonPath('code', 'purchase_order_status_conflict');
        $this->send('PATCH', $path, ['revision' => $approved['revision'], 'notes' => 'too late'])->assertConflict();
        $ordered = $this->action($approved, 'mark-ordered')->assertOk()->assertJsonPath('data.status', 'ordered')->json('data');
        $this->assertNotNull($ordered['ordered_at']);
        $cancelled = $this->action($ordered, 'cancel', ['cancellation_reason' => 'Remainder no longer needed'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.approved_at', $approved['approved_at'])
            ->assertJsonPath('data.items.0.outstanding_quantity', 0)->assertJsonPath('data.items.0.unfulfilled_quantity', 3)->json('data');
        $this->action($cancelled, 'cancel', ['cancellation_reason' => 'Different'])->assertConflict();
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_rejection_is_terminal_and_requires_a_reason(): void
    {
        [, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        $order = $this->createOrder($warehouse, $supplier, $part);
        $this->action($order, 'mark-ordered')->assertConflict();
        $pending = $this->action($order, 'submit')->assertOk()->json('data');
        $this->action($pending, 'reject', ['rejection_reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors('rejection_reason');
        $rejected = $this->action($pending, 'reject', ['rejection_reason' => 'Budget'])->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'Budget')
            ->assertJsonPath('data.approved_by', null)->json('data');
        $this->action($rejected, 'approve')->assertConflict();
    }

    public function test_tenant_scope_assignment_and_effective_permissions(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        [, $otherAdmin, $foreignWarehouse, $foreignSupplier, $foreignPart] = $this->supply();
        $this->send('GET', self::PATH)->assertUnauthorized();
        $this->login($otherAdmin);
        $foreign = $this->createOrder($foreignWarehouse, $foreignSupplier, $foreignPart);
        $this->login($admin);
        $this->send('GET', self::PATH.'/'.$foreign['id'])->assertNotFound();
        $this->send('POST', self::PATH, $this->body($warehouse, $foreignSupplier, $part))->assertNotFound();
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $foreignPart))->assertNotFound();
        $this->send('POST', self::PATH, $this->body($foreignWarehouse, $supplier, $part))->assertNotFound();
        $order = $this->createOrder($warehouse, $supplier, $part);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $this->login($officer);
        $this->send('GET', self::PATH)->assertOk()->assertJsonPath('meta.total', 0);
        $this->send('GET', self::PATH.'/'.$order['id'])->assertNotFound();
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part, 'OFFICER-1'))->assertForbidden();
        $this->assign($officer, $warehouse, $admin);
        $this->send('GET', self::PATH.'/'.$order['id'])->assertOk()->assertJsonMissingPath('data.items.0.reserved_quantity');
        $this->action($order, 'submit')->assertForbidden();
        $owned = $this->createOrder($warehouse, $supplier, $part, 'OFFICER-1');
        $this->send('PATCH', self::PATH.'/'.$owned['id'], ['revision' => $owned['revision'], 'notes' => 'No grant'])->assertForbidden();
        app(PermissionService::class)->grant($admin, $officer, 'company.purchase_orders.manage');
        $owned = $this->send('PATCH', self::PATH.'/'.$owned['id'], ['revision' => $owned['revision'], 'notes' => 'Grant'])->assertOk()->json('data');
        $pending = $this->action($owned, 'submit')->assertOk()->json('data');
        $this->action($pending, 'approve')->assertForbidden();
        app(PermissionService::class)->revoke($admin, $officer, 'company.purchase_orders.view');
        $this->send('GET', self::PATH)->assertForbidden()->assertJsonPath('code', 'permission_denied');
        $this->login($this->account($company, UserRole::WarehouseManager));
        $this->send('GET', self::PATH)->assertOk()->assertJsonPath('meta.total', 0);
        $this->login($this->account($company, UserRole::WarehouseEmployee));
        $this->send('GET', self::PATH)->assertForbidden();
    }

    public function test_quantity_currency_precision_and_duplicate_input_validation(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        foreach ([0, 4294967296, '2', true] as $quantity) {
            $body = $this->body($warehouse, $supplier, $part);
            $body['items'][0]['ordered_quantity'] = $quantity;
            $this->send('POST', self::PATH, $body)->assertUnprocessable()->assertJsonValidationErrors('items.0.ordered_quantity');
        }
        $body = $this->body($warehouse, $supplier, $part);
        $this->send('POST', self::PATH, $body + ['currency' => 'USD'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        $bad = $body;
        $bad['items'][0]['unit_cost'] = '0.1234';
        $this->send('POST', self::PATH, $bad)->assertUnprocessable()->assertJsonValidationErrors('items.0');
        $bad = $body;
        $bad['warehouse_id'] = '9223372036854775808';
        $this->send('POST', self::PATH, $bad)->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
        $bad = $body;
        $bad['items'][] = $bad['items'][0];
        $this->send('POST', self::PATH, $bad)->assertUnprocessable()->assertJsonValidationErrors('items.0.part_id');
        $bad = $body;
        $bad['items'] = (object) $body['items'];
        $this->send('POST', self::PATH, $bad)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->send('GET', self::PATH.'?per_page=101&junk=1')->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'junk']);
        $this->assertDatabaseCount('purchase_orders', 0);

        DB::table('supplier_parts')->where('supplier_id', $supplier)->update(['unit_cost' => '999999999.999']);
        $body['items'][0]['ordered_quantity'] = 4294967295;
        $this->send('POST', self::PATH, $body)->assertCreated()->assertJsonPath('data.total', '4294967294995705032.705');
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part, ' po-1 '))->assertConflict()
            ->assertJsonPath('code', 'purchase_order_number_exists');
        $company->forceFill(['currency' => 'J0D'])->save();
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part, 'PO-2'))->assertConflict()
            ->assertJsonPath('code', 'purchase_currency_conflict');
    }

    public function test_eligibility_is_rechecked_before_submission_and_approval(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        $orphan = $this->part($company);
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $orphan))->assertConflict()
            ->assertJsonPath('code', 'supplier_part_ineligible');
        $supply = DB::table('supplier_parts')->where('supplier_id', $supplier)->where('part_id', $part);
        $supply->update(['minimum_order_quantity' => 5]);
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part))->assertConflict()
            ->assertJsonPath('code', 'purchase_minimum_not_met');
        $supply->update(['minimum_order_quantity' => 1]);
        DB::table('suppliers')->where('id', $supplier)->update(['is_active' => false]);
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part))->assertConflict()->assertJsonPath('code', 'supplier_inactive');
        DB::table('suppliers')->where('id', $supplier)->update(['is_active' => true]);
        DB::table('parts')->where('id', $part)->update(['is_active' => false]);
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part))->assertConflict()->assertJsonPath('code', 'part_inactive');
        DB::table('parts')->where('id', $part)->update(['is_active' => true]);
        DB::table('warehouses')->where('id', $warehouse->id)->update(['is_active' => false]);
        $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part))->assertForbidden();
        DB::table('warehouses')->where('id', $warehouse->id)->update(['is_active' => true]);
        $order = $this->createOrder($warehouse, $supplier, $part);
        $supply->update(['is_active' => false]);
        $this->action($order, 'submit')->assertConflict()->assertJsonPath('code', 'supplier_part_ineligible');
        $supply->update(['is_active' => true]);
        $pending = $this->action($order, 'submit')->assertOk()->json('data');
        $supply->update(['minimum_order_quantity' => 5]);
        $this->action($pending, 'approve')->assertConflict()->assertJsonPath('code', 'purchase_minimum_not_met');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order['id'], 'status' => 'pending_approval', 'approved_by' => null]);
        $this->send('PATCH', '/api/company/suppliers/'.$supplier.'/deactivate')->assertConflict()->assertJsonPath('code', 'supplier_has_open_purchase_orders');
        $this->send('PATCH', '/api/company/parts/'.$part.'/deactivate')->assertConflict()->assertJsonPath('code', 'part_has_open_purchase_orders');
    }

    public function test_a_draft_supplier_change_reprices_retained_lines_and_keeps_currency_frozen(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $otherSupplier = DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Replacement supplier',
            'code' => 'OTHER-FIXTURE', 'phone' => '0000000000']);
        $this->terms($company, $otherSupplier, $part);
        $price = DB::table('supplier_parts')->where('supplier_id', $otherSupplier);
        $price->update(['unit_cost' => '25.005']);
        $this->login($admin);
        $order = $this->createOrder($warehouse, $supplier, $part);
        $path = self::PATH.'/'.$order['id'];
        $company->forceFill(['currency' => 'USD'])->save();
        $this->send('PATCH', $path, ['revision' => $order['revision'], 'supplier_id' => (string) $otherSupplier])
            ->assertConflict()->assertJsonPath('code', 'purchase_currency_conflict');
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.revision', $order['revision']);
        $company->forceFill(['currency' => 'JOD'])->save();
        $replacement = $this->send('PATCH', $path, ['revision' => $order['revision'], 'supplier_id' => (string) $otherSupplier])
            ->assertOk()->assertJsonPath('data.items.0.id', $order['items'][0]['id'])->assertJsonPath('data.total', '50.010')->json('data');
        $newPart = $this->part($company);
        $this->terms($company, $otherSupplier, $newPart);
        $this->send('PATCH', $path, ['revision' => $replacement['revision'], 'items' => [['part_id' => (string) $newPart, 'ordered_quantity' => 2]]])
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.part_id', (string) $newPart);
        $this->assertDatabaseMissing('purchase_order_items', ['id' => $order['items'][0]['id']]);
    }

    public function test_partial_cancellation_retains_confirmed_history_and_blocks_draft_shipments(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        $order = $this->createOrder($warehouse, $supplier, $part);
        $path = self::PATH.'/'.$order['id'];
        $line = $order['items'][0]['id'];
        DB::table('purchase_orders')->where('id', $order['id'])->update(['status' => 'partially_received']);
        DB::table('purchase_order_items')->where('id', $line)->update(['received_quantity' => 1]);
        $confirmed = $this->shipment($company, $admin, $order, 'confirmed', 'HISTORICAL');
        DB::table('shipment_items')->insert(['company_id' => $company->id, 'shipment_id' => $confirmed,
            'purchase_order_item_id' => $line, 'received_quantity' => 2, 'rejected_quantity' => 1]);
        $draft = $this->shipment($company, $admin, $order, 'draft', 'UNFINISHED');
        DB::table('shipment_items')->insert(['company_id' => $company->id, 'shipment_id' => $draft,
            'purchase_order_item_id' => $line, 'received_quantity' => 1]);
        $detail = $this->send('GET', $path)->assertOk()->assertJsonPath('data.items.0.gross_received_quantity', '2')
            ->assertJsonPath('data.items.0.rejected_quantity', '1')->assertJsonPath('data.items.0.accepted_quantity', 1)
            ->assertJsonPath('data.items.0.available_to_receive_quantity', 0)->json('data');
        $reason = ['cancellation_reason' => 'Close remainder'];
        $this->action($detail, 'cancel', $reason)->assertConflict()->assertJsonPath('code', 'purchase_order_has_unfinished_shipments');
        DB::table('shipments')->where('id', $draft)->update(['status' => 'cancelled']);
        $this->action($detail, 'cancel', $reason)->assertOk()->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.items.0.accepted_quantity', 1)->assertJsonPath('data.items.0.unfulfilled_quantity', 1)
            ->assertJsonPath('data.items.0.outstanding_quantity', 0)->assertJsonPath('data.items.0.reserved_quantity', '0');
        $this->assertDatabaseHas('shipments', ['id' => $confirmed, 'status' => 'confirmed']);
        $this->assertDatabaseCount('shipment_items', 2);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_a_failure_on_the_second_line_rolls_back_the_header_and_first_line(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $second = $this->part($company);
        $this->terms($company, $supplier, $second);
        $this->login($admin);
        $attempted = 0;
        PurchaseOrderItem::creating(function (PurchaseOrderItem $item) use ($second, &$attempted): void {
            $attempted++;
            if ($item->part_id === $second) {
                throw new RuntimeException('Controlled second line failure.');
            }
        });
        $body = $this->body($warehouse, $supplier, $part);
        $body['items'][] = ['part_id' => (string) $second, 'ordered_quantity' => 2];
        $this->send('POST', self::PATH, $body)->assertInternalServerError()->assertExactJson(['message' => 'Server error.']);
        $this->assertSame(2, $attempted);
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_items', 0);
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_a_legacy_shipment_cannot_make_another_order_line_mutable(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        $this->login($admin);
        $order = $this->createOrder($warehouse, $supplier, $part);
        $other = $this->createOrder($warehouse, $supplier, $part, 'OTHER-ORDER');
        $shipment = $this->shipment($company, $admin, $other, 'confirmed', 'INCONSISTENT-LEGACY');
        DB::table('shipment_items')->insert(['company_id' => $company->id, 'shipment_id' => $shipment,
            'purchase_order_item_id' => $order['items'][0]['id'], 'received_quantity' => 1]);
        $this->send('PATCH', self::PATH.'/'.$order['id'], ['revision' => $order['revision'], 'notes' => 'Changed'])
            ->assertConflict()->assertJsonPath('code', 'procurement_integrity_conflict');
        $this->assertDatabaseHas('purchase_order_items', ['id' => $order['items'][0]['id'], 'received_quantity' => 0]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order['id'], 'notes' => null]);
        $this->assertDatabaseCount('shipment_items', 1);
    }

    public function test_purchasing_officer_hands_approved_order_to_warehouse_roles_without_posting_stock(): void
    {
        [$company, $admin, $warehouse, $supplier, $part] = $this->supply();
        [, , , $foreignSupplier] = $this->supply();
        [, $shelf] = $this->location($warehouse);
        $this->balance($company, $part, $shelf, 5);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $manager = $this->account($company, UserRole::WarehouseManager);
        foreach ([$officer, $employee, $manager] as $actor) {
            $this->assign($actor, $warehouse, $admin);
        }
        $otherWarehouse = $this->warehouse($company);
        $permissions = app(PermissionService::class);
        $this->login($officer);
        $this->send('GET', "/api/company/suppliers/$foreignSupplier")->assertNotFound();
        $supplierPath = "/api/company/suppliers/$supplier";
        $this->send('PATCH', $supplierPath, ['notes' => 'Verified contact'])->assertOk();
        $permissions->revoke($admin, $officer, 'company.suppliers.manage');
        $this->send('GET', "$supplierPath/parts")->assertOk();
        $this->send('PATCH', $supplierPath, ['notes' => 'Denied'])->assertForbidden();
        $this->send('PATCH', "$supplierPath/parts/$part", ['unit_cost' => '21.000'])->assertForbidden();
        $permissions->resetOverride($admin, $officer, 'company.suppliers.manage');
        $permissions->revoke($admin, $officer, 'company.suppliers.view');
        $this->send('GET', $supplierPath)->assertForbidden();
        $this->send('GET', "$supplierPath/parts")->assertForbidden();
        $permissions->resetOverride($admin, $officer, 'company.suppliers.view');

        $this->send('POST', self::PATH, $this->body($otherWarehouse, $supplier, $part))->assertForbidden();
        $draft = $this->createOrder($warehouse, $supplier, $part, 'CROSS-ROLE');
        $line = $draft['items'][0]['id'];
        $pending = $this->action($draft, 'submit')->assertOk()->assertJsonPath('data.status', 'pending_approval')->json('data');
        $this->action($pending, 'approve')->assertForbidden();
        $this->action($pending, 'reject', ['rejection_reason' => 'Not authorized'])->assertForbidden();
        $this->action($pending, 'cancel', ['cancellation_reason' => 'Not authorized'])->assertForbidden();
        $this->login($admin);
        $approved = $this->action($pending, 'approve')->assertOk()->assertJsonPath('data.status', 'approved')->json('data');
        $this->login($officer);
        $this->action($approved, 'mark-ordered')->assertForbidden();
        $permissions->grant($admin, $officer, 'company.purchase_orders.manage');
        $ordered = $this->action($approved, 'mark-ordered')->assertOk()->assertJsonPath('data.status', 'ordered')->json('data');
        $permissions->revoke($admin, $officer, 'company.purchase_orders.manage');
        $this->action($ordered, 'cancel', ['cancellation_reason' => 'Revoked'])->assertForbidden();
        $shipments = '/api/company/shipments';
        $arrival = ['purchase_order_id' => $ordered['id'], 'shipment_number' => 'CROSS-ROLE-ARRIVAL'];
        $this->send('POST', $shipments, $arrival)->assertForbidden();
        $this->send('POST', '/receipts', ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 1, 'notes' => 'Denied'],
            'c180fd3f-ea93-4295-9566-fe13d5127623')->assertForbidden();

        $this->login($employee);
        $shipment = $this->send('POST', $shipments, $arrival)->assertCreated()->json('data');
        $path = $shipments.'/'.$shipment['id'];
        $this->send('GET', $path.'/worksheet')->assertOk()->assertJsonPath('data.lines.0.available_to_receive_quantity', 2);
        $shipment = $this->send('PUT', $path.'/inspection', ['revision' => $shipment['revision'], 'items' => [[
            'purchase_order_item_id' => $line, 'received_quantity' => 2, 'rejected_quantity' => 0,
        ]]])->assertOk()->json('data');
        $shipment = $this->send('PUT', $path.'/allocations', ['revision' => $shipment['revision'], 'allocations' => [[
            'shipment_item_id' => $shipment['items'][0]['id'], 'shelf_id' => (string) $shelf, 'quantity' => 2,
        ]]])->assertOk()->json('data');
        $confirmation = ['revision' => $shipment['revision']];
        $this->send('PUT', $path.'/confirmation', $confirmation)->assertForbidden();
        $this->assertDatabaseCount('stock_movements', 0);

        $this->login($manager);
        $original = $this->send('PUT', $path.'/confirmation', $confirmation)->assertOk()
            ->assertJsonPath('meta.replayed', false)->assertJsonPath('data.movements.0.destination_quantity_before', 5)
            ->assertJsonPath('data.movements.0.destination_quantity_after', 7)->json('data');
        $retry = $this->send('PUT', $path.'/confirmation', $confirmation)->assertOk()->assertJsonPath('meta.replayed', true)->json('data');
        $this->assertSame($original, $retry);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('inventory', ['shelf_id' => $shelf, 'part_id' => $part, 'quantity' => 7]);

        $this->login($officer);
        $this->send('GET', $path)->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->send('GET', $path.'/worksheet')->assertForbidden();
        $this->send('PUT', $path.'/confirmation', $confirmation)->assertForbidden();
        $this->send('GET', '/summary?warehouse_id='.$warehouse->id.'&part_id='.$part)->assertOk()->assertJsonPath('data.units_on_hand', '7');
        $this->send('GET', self::PATH.'/'.$ordered['id'])->assertOk()->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.items.0.accepted_quantity', 2)->assertJsonMissingPath('data.items.0.reserved_quantity');
    }

    private function supply(): array
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $warehouse = $this->warehouse($company);
        $supplier = DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Test supplier', 'code' => 'FIXTURE', 'phone' => '0000000000']);
        $part = $this->part($company);
        $this->terms($company, $supplier, $part);

        return [$company, $admin, $warehouse, $supplier, $part];
    }

    private function terms(Company $company, int $supplier, int $part): void
    {
        DB::table('supplier_parts')->insert(['company_id' => $company->id, 'supplier_id' => $supplier, 'part_id' => $part, 'unit_cost' => '19.450']);
    }

    private function body(Warehouse $warehouse, int $supplier, int $part, string $number = 'PO-1'): array
    {
        return ['order_number' => $number, 'warehouse_id' => (string) $warehouse->id, 'supplier_id' => (string) $supplier,
            'items' => [['part_id' => (string) $part, 'ordered_quantity' => 2]]];
    }

    private function createOrder(Warehouse $warehouse, int $supplier, int $part, string $number = 'PO-1'): array
    {
        return $this->send('POST', self::PATH, $this->body($warehouse, $supplier, $part, $number))->assertCreated()->json('data');
    }

    private function action(array $order, string $action, array $fields = []): TestResponse
    {
        return $this->send('POST', self::PATH.'/'.$order['id'].'/'.$action, $fields + ['revision' => $order['revision']]);
    }

    private function shipment(Company $company, User $admin, array $order, string $status, string $number): int
    {
        return DB::table('shipments')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order['id'], 'shipment_number' => $number,
            'status' => $status, 'arrived_at' => now(), 'received_by' => $admin->id]);
    }
}
