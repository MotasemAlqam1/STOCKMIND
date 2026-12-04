<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\PermissionEffect;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\PermissionService;
use App\Services\WarehouseAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\AuthorizationTestCase;

class PermissionOverridesTest extends AuthorizationTestCase
{
    public function test_grant_and_revoke_update_effective_permissions_without_a_stale_cache(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $administrator = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $service = app(PermissionService::class);
        $permission = 'company.reports.view';

        $this->assertFalse($service->hasPermission($employee, $permission));
        $this->assertFalse($service->hasAllPermissions($employee, []));
        $this->assertFalse($service->hasAnyPermission($employee, []));
        $this->assertFalse($service->hasAnyPermission($employee, ['company.*', 'company.unknown']));
        $this->assertTrue($service->hasAnyPermission($employee, ['company.unknown', 'company.inventory.view']));
        $this->assertFalse($service->hasAllPermissions($employee, ['company.unknown', 'company.inventory.view']));

        $grant = $service->grant($administrator, $employee, $permission);
        $this->assertSame(PermissionEffect::Grant, $grant->effect);
        $this->assertTrue($service->hasAllPermissions($employee, [$permission, 'company.inventory.view']));
        $this->assertTrue(Gate::forUser($employee)->allows($permission));

        $revocation = $service->revoke($administrator, $employee, $permission);
        $this->assertSame($grant->id, $revocation->id);
        $this->assertSame(PermissionEffect::Revoke, $revocation->effect);
        $this->assertFalse(Gate::forUser($employee)->allows($permission));
        $this->assertFalse($service->hasPermission($employee, $permission));
        $service->revoke($administrator, $employee, 'company.inventory.view');
        $this->assertFalse($service->hasPermission($employee, 'company.inventory.view'));
    }

    public function test_override_writes_reject_privilege_escalation_and_ineligible_actors(): void
    {
        $company = $this->company();
        $otherCompany = $this->company();
        $this->subscribe($company);
        $this->subscribe($otherCompany);
        $administrator = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $otherEmployee = User::factory()->forCompany($otherCompany)->create();
        $otherAdministrator = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $platform = User::factory()->superAdmin()->create();
        $inactive = User::factory()->forCompany($company, UserRole::CompanyAdmin)->inactive()->create();
        $service = app(PermissionService::class);

        foreach ([
            [$administrator, $employee, 'platform.dashboard.view'],
            [$administrator, $employee, 'company.inventory.adjust'],
            [$administrator, $employee, 'company.permissions.manage'],
            [$administrator, $employee, 'company.purchase_orders.approve'],
            [$administrator, $employee, 'company.unknown'],
            [$administrator, $otherEmployee, 'company.reports.view'],
            [$administrator, $administrator, 'company.reports.view'],
            [$administrator, $otherAdministrator, 'company.reports.view'],
            [$administrator, $platform, 'company.reports.view'],
            [$employee, $employee, 'company.reports.view'],
            [$platform, $employee, 'company.reports.view'],
            [$inactive, $employee, 'company.reports.view'],
        ] as [$actor, $target, $permission]) {
            try {
                $service->grant($actor, $target, $permission);
                $this->fail("An unauthorized grant was accepted for {$permission}.");
            } catch (AuthorizationException $e) {
                $this->assertSame('Permission override is not allowed.', $e->getMessage());
            }
        }
        $this->assertDatabaseCount('user_permissions', 0);
    }

    public function test_invalid_override_rows_never_grant_privileges(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $unprivilegedGrantor = User::factory()->forCompany($company)->create();
        $service = app(PermissionService::class);

        foreach (['platform.dashboard.view', 'company.inventory.adjust', 'company.permissions.manage', 'company.unknown'] as $permission) {
            $this->insertGrant($admin, $employee, $permission);
            $this->assertFalse($service->hasPermission($employee, $permission));
        }

        $override = $this->insertGrant($unprivilegedGrantor, $employee, 'company.reports.view');
        $this->assertFalse($service->hasPermission($employee, 'company.reports.view'));
        $override->forceFill(['assigned_by' => $admin->id])->save();
        $this->assertTrue($service->hasPermission($employee, 'company.reports.view'));
        $admin->forceFill(['is_active' => false])->save();
        $this->assertFalse($service->hasPermission($employee, 'company.reports.view'));
    }

    public function test_policies_protect_company_status_and_privileged_user_accounts(): void
    {
        $company = $this->company();
        $this->subscribe($company);
        $otherCompany = $this->company();
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $peer = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $foreignEmployee = User::factory()->forCompany($otherCompany)->create();
        $platform = User::factory()->superAdmin()->create();
        $warehouse = $this->warehouse($company);

        $companyGate = Gate::forUser($admin);
        $this->assertTrue($companyGate->allows('view', $company));
        $this->assertFalse($companyGate->allows('view', $otherCompany));
        $this->assertTrue($companyGate->allows('update', $company));
        foreach (['approve', 'reject', 'suspend', 'reactivate'] as $action) {
            $this->assertFalse($companyGate->allows($action, $company));
            $this->assertTrue(Gate::forUser($platform)->allows($action, $company));
        }
        $this->assertFalse(Gate::forUser($platform)->allows('view', $warehouse));
        $this->assertTrue($companyGate->allows('managePermissions', $employee));
        $this->assertTrue($companyGate->allows('changeRole', [$employee, UserRole::WarehouseManager]));
        $this->assertFalse($companyGate->allows('changeRole', [$employee, UserRole::CompanyAdmin]));
        $this->assertFalse($companyGate->allows('changeRole', [$employee, UserRole::SuperAdmin]));
        $this->assertFalse($companyGate->allows('update', $platform));
        $this->assertFalse($companyGate->allows('update', $peer));
        $this->assertFalse($companyGate->allows('update', $foreignEmployee));
        $this->assertFalse($companyGate->allows('view', $foreignEmployee));
        $this->assertFalse(Gate::forUser($employee)->allows('managePermissions', $employee));

        $warehouse->fill(['company_id' => $otherCompany->id]);
        $company->fill(['status' => CompanyStatus::Rejected]);
        $employee->fill(['role' => UserRole::SuperAdmin, 'company_id' => null]);
        $this->assertSame($company->id, $warehouse->company_id);
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertSame(UserRole::WarehouseEmployee, $employee->role);
        $this->assertSame($company->id, $employee->company_id);
    }

    public function test_valid_grants_cannot_bypass_warehouse_or_subscription_services(): void
    {
        $company = $this->company();
        $subscription = $this->subscribe($company);
        $admin = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
        $employee = User::factory()->forCompany($company)->create();
        $warehouse = $this->warehouse($company);
        $permissions = app(PermissionService::class);
        $warehouses = app(WarehouseAccessService::class);

        $permissions->grant($admin, $employee, 'company.reports.view');
        $this->assertTrue($permissions->hasPermission($employee, 'company.reports.view'));
        $this->assertFalse(Gate::forUser($employee)->allows('canOperate', [$warehouse, 'company.reports.view']));
        $this->assign($employee, $warehouse, $admin);
        $this->assertTrue(Gate::forUser($employee)->allows('canOperate', [$warehouse, 'company.reports.view']));

        $subscription->forceFill(['cancelled_at' => now()])->save();
        $this->assertTrue($permissions->hasPermission($employee, 'company.reports.view'));
        $this->assertFalse(Gate::forUser($employee)->allows('canOperate', [$warehouse, 'company.reports.view']));
        $this->assertFalse($warehouses->canAccess($employee, $warehouse));
        try {
            $warehouses->authorizeAccess($employee, $warehouse);
            $this->fail('The warehouse service allowed a cancelled subscription.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->expectException(AuthorizationException::class);
        $permissions->revoke($admin, $employee, 'company.reports.view');
    }

    private function insertGrant(User $grantor, User $target, string $permission): UserPermission
    {
        $override = new UserPermission;
        $override->forceFill([
            'company_id' => $target->company_id,
            'user_id' => $target->id,
            'permission' => $permission,
            'effect' => PermissionEffect::Grant,
            'assigned_by' => $grantor->id,
        ])->save();

        return $override;
    }
}
