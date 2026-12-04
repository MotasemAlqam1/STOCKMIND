<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use Tests\TestCase;

class PermissionRegistryTest extends TestCase
{
    public function test_permission_registry_has_disjoint_namespaces_and_employee_ceilings(): void
    {
        $permissions = config('permissions');
        $platform = $permissions['platform'];
        $company = $permissions['company'];

        $this->assertCount(15, $platform);
        $this->assertCount(31, $company);
        $this->assertCount(count($platform) + count($company), array_unique([...$platform, ...$company]));
        $this->assertSame($platform, $permissions['defaults'][UserRole::SuperAdmin->value]);
        $this->assertSame($company, $permissions['defaults'][UserRole::CompanyAdmin->value]);
        $this->assertCount(count(UserRole::cases()), $permissions['defaults']);
        $this->assertCount(3, $permissions['ceilings']);

        foreach ($permissions['ceilings'] as $role => $ceiling) {
            $this->assertSame([], array_diff($ceiling, $company));
            $this->assertSame([], array_diff($permissions['defaults'][$role], $ceiling));
            $this->assertSame([], array_intersect($ceiling, $permissions['non_delegable']));
        }
    }
}
