<?php

use App\Enums\{CompanyStatus, UserRole};
use App\Models\{Company, Payment, Plan, Subscription, User, Warehouse, WarehouseUser};
use App\Services\Platform\NotificationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/vendor/autoload.php';

function companyTestBoot(): array
{
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $db = DB::connection();
    $schema = $db->getDatabaseName();
    $path = getenv('STOCKMIND_TEST_DATADIR') ?: '';
    $normalize = static fn (string $value) => strtolower(rtrim(str_replace('\\', '/', $value), '/'));
    $temp = realpath(sys_get_temp_dir());
    $directory = $path !== '' ? realpath($path) : false;
    if (!$directory || !$temp || !str_starts_with($normalize($directory), $normalize($temp).'/stockmind-')
        || !app()->environment('testing', 'local') || !in_array($db->getDriverName(), ['mysql', 'mariadb'], true)
        || $db->getConfig('host') !== '127.0.0.1' || (int) $db->getConfig('port') <= 3306
        || !preg_match('/^stockmind_phase06_test_[a-f0-9]{12}$/D', $schema)
        || config('session.driver') !== 'database' || config('session.connection') !== null
        || config('session.table') !== 'sessions') {
        throw new RuntimeException('A dedicated loopback MariaDB schema and its temporary data directory are required.');
    }
    $actual = $db->selectOne('SELECT DATABASE() AS db, VERSION() AS engine, @@port AS port, @@datadir AS dir');
    if ($actual->db !== $schema || (int) $actual->port !== (int) $db->getConfig('port')
        || !str_contains($actual->engine, 'MariaDB') || $normalize($actual->dir) !== $normalize($directory)) {
        throw new RuntimeException('MariaDB did not match the configured test instance.');
    }

    return [$app, ['database' => $schema, 'port' => (int) $actual->port, 'engine' => $actual->engine,
        'application' => app()->environment(), 'session_driver' => config('session.driver')]];
}

function companyTestTables(): array
{
    return ['warehouse_users', 'warehouses', 'user_permissions', 'notifications', 'payments', 'subscriptions',
        'sessions', 'users', 'companies', 'plans', 'cache_locks', 'cache'];
}

function companyTestEmpty(): void
{
    foreach (companyTestTables() as $table) {
        if (DB::table($table)->exists()) {
            throw new RuntimeException('Fixture table is populated: '.$table);
        }
    }
}

function companyTestCleanup(): void
{
    DB::transaction(function () {
        DB::table('companies')->whereNotNull('approved_by')->update(['approved_by' => null]);
        foreach (companyTestTables() as $table) {
            DB::table($table)->delete();
        }
    });
    companyTestEmpty();
}

function companyTestCompany(string $label, string $status = 'active'): Company
{
    $company = new Company(['name' => 'Disposable '.$label, 'email' => $label.'-'.bin2hex(random_bytes(5)).'@example.test', 'phone' => '00000000']);
    $company->forceFill(['status' => CompanyStatus::from($status)])->save();

    return $company;
}

function companyTestSubscription(Company $company, Plan $plan, ?int $limit = 3, string $state = 'active'): Subscription
{
    $row = new Subscription;
    $at = now();
    $snapshot = $plan->only(['name', 'monthly_price', 'annual_price', 'currency', 'warehouse_limit', 'employee_limit', 'part_limit', 'has_forecasting', 'has_ai_chatbot']);
    $snapshot['employee_limit'] = $limit;
    if ($state === 'unknown_limit') {
        unset($snapshot['employee_limit']);
    } elseif ($state === 'invalid_limit') {
        $snapshot['employee_limit'] = 'invalid';
    }
    $row->forceFill([
        'company_id' => $company->id, 'plan_id' => $plan->id, 'price' => '29.15', 'currency' => 'USD',
        'billing_cycle' => 'monthly', 'activation_method' => 'manual', 'plan_snapshot' => $snapshot,
        'status' => match ($state) { 'pending', 'cancelled' => $state, default => 'active' },
        'starts_at' => match ($state) { 'pending', 'invalid' => null, 'future' => $at->copy()->addDay(), default => $at->copy()->subDays(2) },
        'expires_at' => match ($state) { 'pending' => null, 'expired' => $at->copy()->subDay(), default => $at->copy()->addMonth() },
        'cancelled_at' => $state === 'cancelled' ? $at : null,
    ])->save();

    return $row;
}

function companyTestFixtures(array $passwords): array
{
    $a = companyTestCompany('main');
    $b = companyTestCompany('secondary');
    $plan = Plan::create(['name' => 'Disposable catalog', 'monthly_price' => '99.95', 'currency' => 'USD',
        'warehouse_limit' => null, 'employee_limit' => 80, 'part_limit' => 1000]);
    $seed = static function (?Company $company, UserRole $role, string $password, bool $active = true, bool $force = false): User {
        $factory = $company ? User::factory()->forCompany($company, $role) : User::factory()->superAdmin();

        return $factory->create(['email' => bin2hex(random_bytes(12)).'@example.test', 'password' => $password,
            'is_active' => $active, 'must_change_password' => $force]);
    };
    $fixturePassword = $passwords['fixture_password'];
    $platform = $seed(null, UserRole::SuperAdmin, $passwords['platform_admin_password']);
    $admin = $seed($a, UserRole::CompanyAdmin, $passwords['company_admin_password']);
    $peer = $seed($a, UserRole::CompanyAdmin, $fixturePassword);
    $other = $seed($b, UserRole::CompanyAdmin, $fixturePassword);
    $manager = $seed($a, UserRole::WarehouseManager, $fixturePassword);
    $seed($a, UserRole::PurchasingOfficer, $fixturePassword);
    $inactive = $seed($a, UserRole::WarehouseEmployee, $fixturePassword, false);
    $foreign = $seed($b, UserRole::WarehouseEmployee, $fixturePassword, true, true);
    $subscription = companyTestSubscription($a, $plan);
    $otherSubscription = companyTestSubscription($b, $plan, null);
    $warehouse = static function (Company $company, string $code, bool $active = true): Warehouse {
        $row = new Warehouse(['name' => 'Disposable '.$code, 'code' => $code, 'address' => 'Fixture address']);
        $row->forceFill(['company_id' => $company->id, 'is_active' => $active])->save();

        return $row;
    };
    $first = $warehouse($a, 'A1');
    $second = $warehouse($a, 'A2');
    $unavailable = $warehouse($a, 'A3', false);
    $outside = $warehouse($b, 'B1');
    (new WarehouseUser)->forceFill(['company_id' => $a->id, 'user_id' => $inactive->id,
        'warehouse_id' => $unavailable->id, 'assigned_by' => $admin->id])->save();
    $payment = static function (Subscription $row, string $currency): Payment {
        $record = new Payment;
        $record->forceFill(['company_id' => $row->company_id, 'subscription_id' => $row->id, 'amount' => '29.15',
            'currency' => $currency, 'provider' => 'manual', 'status' => 'paid', 'paid_at' => now(), 'failure_reason' => 'internal fixture'])->save();

        return $record;
    };
    $firstPayment = $payment($subscription, 'USD');
    $payment($subscription, 'JOD');
    $foreignPayment = $payment($otherSubscription, 'USD');
    $notifier = app(NotificationService::class);
    foreach ([[$admin, $a], [$peer, $a], [$other, $b]] as [$recipient, $company]) {
        $notifier->send($recipient, $company->id, 'company.approved', 'Disposable notice', 'Fixture notice', 'phase03', []);
    }

    $settings = [
        'platform_admin_email' => $platform->email, 'company_admin_email' => $admin->email,
        'foreign_employee_email' => $foreign->email, 'disabled_employee_email' => $inactive->email,
        'manager_email' => $manager->email, 'peer_admin_email' => $peer->email, 'other_admin_email' => $other->email,
        'fixture_foreign_employee' => $foreign->id, 'fixture_inactive_employee' => $inactive->id,
        'fixture_warehouse_one' => $first->id, 'fixture_warehouse_two' => $second->id,
        'fixture_warehouse_inactive' => $unavailable->id, 'fixture_warehouse_foreign' => $outside->id,
        'fixture_subscription' => $subscription->id, 'fixture_foreign_subscription' => $otherSubscription->id,
        'fixture_payment' => $firstPayment->id, 'fixture_foreign_payment' => $foreignPayment->id,
        'fixture_notice' => $admin->notifications()->sole()->id, 'fixture_peer_notice' => $peer->notifications()->sole()->id,
        'fixture_foreign_notice' => $other->notifications()->sole()->id, 'fixture_admin_id' => $admin->id, 'fixture_absent_id' => 999999999,
    ];
    foreach ([
        'pending' => ['pending', null], 'rejected' => ['rejected', null], 'suspended' => ['suspended', 'active'],
        'missing' => ['active', null], 'pending_subscription' => ['active', 'pending'], 'expired' => ['active', 'expired'],
        'cancelled' => ['active', 'cancelled'], 'future' => ['active', 'future'], 'invalid' => ['active', 'invalid'],
        'overlap' => ['active', 'active'], 'unknown_limit' => ['active', 'unknown_limit'], 'invalid_limit' => ['active', 'invalid_limit'],
    ] as $label => [$status, $state]) {
        $company = companyTestCompany($label, $status);
        $settings[$label.'_admin_email'] = $seed($company, UserRole::CompanyAdmin, $fixturePassword)->email;
        if ($state) {
            companyTestSubscription($company, $plan, 1, $state);
        }
        if ($label === 'overlap') {
            companyTestSubscription($company, $plan, 1);
        }
    }
    $above = companyTestCompany('above_limit');
    $aboveAdmin = $seed($above, UserRole::CompanyAdmin, $fixturePassword);
    $seed($above, UserRole::WarehouseManager, $fixturePassword);
    $seed($above, UserRole::WarehouseEmployee, $fixturePassword);
    companyTestSubscription($above, $plan, 1);
    $settings['above_limit_admin_email'] = $aboveAdmin->email;
    $forced = companyTestCompany('forced_admin');
    $forcedAdmin = $seed($forced, UserRole::CompanyAdmin, $fixturePassword, true, true);
    companyTestSubscription($forced, $plan, 1);
    $settings['forced_admin_email'] = $forcedAdmin->email;

    return $settings;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        [, $proof] = companyTestBoot();
        $action = $argv[1] ?? 'verify';
        $result = match ($action) {
            'verify' => $proof,
            'seed' => (function () {
                companyTestEmpty();

                return DB::transaction(fn () => companyTestFixtures(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR)));
            })(),
            'cleanup' => (function () {
                companyTestCleanup();

                return ['clean' => true];
            })(),
            default => throw new RuntimeException('Unknown test support action.'),
        };
        echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Isolated fixture command failed: '.get_class($error).PHP_EOL);
        exit(1);
    }
}
