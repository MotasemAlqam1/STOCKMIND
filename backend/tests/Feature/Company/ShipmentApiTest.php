<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\StockMovement;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Ramsey\Uuid\Uuid;
use RuntimeException;

class ShipmentApiTest extends InventoryApiTestCase
{
    private const PATH = '/api/company/shipments';

    public function test_partial_shipments_post_only_accepted_units_and_recover_the_original_receipt(): void
    {
        [$company, $admin, $warehouse, $part, $order, $line, $shelf, $other] = $this->fixture();
        $this->login($admin);
        $this->send('GET', self::PATH.'/order-options?purchase_order_id='.$order)->assertOk()
            ->assertJsonPath('data.0.items.0.outstanding_quantity', 10)->assertJsonMissingPath('data.0.supplier_id');
        $shipment = $this->arrival($order, ' packing-9 ');
        $this->assertSame('PACKING-9', $shipment['shipment_number']);
        $this->send('POST', self::PATH, ['purchase_order_id' => (string) $order, 'shipment_number' => 'PACKING-9'])
            ->assertConflict()->assertJsonPath('code', 'shipment_number_exists');
        $this->send('GET', self::PATH.'?status=draft&shipment_number=packing-9')->assertOk()->assertJsonPath('meta.total', 1);
        $this->change($shipment, 'confirmation')->assertConflict()->assertJsonPath('code', 'shipment_inspection_required');
        DB::table('shipments')->where('id', $shipment['id'])->update(['arrived_at' => '2026-01-01 00:00:00']);
        $shipment = $this->send('GET', self::PATH.'/'.$shipment['id'])->assertOk()->json('data');
        $edited = $this->send('PATCH', self::PATH.'/'.$shipment['id'], ['revision' => $shipment['revision'], 'notes' => " Intake\r\ncheck "])
            ->assertOk()->assertJsonPath('data.notes', "Intake\ncheck")->assertJsonPath('data.arrived_at', $shipment['arrived_at'])->json('data');
        $this->change($shipment, 'inspection', $this->counts($line, 6, 2))->assertConflict()->assertJsonPath('code', 'procurement_revision_conflict');
        $inspected = $this->change($edited, 'inspection', $this->counts($line, 6, 2))->assertOk()->assertJsonPath('data.items.0.accepted_quantity', 4)->json('data');
        $this->change($inspected, 'confirmation')->assertConflict()->assertJsonPath('code', 'shipment_allocation_mismatch');
        $item = $inspected['items'][0]['id'];
        $this->change($inspected, 'allocations', ['allocations' => [$this->allocation($item, $shelf, 5)]])
            ->assertConflict()->assertJsonPath('code', 'shipment_allocation_mismatch');
        $allocated = $this->change($inspected, 'allocations', ['allocations' => [$this->allocation($item, $shelf, 3), $this->allocation($item, $other, 1)]])
            ->assertOk()->assertJsonPath('data.items.0.allocated_quantity', 4)->json('data');
        $this->change($allocated, 'inspection', $this->counts($line, 5, 2))->assertConflict()->assertJsonPath('code', 'shipment_allocation_mismatch');
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->change($allocated, 'confirmation')->assertOk()->assertJsonPath('meta.replayed', false)
            ->assertJsonPath('data.revision', $allocated['revision']);
        $first = $this->send('GET', self::PATH.'/'.$allocated['id'])->assertOk()->json('data.confirmation');
        $retry = $this->change($allocated, 'confirmation')->assertOk()->assertJsonPath('meta.replayed', true)->json('data');
        $this->assertSame($first, $retry);
        $this->send('GET', self::PATH.'/'.$allocated['id'])->assertOk()->assertJsonPath('data.arrived_at', $shipment['arrived_at']);
        $this->change($inspected, 'confirmation')->assertConflict()->assertJsonPath('code', 'shipment_confirmation_conflict');
        $this->change($allocated, 'cancel')->assertConflict()->assertJsonPath('code', 'shipment_status_conflict');
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 3]);
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $other, 'quantity' => 1]);
        foreach ($first['movements'] as $movement) {
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'urn:stockmind:shipment-allocation:v1:'.$company->id.':'.$movement['shipment_allocation_id'])->toString();
            $this->assertDatabaseHas('stock_movements', ['id' => $movement['id'], 'idempotency_key' => $key, 'performed_by' => $admin->id]);
        }
        [, $untouched] = $this->location($warehouse);
        $this->send('POST', '/opening-stock', ['part_id' => $part, 'shelf_id' => $untouched, 'quantity' => 1], Uuid::uuid4()->toString())
            ->assertConflict()->assertJsonPath('code', 'inventory_opening_not_allowed');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'status' => 'partially_received']);
        $next = $this->arrival($order, 'REPLACEMENT');
        $next = $this->change($next, 'inspection', $this->counts($line, 6))->assertOk()->json('data');
        $next = $this->change($next, 'allocations', ['allocations' => [$this->allocation($next['items'][0]['id'], $shelf, 6)]])->assertOk()->json('data');
        $this->change($next, 'confirmation')->assertOk()->assertJsonPath('data.movements.0.destination_quantity_after', 9);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'status' => 'received']);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line, 'received_quantity' => 10, 'unit_cost' => '19.450']);
        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_gross_reservations_cancel_and_all_rejected_confirm_without_stock(): void
    {
        [, $admin, , , $order, $line] = $this->fixture();
        $this->login($admin);
        $a = $this->arrival($order, 'DRAFT-A');
        $b = $this->arrival($order, 'DRAFT-B');
        $this->change($a, 'inspection', ['items' => [[
            'purchase_order_item_id' => (string) $line, 'received_quantity' => 7, 'rejected_quantity' => 7,
        ]]])->assertUnprocessable()->assertJsonValidationErrors('items.0.rejection_reason');
        $a = $this->change($a, 'inspection', $this->counts($line, 7, 7))->assertOk()->json('data');
        $this->change($b, 'inspection', $this->counts($line, 4))->assertConflict()->assertJsonPath('code', 'shipment_receiving_limit_exceeded');
        $b = $this->change($b, 'inspection', $this->counts($line, 3))->assertOk()->json('data');
        $this->send('GET', self::PATH.'/order-options')->assertOk()->assertJsonPath('meta.total', 0);
        $this->send('POST', self::PATH, ['purchase_order_id' => (string) $order, 'shipment_number' => 'NO-CAPACITY'])
            ->assertConflict()->assertJsonPath('code', 'shipment_receiving_limit_exceeded');
        $this->change($b, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.items.0.received_quantity', 3);
        $this->change($a, 'confirmation')->assertOk()->assertJsonPath('data.movements', []);
        $this->change($a, 'confirmation')->assertOk()->assertJsonPath('meta.replayed', true);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'status' => 'ordered']);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line, 'received_quantity' => 0]);
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->send('GET', self::PATH.'/order-options')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_whole_shipment_visibility_and_permissions_cover_all_destinations(): void
    {
        [$company, $admin, $warehouse, , $order, $line, $shelf, $other, $otherWarehouse] = $this->fixture();
        [, $foreign, , , $foreignOrder, , $foreignShelf] = $this->fixture();
        $this->login($admin);
        $this->send('POST', self::PATH, ['purchase_order_id' => (string) $foreignOrder, 'shipment_number' => 'FOREIGN'])->assertNotFound();
        $shipment = $this->arrival($order, 'CROSS-LOCATION');
        $shipment = $this->change($shipment, 'inspection', $this->counts($line, 2))->assertOk()->json('data');
        $item = $shipment['items'][0]['id'];
        $this->change($shipment, 'allocations', ['allocations' => [$this->allocation($item, $foreignShelf, 2)]])->assertNotFound();
        $manager = $this->account($company, UserRole::WarehouseManager);
        $this->assign($manager, $warehouse, $admin);
        $this->login($manager);
        $this->change($shipment, 'allocations', ['allocations' => [$this->allocation($item, $other, 2)]])->assertForbidden();
        $this->login($admin);
        $shipment = $this->change($shipment, 'allocations', ['allocations' => [$this->allocation($item, $shelf, 1), $this->allocation($item, $other, 1)]])
            ->assertOk()->json('data');
        $path = self::PATH.'/'.$shipment['id'];
        $this->login($manager);
        $this->send('GET', self::PATH)->assertOk()->assertJsonPath('meta.total', 0);
        $this->send('GET', $path)->assertNotFound();
        $this->change($shipment, 'confirmation')->assertNotFound();
        $this->assign($manager, $otherWarehouse, $admin);
        $this->send('GET', $path)->assertOk()->assertJsonCount(2, 'data.items.0.allocations');
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $this->assign($employee, $warehouse, $admin);
        $this->assign($employee, $otherWarehouse, $admin);
        $this->login($employee);
        $this->send('GET', $path)->assertOk();
        $this->change($shipment, 'confirmation')->assertForbidden();
        $this->login($manager);
        $this->change($shipment, 'confirmation')->assertOk();
        app(PermissionService::class)->revoke($admin, $manager, 'company.shipments.confirm');
        $this->change($shipment, 'confirmation')->assertForbidden();
        $this->login($admin);
        $this->change($shipment, 'confirmation')->assertConflict()->assertJsonPath('code', 'shipment_confirmation_conflict');
        $this->login($foreign);
        $this->send('GET', $path)->assertNotFound();
    }

    public function test_overflow_and_a_second_ledger_failure_leave_all_confirmation_state_unchanged(): void
    {
        [$company, $admin, , $part, $order, $line, $shelf, $other] = $this->fixture();
        $this->login($admin);
        $shipment = $this->arrival($order, 'ROLLBACK');
        $shipment = $this->change($shipment, 'inspection', $this->counts($line, 4))->assertOk()->json('data');
        $item = $shipment['items'][0]['id'];
        $shipment = $this->change($shipment, 'allocations', ['allocations' => [$this->allocation($item, $shelf, 2), $this->allocation($item, $other, 2)]])
            ->assertOk()->json('data');
        $balance = $this->balance($company, $part, $other, 4294967295);
        $this->change($shipment, 'confirmation')->assertConflict()->assertJsonPath('code', 'inventory_quantity_limit_exceeded');
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        DB::table('inventory')->where('id', $balance)->update(['quantity' => 5]);
        $attempts = 0;
        StockMovement::creating(function () use (&$attempts): void {
            if (++$attempts === 2) {
                throw new RuntimeException('Controlled second movement failure.');
            }
        });
        $this->change($shipment, 'confirmation')->assertInternalServerError()->assertExactJson(['message' => 'Server error.']);
        $this->assertSame(2, $attempts);
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseHas('inventory', ['id' => $balance, 'quantity' => 5]);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('shipments', ['id' => $shipment['id'], 'status' => 'draft', 'confirmed_by' => null]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order, 'status' => 'ordered']);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line, 'received_quantity' => 0]);
        $this->change($shipment, 'confirmation')->assertOk()->assertJsonPath('meta.replayed', false);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    private function fixture(): array
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $warehouse = $this->warehouse($company);
        $otherWarehouse = $this->warehouse($company);
        [, $shelf] = $this->location($warehouse);
        [, $other] = $this->location($otherWarehouse);
        $part = $this->part($company);
        $supplier = DB::table('suppliers')->insertGetId(['company_id' => $company->id, 'name' => 'Supply', 'code' => 'FIXTURE', 'phone' => '0000000000']);
        $order = DB::table('purchase_orders')->insertGetId(['company_id' => $company->id, 'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier, 'created_by' => $admin->id, 'approved_by' => $admin->id, 'approved_at' => now(),
            'ordered_at' => now(), 'order_number' => 'SHIP-PO', 'currency' => 'JOD', 'status' => 'ordered']);
        $line = DB::table('purchase_order_items')->insertGetId(['company_id' => $company->id, 'purchase_order_id' => $order,
            'part_id' => $part, 'ordered_quantity' => 10, 'unit_cost' => '19.450']);

        return [$company, $admin, $warehouse, $part, $order, $line, $shelf, $other, $otherWarehouse];
    }

    private function arrival(int $order, string $number): array
    {
        return $this->send('POST', self::PATH, ['purchase_order_id' => (string) $order, 'shipment_number' => $number])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data');
    }

    private function counts(int $line, int $gross, int $rejected = 0): array
    {
        return ['items' => [['purchase_order_item_id' => (string) $line, 'received_quantity' => $gross, 'rejected_quantity' => $rejected,
            'rejection_reason' => $rejected > 0 ? 'Damaged' : null]]];
    }

    private function allocation(string $item, int $shelf, int $quantity): array
    {
        return ['shipment_item_id' => $item, 'shelf_id' => (string) $shelf, 'quantity' => $quantity];
    }

    private function change(array $shipment, string $action, array $body = []): TestResponse
    {
        return $this->send($action === 'cancel' ? 'POST' : 'PUT', self::PATH.'/'.$shipment['id'].'/'.$action, $body + ['revision' => $shipment['revision']]);
    }
}
