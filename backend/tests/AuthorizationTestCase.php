<?php

namespace Tests;

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

abstract class AuthorizationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $database = $connection->getDatabaseName();

        if (!$this->app->environment('testing')) {
            throw new RuntimeException('Authorization tests require APP_ENV=testing.');
        }

        if ($driver === 'sqlite' && $database === ':memory:') {
            $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        } elseif (
            !in_array($driver, ['mysql', 'mariadb'], true)
            || !preg_match('/^stockmind_phase0[56]_test_[a-f0-9]{12}$/D', $database)
            || $connection->getConfig('host') !== '127.0.0.1'
            || (int) $connection->getConfig('port') <= 3306
            || $connection->selectOne('select database() as name')->name !== $database
        ) {
            throw new RuntimeException('Authorization tests require SQLite memory or a dedicated loopback Phase 05/06 schema.');
        }

        $connection->beginTransaction();
        $this->beforeApplicationDestroyed(fn () => $connection->rollBack());
    }

    protected function company(CompanyStatus $status = CompanyStatus::Active): Company
    {
        $company = new Company([
            'name' => 'Authorization Test Company',
            'email' => Str::uuid().'@example.test',
            'phone' => '0000000000',
        ]);
        $company->forceFill(['status' => $status])->save();

        return $company;
    }

    protected function subscribe(Company $company, array $overrides = []): Subscription
    {
        $plan = Plan::create([
            'name' => 'Authorization Test '.Str::random(12),
            'monthly_price' => 10,
            'warehouse_limit' => 5,
            'employee_limit' => 10,
            'part_limit' => 100,
        ]);

        $subscription = new Subscription;
        $subscription->forceFill(array_replace([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'price' => 10,
            'plan_snapshot' => $plan->only(['name', 'has_forecasting', 'has_ai_chatbot']),
            'billing_cycle' => 'monthly',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDay(),
        ], $overrides))->save();

        return $subscription;
    }

    protected function warehouse(Company $company, bool $active = true): Warehouse
    {
        $warehouse = new Warehouse(['name' => 'Test warehouse', 'code' => Str::random(12), 'address' => 'Test address']);
        $warehouse->forceFill(['company_id' => $company->id, 'is_active' => $active])->save();

        return $warehouse;
    }

    protected function assign(User $employee, Warehouse $warehouse, User $administrator): void
    {
        (new WarehouseUser)->forceFill([
            'company_id' => $warehouse->company_id,
            'warehouse_id' => $warehouse->id,
            'user_id' => $employee->id,
            'assigned_by' => $administrator->id,
        ])->save();
    }
}
