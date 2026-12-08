<?php

namespace Tests\Feature\Company;

use App\Enums\{SubscriptionStatus, UserRole};
use App\Models\StockMovement;
use App\Services\PermissionService;
use Illuminate\Support\Facades\{DB, Event};
use Illuminate\Support\Str;
use RuntimeException;

class InventoryWriteApiTest extends InventoryApiTestCase
{
    public function test_opening_stock_is_atomic_at_the_unsigned_limit_and_replays_the_committed_receipt(): void
    {
        $company = $this->operationalCompany();
        $actor = $this->account($company);
        $warehouse = $this->warehouse($company);
        [$floor, $shelf] = $this->location($warehouse);
        [, $otherShelf] = $this->location($warehouse);
        $part = $this->part($company);
        $command = ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 4294967295, 'notes' => "  count\r\nverified  "];
        $key = (string) Str::uuid();

        $this->login($actor);
        $first = $this->send('POST', '/opening-stock', $command, strtoupper($key))->assertCreated()
            ->assertJsonPath('data.movement_type', 'opening_balance')->assertJsonPath('data.performed_by', (string) $actor->id)
            ->assertJsonPath('data.from_shelf_id', null)->assertJsonPath('data.source_quantity_before', null)
            ->assertJsonPath('data.to_shelf_id', (string) $shelf)->assertJsonPath('data.destination_quantity_before', 0)
            ->assertJsonPath('data.destination_quantity_after', 4294967295)->assertJsonPath('data.notes', "count\nverified")
            ->assertJsonMissingPath('data.idempotency_key')->assertJsonMissingPath('data.to_shelf');
        $id = $first->json('data.id');
        $first->assertHeader('Location', "/api/company/inventory/movements/$id");
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 4294967295]);
        $this->assertDatabaseHas('stock_movements', ['id' => $id, 'idempotency_key' => $key, 'shipment_allocation_id' => null]);
        DB::table('inventory')->where('part_id', $part)->update(['quantity' => 10]);
        $this->send('POST', '/opening-stock', array_replace($command, ['notes' => "count\nverified"]), $key)
            ->assertOk()->assertExactJson($first->json());
        foreach ([
            ['quantity' => 7], ['shelf_id' => $otherShelf], ['notes' => 'A different note'], ['part_id' => $this->part($company)],
        ] as $difference) {
            $this->send('POST', '/opening-stock', array_replace($command, $difference), $key)
                ->assertConflict()->assertJsonPath('code', 'inventory_idempotency_conflict')->assertJsonMissingPath('data');
        }
        $this->login($this->account($company));
        $this->send('POST', '/opening-stock', $command, $key)->assertConflict()->assertJsonPath('code', 'inventory_idempotency_conflict');
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 10]);
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->send('PATCH', "/movements/$id", ['quantity' => 3])->assertMethodNotAllowed();
        $this->send('DELETE', "/movements/$id")->assertMethodNotAllowed();
        $this->send('GET', "/movements/$id")->assertOk()->assertJsonPath('data.quantity', 4294967295);
        $this->send('PATCH', "/api/company/warehouses/{$warehouse->id}/floors/$floor/shelves/$shelf/deactivate")
            ->assertConflict()->assertJsonPath('code', 'location_has_stock');
        $this->send('PATCH', "/api/company/parts/$part/deactivate")
            ->assertConflict()->assertJsonPath('code', 'part_has_stock');
    }

    public function test_opening_history_closes_the_pair_and_operational_use_closes_the_part_window(): void
    {
        $company = $this->operationalCompany();
        $actor = $this->account($company);
        $warehouse = $this->warehouse($company);
        [, $initial] = $this->location($warehouse);
        [, $virgin] = $this->location($warehouse);
        [, $history] = $this->location($warehouse);
        [, $zero] = $this->location($warehouse);
        $part = $this->part($company);
        $this->movement($actor, $part, ['to_shelf_id' => $history]);
        $this->balance($company, $part, $zero, 0);
        $this->login($actor);

        foreach ([$history, $zero] as $shelf) {
            $this->send('POST', '/opening-stock', $this->command($part, $shelf), (string) Str::uuid())
                ->assertConflict()->assertJsonPath('code', 'inventory_opening_not_allowed');
        }
        foreach ([$initial, $virgin] as $shelf) {
            $this->send('POST', '/opening-stock', $this->command($part, $shelf), (string) Str::uuid())->assertCreated();
        }
        $this->movement($actor, $part, ['movement_type' => 'issue', 'from_shelf_id' => $initial, 'issue_reason' => 'demand']);
        [, $closed] = $this->location($warehouse);
        $this->send('POST', '/opening-stock', $this->command($part, $closed), (string) Str::uuid())
            ->assertConflict()->assertJsonPath('code', 'inventory_opening_not_allowed');
        $this->assertDatabaseCount('inventory', 3);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_writes_and_replays_recheck_permissions_assignment_and_subscription(): void
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $manager = $this->account($company, UserRole::WarehouseManager);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $warehouse = $this->warehouse($company);
        [, $shelf] = $this->location($warehouse);
        $part = $this->part($company);
        $data = $this->command($part, $shelf);
        $key = (string) Str::uuid();

        $this->send('POST', '/opening-stock', $data, $key)->assertUnauthorized();
        $this->assign($employee, $warehouse, $admin);
        $this->login($employee);
        $this->send('POST', '/opening-stock', $data, $key)->assertForbidden();
        $this->login($manager);
        $this->send('POST', '/opening-stock', $data, $key)->assertForbidden();
        $this->assign($manager, $warehouse, $admin);
        app(PermissionService::class)->revoke($admin, $manager, 'company.inventory.view');
        $this->send('POST', '/opening-stock', $data, $key)->assertCreated()->assertHeaderMissing('Location');
        $this->send('POST', '/opening-stock', $data, $key)->assertOk()->assertHeaderMissing('Location');
        $this->send('GET', '/movements')->assertForbidden();

        DB::table('warehouse_users')->where('user_id', $manager->id)->delete();
        $this->send('POST', '/opening-stock', $data, $key)->assertForbidden();
        $this->assign($manager, $warehouse, $admin);
        app(PermissionService::class)->revoke($admin, $manager, 'company.inventory.adjust');
        $this->send('POST', '/opening-stock', $data, $key)->assertForbidden();
        $this->login($admin);
        DB::table('subscriptions')->where('company_id', $company->id)->update(['status' => SubscriptionStatus::Cancelled->value]);
        $this->send('POST', '/opening-stock', $data, $key)->assertForbidden()->assertJsonPath('code', 'subscription_inactive');
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_opening_rejects_invalid_fields_foreign_resources_and_inactive_ancestors(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        $warehouse = $this->warehouse($company);
        [, $shelf] = $this->location($warehouse);
        [, $inactiveShelf] = $this->location($warehouse, shelfActive: false);
        [, $inactiveFloor] = $this->location($warehouse, floorActive: false);
        [, $inactiveWarehouse] = $this->location($this->warehouse($company, false));
        $foreign = $this->operationalCompany();
        [, $foreignShelf] = $this->location($this->warehouse($foreign));
        $part = $this->part($company);
        $data = $this->command($part, $shelf);
        $key = (string) Str::uuid();

        $this->send('POST', '/opening-stock', $data)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->send('POST', '/opening-stock', $data, 'invalid')->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        foreach ([0, -1, 1.5, '10', 4294967296] as $invalid) {
            $this->send('POST', '/opening-stock', array_replace($data, ['quantity' => $invalid]), $key)
                ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        $this->send('POST', '/opening-stock', $data + ['company_id' => $foreign->id, 'performed_by' => 1, 'idempotency_key' => $key], $key)
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'performed_by', 'idempotency_key']);
        $this->send('POST', '/opening-stock', $this->command($part, $foreignShelf), $key)->assertNotFound();
        $this->send('POST', '/opening-stock', $this->command($this->part($foreign), $shelf), $key)->assertNotFound();
        foreach ([$inactiveShelf, $inactiveFloor, $inactiveWarehouse] as $inactive) {
            $this->send('POST', '/opening-stock', $this->command($part, $inactive), $key)->assertForbidden();
        }
        foreach ([$this->part($company, active: false), $this->part($company, categoryActive: false)] as $inactive) {
            $this->send('POST', '/opening-stock', $this->command($inactive, $shelf), $key)
                ->assertConflict()->assertJsonPath('code', 'inventory_part_inactive');
        }
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_insert_failure_rolls_back_the_balance_and_the_key_can_be_retried(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        [, $shelf] = $this->location($this->warehouse($company));
        $part = $this->part($company);
        $data = $this->command($part, $shelf);
        $key = (string) Str::uuid();
        $fail = true;
        Event::listen('eloquent.creating: '.StockMovement::class, function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Disposable insert failure.');
            }
        });
        $this->send('POST', '/opening-stock', $data, $key)->assertServerError();
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $fail = false;
        $this->send('POST', '/opening-stock', $data, $key)->assertCreated();
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 7]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    private function command(int $part, int $shelf): array
    {
        return ['part_id' => $part, 'shelf_id' => $shelf, 'quantity' => 7];
    }
}
