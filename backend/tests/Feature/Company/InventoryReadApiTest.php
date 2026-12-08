<?php

namespace Tests\Feature\Company;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\PermissionService;

class InventoryReadApiTest extends InventoryApiTestCase
{
    public function test_balances_and_summary_apply_the_same_visibility_before_pagination(): void
    {
        $company = $this->operationalCompany();
        $foreign = $this->operationalCompany();
        $administrator = $this->account($company);
        $employee = $this->account($company, UserRole::WarehouseEmployee);
        $warehouse = $this->warehouse($company);
        $other = $this->warehouse($company);
        [, $shelf] = $this->location($warehouse);
        [, $inactiveShelf] = $this->location($warehouse, shelfActive: false);
        [, $otherShelf] = $this->location($other);
        [, $foreignShelf] = $this->location($this->warehouse($foreign));
        $part = $this->part($company);
        $zeroPart = $this->part($company);
        $visible = $this->balance($company, $part, $shelf, 11);
        $zero = $this->balance($company, $zeroPart, $shelf, 0);
        $archived = $this->balance($company, $part, $inactiveShelf, 8);
        $outside = $this->balance($company, $part, $otherShelf, 20);
        $hiddenPart = $this->part($company, categoryActive: false);
        $hidden = $this->balance($company, $hiddenPart, $shelf, 3);
        $foreignBalance = $this->balance($foreign, $this->part($foreign), $foreignShelf, 1000);
        $this->assign($employee, $warehouse, $administrator);

        $this->send('GET')->assertUnauthorized();
        $this->login($employee);
        $this->send('GET', '?per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', (string) $visible);
        $this->send('GET', '?include_zero=1&sort=quantity&direction=asc&per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', (string) $zero);
        $this->send('GET', "/$visible")->assertOk()->assertJsonPath('data.part_id', (string) $part)
            ->assertJsonPath('data.shelf.warehouse.id', (string) $warehouse->id)->assertJsonMissingPath('data.company_id');
        foreach ([$archived, $outside, $foreignBalance, $hidden] as $unknown) {
            $this->send('GET', "/$unknown")->assertNotFound();
        }
        $this->send('GET', "/summary?shelf_id=$shelf&include_zero=1")->assertOk()->assertExactJson(['data' => [
            'units_on_hand' => '11', 'balance_count' => '2', 'positive_balance_count' => '1', 'distinct_part_count' => '2',
        ]]);
        $this->send('GET', "/summary?part_id=$zeroPart")->assertOk()->assertJsonPath('data.units_on_hand', '0')
            ->assertJsonPath('data.balance_count', '0');
        $this->send('GET', "/summary?part_id=$hiddenPart")->assertNotFound();
        $this->send('GET', "/summary?shelf_id=$foreignShelf")->assertNotFound();
        $this->send('GET', '/summary?warehouse_id='.$other->id)->assertForbidden();
        $this->send('GET', "/summary?warehouse_id={$warehouse->id}&shelf_id=$otherShelf")->assertNotFound();
        app(PermissionService::class)->revoke($administrator, $employee, 'company.inventory.view');
        $this->send('GET', '/summary')->assertForbidden();

        $this->login($administrator);
        $this->send('GET', "/$archived")->assertOk();
        $this->send('GET', '/summary')->assertOk()->assertJsonPath('data.units_on_hand', '42');
    }

    public function test_history_requires_access_to_both_transfer_ends_and_retains_admin_history(): void
    {
        $company = $this->operationalCompany();
        $admin = $this->account($company);
        $officer = $this->account($company, UserRole::PurchasingOfficer);
        $warehouse = $this->warehouse($company);
        $outside = $this->warehouse($company);
        [, $source] = $this->location($warehouse);
        [, $sameWarehouse] = $this->location($warehouse);
        [, $destination] = $this->location($outside);
        $part = $this->part($company);
        $foreign = $this->operationalCompany();
        [, $foreignShelf] = $this->location($this->warehouse($foreign));
        $foreignMovement = $this->movement($this->account($foreign), $this->part($foreign), ['to_shelf_id' => $foreignShelf]);
        $prior = $this->movement($admin, $part, ['to_shelf_id' => $source, 'occurred_at' => '2026-12-01 09:00:00']);
        $internal = $this->movement($admin, $part, ['movement_type' => 'transfer', 'from_shelf_id' => $source, 'to_shelf_id' => $sameWarehouse]);
        $outbound = $this->movement($admin, $part, ['movement_type' => 'transfer', 'from_shelf_id' => $source, 'to_shelf_id' => $destination]);
        $inbound = $this->movement($admin, $part, ['movement_type' => 'transfer', 'from_shelf_id' => $destination, 'to_shelf_id' => $source]);

        $this->assign($officer, $warehouse, $admin);
        $this->login($officer);
        $this->send('GET', "/movements?shelf_id=$source")->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', (string) $internal)->assertJsonPath('data.1.id', (string) $prior);
        $this->send('GET', "/movements/$internal")->assertOk()
            ->assertJsonPath('data.from_shelf_id', (string) $source)->assertJsonPath('data.to_shelf.id', (string) $sameWarehouse)
            ->assertJsonMissingPath('data.idempotency_key');
        foreach ([$outbound, $inbound, $foreignMovement] as $hidden) {
            $this->send('GET', "/movements/$hidden")->assertNotFound();
        }
        $this->send('GET', "/movements?shelf_id=$destination")->assertForbidden();
        $this->assign($officer, $outside, $admin);
        $this->send('GET', "/movements?shelf_id=$source&movement_type=transfer&since=2026-12-01T10:30:00Z&until=2026-12-01T10:30:01Z")
            ->assertOk()->assertJsonPath('meta.total', 3);
        $this->send('GET', '/movements?until=2026-12-01T10:30:00Z')->assertOk()->assertJsonPath('meta.total', 1);
        $outside->forceFill(['is_active' => false])->save();
        $this->send('GET', "/movements/$outbound")->assertNotFound();
        $this->login($admin);
        $this->send('GET', "/movements/$outbound")->assertOk()->assertJsonPath('data.to_shelf.warehouse.is_active', false);
    }

    public function test_queries_reject_unsupported_filters_and_inexact_ids(): void
    {
        $this->login($this->account($this->operationalCompany()));
        $this->send('GET', '?page=1000001&per_page=101&sort=company_id&part_id=9223372036854775808&unknown=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'sort', 'part_id', 'unknown']);
        $this->send('GET', '/summary?sort=quantity')->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->send('GET', '/movements?since=2026-12-01T10:30:00Z&until=2026-12-01T10:30:00Z&movement_type=unknown')
            ->assertUnprocessable()->assertJsonValidationErrors(['until', 'movement_type']);
        $this->send('GET', '/9223372036854775808')->assertNotFound();
        $this->login(User::factory()->superAdmin()->create(['password' => self::PASSWORD]));
        $this->send('GET', '/summary')->assertForbidden();
    }
}
