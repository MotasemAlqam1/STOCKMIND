<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\StockMovement;
use App\Services\PermissionService;
use Illuminate\Support\Facades\{DB, Event};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class StockOperationsApiTest extends InventoryApiTestCase
{
    public function test_all_four_operations_update_exact_balances_and_immutable_history(): void
    {
        $company = $this->operationalCompany();
        $actor = $this->account($company);
        $part = $this->part($company);
        [, $source] = $this->location($this->warehouse($company));
        [, $destination] = $this->location($this->warehouse($company));
        [, $unused] = $this->location($this->warehouse($company));
        $this->login($actor);
        $sourceData = ['part_id' => $part, 'shelf_id' => $source];

        $this->stock('receipts', $sourceData + ['quantity' => 12, 'notes' => 'Direct intake'])->assertCreated()
            ->assertJsonPath('data.movement_type', 'receipt')->assertJsonPath('data.destination_quantity_before', 0)
            ->assertJsonPath('data.destination_quantity_after', 12)->assertJsonPath('data.performed_by', (string) $actor->id);
        $this->stock('issues', $sourceData + ['quantity' => 3, 'issue_reason' => 'demand'])->assertCreated()
            ->assertJsonPath('data.source_quantity_before', 12)->assertJsonPath('data.source_quantity_after', 9)
            ->assertJsonPath('data.issue_reason', 'demand')->assertJsonPath('data.destination_quantity_after', null);

        $transfer = $this->stock('transfers', ['part_id' => $part, 'from_shelf_id' => $source, 'to_shelf_id' => $destination, 'quantity' => 4])
            ->assertCreated()->assertJsonPath('data.movement_type', 'transfer')->assertJsonPath('data.from_shelf_id', (string) $source)
            ->assertJsonPath('data.to_shelf_id', (string) $destination)->assertJsonPath('data.source_quantity_before', 9)
            ->assertJsonPath('data.source_quantity_after', 5)->assertJsonPath('data.destination_quantity_before', 0)
            ->assertJsonPath('data.destination_quantity_after', 4)->json('data.id');
        $this->assertDatabaseCount('stock_movements', 3);
        $this->send('GET', "/summary?part_id=$part")->assertOk()->assertJsonPath('data.units_on_hand', '9');

        $this->stock('adjustments', $sourceData + ['quantity' => 5, 'direction' => 'out', 'notes' => 'Count correction'])->assertCreated()
            ->assertJsonPath('data.movement_type', 'adjustment_out')->assertJsonPath('data.source_quantity_after', 0)
            ->assertJsonPath('data.issue_reason', null);
        $this->stock('adjustments', ['part_id' => $part, 'shelf_id' => $destination, 'quantity' => 6, 'direction' => 'in', 'notes' => "  verified\r\ncount  "])
            ->assertCreated()->assertJsonPath('data.movement_type', 'adjustment_in')->assertJsonPath('data.destination_quantity_before', 4)
            ->assertJsonPath('data.destination_quantity_after', 10)->assertJsonPath('data.notes', "verified\ncount");
        $this->stock('issues', ['part_id' => $part, 'shelf_id' => $destination, 'quantity' => 1, 'issue_reason' => 'internal_use'])
            ->assertCreated()->assertJsonPath('data.issue_reason', 'internal_use');
        $this->stock('issues', ['part_id' => $part, 'shelf_id' => $destination, 'quantity' => 1, 'issue_reason' => 'other', 'notes' => 'Inspection sample'])
            ->assertCreated()->assertJsonPath('data.issue_reason', 'other');

        $this->stock('opening-stock', ['part_id' => $part, 'shelf_id' => $unused, 'quantity' => 1])
            ->assertConflict()->assertJsonPath('code', 'inventory_opening_not_allowed');
        $this->assertDatabaseHas('inventory', ['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $source, 'quantity' => 0]);
        $this->assertDatabaseHas('inventory', ['company_id' => $company->id, 'part_id' => $part, 'shelf_id' => $destination, 'quantity' => 8]);
        $this->assertDatabaseHas('stock_movements', ['id' => $transfer, 'performed_by' => $actor->id, 'shipment_allocation_id' => null]);
        $this->assertDatabaseCount('inventory', 2);
        $this->assertDatabaseCount('stock_movements', 7);
        $this->send('GET', "/movements/$transfer")->assertOk()->assertJsonPath('data.destination_quantity_after', 4);
        $this->send('PATCH', "/movements/$transfer", ['quantity' => 1])->assertMethodNotAllowed();
        $this->send('DELETE', "/movements/$transfer")->assertMethodNotAllowed();
    }

    public function test_stock_bounds_keep_both_sides_unchanged_on_any_failed_command(): void
    {
        $company = $this->operationalCompany();
        $part = $this->part($company);
        $warehouse = $this->warehouse($company);
        [, $source] = $this->location($warehouse);
        [, $full] = $this->location($warehouse);
        [, $empty] = $this->location($warehouse);
        $this->balance($company, $part, $source, 4);
        $this->balance($company, $part, $full, 4294967295);
        $this->login($this->account($company));
        $base = ['part_id' => $part, 'quantity' => 1];
        foreach (['receipts' => ['notes' => 'Receiving count'], 'adjustments' => ['direction' => 'in', 'notes' => 'Count']] as $route => $fields) {
            $this->stock($route, $base + ['shelf_id' => $full] + $fields)
                ->assertConflict()->assertJsonPath('code', 'inventory_quantity_limit_exceeded');
        }
        $this->stock('transfers', $base + ['from_shelf_id' => $source, 'to_shelf_id' => $full])
            ->assertConflict()->assertJsonPath('code', 'inventory_quantity_limit_exceeded');
        $this->stock('transfers', $base + ['from_shelf_id' => $empty, 'to_shelf_id' => $source])
            ->assertConflict()->assertJsonPath('code', 'inventory_insufficient_stock');
        $this->stock('issues', $base + ['shelf_id' => $empty, 'issue_reason' => 'demand'])
            ->assertConflict()->assertJsonPath('code', 'inventory_insufficient_stock');
        $this->stock('adjustments', ['part_id' => $part, 'quantity' => 5, 'shelf_id' => $source, 'direction' => 'out', 'notes' => 'Count'])
            ->assertConflict()->assertJsonPath('code', 'inventory_insufficient_stock');
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 4]);
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $full, 'quantity' => 4294967295]);
        $this->assertDatabaseCount('inventory', 2);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_operation_specific_validation_rejects_invalid_reasons_types_and_fields(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        $warehouse = $this->warehouse($company);
        [, $source] = $this->location($warehouse);
        [, $target] = $this->location($warehouse);
        $base = ['part_id' => $this->part($company), 'quantity' => 7];
        $single = $base + ['shelf_id' => $source];
        $cases = [
            'receipts' => $single + ['notes' => 'Count'],
            'issues' => $single + ['issue_reason' => 'demand'],
            'adjustments' => $single + ['notes' => 'Count', 'direction' => 'in'],
            'transfers' => $base + ['from_shelf_id' => $source, 'to_shelf_id' => $target],
        ];
        foreach ($cases as $route => $body) {
            foreach ([0, -1, 1.1, '7', 4294967296] as $quantity) {
                $this->stock($route, array_replace($body, ['quantity' => $quantity]))->assertUnprocessable()->assertJsonValidationErrors('quantity');
            }
        }
        $this->stock('receipts', $single + ['notes' => " \r\n "])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->stock('issues', $single)->assertUnprocessable()->assertJsonValidationErrors('issue_reason');
        $this->stock('issues', $single + ['issue_reason' => 'transfer'])->assertUnprocessable()->assertJsonValidationErrors('issue_reason');
        $this->stock('issues', $single + ['issue_reason' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->stock('adjustments', $single + ['direction' => 'up'])->assertUnprocessable()->assertJsonValidationErrors(['notes', 'direction']);
        $this->stock('transfers', array_replace($cases['transfers'], ['to_shelf_id' => $source]))
            ->assertUnprocessable()->assertJsonValidationErrors('to_shelf_id');
        $this->stock('receipts', $cases['receipts'] + ['shipment_allocation_id' => 1, 'company_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['shipment_allocation_id', 'company_id']);
        $this->stock('adjustments', $cases['adjustments'] + ['issue_reason' => 'demand', 'occurred_at' => '2026-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors(['issue_reason', 'occurred_at']);
        $this->send('POST', '/transfers', $cases['transfers'])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_permission_and_assignment_are_required_on_both_transfer_ends_and_replays(): void
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $manager = $this->account($company, UserRole::WarehouseManager);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $left = $this->warehouse($company);
        $right = $this->warehouse($company);
        [, $source] = $this->location($left);
        [, $destination] = $this->location($right);
        $foreign = $this->operationalCompany();
        [, $foreignShelf] = $this->location($this->warehouse($foreign));
        $part = $this->part($company);
        $this->balance($company, $part, $source, 5);
        $transfer = ['part_id' => $part, 'from_shelf_id' => $source, 'to_shelf_id' => $destination, 'quantity' => 2];
        $this->assign($employee, $left, $admin);
        $this->login($employee);
        $this->stock('receipts', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 2, 'notes' => 'Allowed intake'])->assertCreated();
        $this->stock('issues', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 2, 'issue_reason' => 'demand'])->assertCreated();
        $this->stock('transfers', $transfer)->assertForbidden();
        $this->stock('adjustments', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 1, 'direction' => 'in', 'notes' => 'Count'])->assertForbidden();
        $this->assign($manager, $left, $admin);
        $this->login($manager);
        $this->stock('transfers', $transfer)->assertForbidden();
        $this->stock('transfers', array_replace($transfer, ['from_shelf_id' => $destination, 'to_shelf_id' => $source]))->assertForbidden();
        foreach (['from_shelf_id', 'to_shelf_id'] as $end) {
            $this->stock('transfers', array_replace($transfer, [$end => $foreignShelf]))->assertNotFound();
        }
        $this->assign($manager, $right, $admin);
        $key = Str::uuid()->toString();
        $this->stock('transfers', $transfer, $key)->assertCreated();
        DB::table('warehouse_users')->where('user_id', $manager->id)->where('warehouse_id', $right->id)->delete();
        $this->stock('transfers', $transfer, $key)->assertForbidden();
        $this->assign($manager, $right, $admin);
        app(PermissionService::class)->revoke($admin, $manager, 'company.inventory.transfer');
        $this->stock('transfers', $transfer, $key)->assertForbidden();
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 3]);
    }

    public function test_inactive_part_and_every_location_level_block_new_posts(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        $warehouse = $this->warehouse($company);
        [, $source] = $this->location($warehouse);
        [, $inactiveShelf] = $this->location($warehouse, shelfActive: false);
        [, $inactiveFloor] = $this->location($warehouse, floorActive: false);
        [, $inactiveWarehouse] = $this->location($this->warehouse($company, false));
        $part = $this->part($company);
        $this->balance($company, $part, $source, 2);
        foreach ([$inactiveShelf, $inactiveFloor, $inactiveWarehouse] as $id) {
            $this->stock('transfers', ['part_id' => $part, 'from_shelf_id' => $source, 'to_shelf_id' => $id, 'quantity' => 1])->assertForbidden();
        }
        foreach ([$this->part($company, active: false), $this->part($company, categoryActive: false)] as $id) {
            $this->stock('receipts', ['part_id' => $id, 'shelf_id' => $source, 'quantity' => 1, 'notes' => 'Count'])
                ->assertConflict()->assertJsonPath('code', 'inventory_part_inactive');
        }
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_all_four_operations_replay_immutable_snapshots_and_compare_operation_and_reasons(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        $warehouse = $this->warehouse($company);
        [, $source] = $this->location($warehouse);
        [, $target] = $this->location($warehouse);
        $base = ['part_id' => $this->part($company), 'quantity' => 2];
        $single = $base + ['shelf_id' => $source];
        $commands = [
            'receipts' => $single + ['notes' => 'Intake'],
            'issues' => $single + ['issue_reason' => 'demand'],
            'adjustments' => $single + ['direction' => 'in', 'notes' => 'Correction'],
            'transfers' => $base + ['from_shelf_id' => $source, 'to_shelf_id' => $target],
        ];
        $record = [];
        $keys = [];
        $this->balance($company, $base['part_id'], $source, 5);
        foreach ($commands as $route => $command) {
            $keys[$route] = Str::uuid()->toString();
            $record[$route] = $this->stock($route, $command, $keys[$route])->assertCreated()->json();
        }
        foreach ($commands as $route => $command) {
            $this->stock($route, $command, strtoupper($keys[$route]))->assertOk()->assertExactJson($record[$route]);
        }
        $conflicts = [
            'receipts' => ['notes' => 'Changed intake'],
            'issues' => ['issue_reason' => 'internal_use'],
            'adjustments' => ['direction' => 'out'],
            'transfers' => ['from_shelf_id' => $target, 'to_shelf_id' => $source],
        ];
        foreach ($conflicts as $route => $change) {
            $this->stock($route, array_replace($commands[$route], $change), $keys[$route])
                ->assertConflict()->assertJsonPath('code', 'inventory_idempotency_conflict')->assertJsonMissingPath('data');
        }
        $this->stock('adjustments', $single + ['direction' => 'in', 'notes' => 'Intake'], $keys['receipts'])
            ->assertConflict()->assertJsonPath('code', 'inventory_idempotency_conflict');
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_failed_movement_insert_rolls_back_both_transfer_balances_and_frees_the_uuid(): void
    {
        $company = $this->operationalCompany();
        $this->login($this->account($company));
        $warehouse = $this->warehouse($company);
        [, $target] = $this->location($warehouse);
        [, $source] = $this->location($warehouse);
        $part = $this->part($company);
        $this->balance($company, $part, $source, 8);
        $command = ['part_id' => $part, 'from_shelf_id' => $source, 'to_shelf_id' => $target, 'quantity' => 3];
        $key = Str::uuid()->toString();
        $fail = true;
        Event::listen('eloquent.creating: '.StockMovement::class, function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Disposable movement insert failure.');
            }
        });
        $this->stock('transfers', $command, $key)->assertServerError();
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 8]);
        $this->assertDatabaseCount('inventory', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $fail = false;
        $this->stock('transfers', $command, $key)->assertCreated();
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $source, 'quantity' => 5]);
        $this->assertDatabaseHas('inventory', ['part_id' => $part, 'shelf_id' => $target, 'quantity' => 3]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    private function stock(string $route, array $data, ?string $key = null): TestResponse
    {
        return $this->send('POST', '/'.$route, $data, $key ?? Str::uuid()->toString());
    }
}
