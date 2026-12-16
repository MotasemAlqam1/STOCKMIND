<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Company\Intelligence\{DemandAnalyticsService, DemandForecastService, InventoryIntelligenceAlertService, PurchaseRecommendationService};
use App\Support\Tenancy\TenantContext;
use Database\Seeders\{DatabaseSeeder, StockmindDemoSeeder};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{Artisan, DB};

if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['setup', 'verify', 'showcase-dry-run', 'showcase-setup', 'showcase-verify'], true)) {
    fwrite(STDERR, "Use setup, verify, showcase-dry-run, showcase-setup or showcase-verify from a local CLI.\n");
    exit(1);
}

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/stockmind-graduation-fixtures.php';

try {
    $mode = $argv[1];
    if (str_starts_with($mode, 'showcase-')) {
        require __DIR__.'/stockmind-showcase-data.php';
        $input = showcaseInput(getenv('STOCKMIND_SHOWCASE_DATA') ?: '');
        if ($mode === 'showcase-dry-run') {
            echo json_encode($input['summary'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        }
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $database = graduationDemoDatabase();
    if (isset($input)) {
        require __DIR__.'/stockmind-showcase-fixtures.php';
        showcaseGuard($database);
        if ($mode === 'showcase-setup') {
            $result = showcaseSetup($input, $database);
        } else {
            $result = showcaseVerify($input);
        }
        echo json_encode(['database' => $database, ...$result], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($argv[1] === 'setup') {
        if (DB::selectOne('SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = ?', [$database])->total != 0) {
            throw new LogicException('Setup requires an empty schema. Select a new schema to reset.');
        }
        $seed = config('stockmind_seed');
        if ($seed['admin_email'] !== 'platform@stockmind-demo.test'
            || !is_string($seed['admin_password']) || !is_string($seed['demo_password'])
            || !preg_match('/\A.{12,72}\z/sD', $seed['admin_password'])
            || !preg_match('/\A.{12,72}\z/sD', $seed['demo_password'])
            || $seed['admin_password'] === $seed['demo_password']) {
            throw new LogicException('Set the documented demo email and two different private passwords before setup.');
        }
        if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
            throw new RuntimeException('Could not apply the existing migrations to the demo schema.');
        }
        DB::transaction(function (): void {
            app(DatabaseSeeder::class)->setContainer(app())->run();
            app(StockmindDemoSeeder::class)->run();
            graduationDemoFixtures();
        });
        app(InventoryIntelligenceAlertService::class)->run(false);
    }
    echo json_encode(['database' => $database, ...graduationDemoVerification()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error) === LogicException::class
        ? $error->getMessage().PHP_EOL
        : 'Demo operation failed ('.$error::class.').'.PHP_EOL);
    exit(1);
}

function graduationDemoDatabase(): string
{
    $database = getenv('DB_DATABASE') ?: '';
    $port = filter_var(getenv('DB_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 3307, 'max_range' => 65535]]);
    $temp = realpath(sys_get_temp_dir());
    $data = realpath(getenv('STOCKMIND_DEMO_DATADIR') ?: 'missing-data-directory');
    $normalize = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '/\\')));
    $db = DB::connection();

    if (!in_array(getenv('APP_ENV'), ['local', 'testing'], true) || !app()->environment('local', 'testing')
        || app()->configurationIsCached() || !getenv('APP_KEY') || config('app.key') !== getenv('APP_KEY')
        || !preg_match('/\Astockmind_graduation_demo_[a-f0-9]{12}\z/D', $database)
        || $db->getDatabaseName() !== $database || !$port || getenv('DB_HOST') !== '127.0.0.1'
        || !in_array($db->getDriverName(), ['mariadb', 'mysql'], true) || $db->getConfig('host') !== '127.0.0.1'
        || (int) $db->getConfig('port') !== $port || $db->getConfig('unix_socket')
        || !$temp || !$data || !str_starts_with($normalize($data), $normalize($temp).'/stockmind-graduation-')
        || basename($data) !== 'data' || config('services.stripe.checkout_enabled')
        || filled(config('services.stripe.secret')) || filled(config('services.stripe.webhook_secret'))) {
        throw new LogicException('Use the isolated loopback demo configuration with a private app key and Stripe credentials unset.');
    }

    $actual = $db->selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir, VERSION() AS engine');
    if ($actual->db !== $database || (int) $actual->port !== $port || !str_contains($actual->engine, 'MariaDB')
        || !realpath($actual->dir) || $normalize(realpath($actual->dir)) !== $normalize($data)) {
        throw new LogicException('Connected MariaDB does not match the explicitly selected demo instance.');
    }

    return $database;
}

function graduationDemoVerification(): array
{
    $actor = User::where('email', 'admin.vertex@stockmind-demo.test')->sole();
    if ($actor->role !== UserRole::CompanyAdmin) {
        throw new LogicException('The Vertex demo administrator is missing.');
    }
    $warehouse = (int) DB::table('warehouses')->where('company_id', $actor->company_id)->where('code', 'AMM-MAIN')->sole()->id;
    $ids = DB::table('parts')->where('company_id', $actor->company_id)->pluck('id', 'sku')->all();
    $analytics = app(TenantContext::class)->runFor($actor, function () use ($actor, $warehouse, $ids): array {
        $result = [];
        foreach ($ids as $sku => $part) {
            $demand = app(DemandAnalyticsService::class)->demand($actor, $warehouse, $part, ['window_days' => 100]);
            $result[$sku] = array_intersect_key($demand, array_flip(['eligible_days', 'units', 'units_on_hand', 'sufficiency', 'classification', 'stockout']));
        }
        $forecast = app(DemandForecastService::class)->forecast($actor, $warehouse, $ids['BRK-204'], ['horizon_days' => 7]);
        $recommendation = app(PurchaseRecommendationService::class)->recommend($actor, $warehouse, $ids['CAB-022'], []);

        return ['demand' => $result, 'brake_pad_forecast_7_days' => $forecast['forecast_total'], 'cabin_filter_recommendation' => $recommendation];
    });

    $ledger = graduationDemoLedger();
    $tables = ['companies', 'plans', 'subscriptions', 'payments', 'users', 'warehouse_users', 'warehouses', 'warehouse_floors',
        'shelves', 'categories', 'parts', 'suppliers', 'supplier_parts', 'inventory', 'stock_movements', 'purchase_orders',
        'purchase_order_items', 'shipments', 'shipment_items', 'shipment_allocations', 'replenishment_settings', 'notifications', 'ai_chats'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return ['counts' => $counts, 'ledger' => $ledger, 'warehouse' => $warehouse, 'parts' => $ids, 'analytics' => $analytics];
}
