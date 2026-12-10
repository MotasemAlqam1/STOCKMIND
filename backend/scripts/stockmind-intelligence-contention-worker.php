<?php

use App\Models\{Company, User};
use App\Services\Company\Intelligence\{InventoryIntelligenceAlertService, ReplenishmentSettingsService};
use App\Services\Platform\SubscriptionService;
use App\Services\TenantSessionCredentials;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};

require __DIR__.'/stockmind-company-test-support.php';

try {
    [, $proof] = companyTestBoot();
    [$operation, $fixture] = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
    $id = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    if ($operation === 'observe') {
        $waits = DB::select('SELECT waiter.trx_mysql_thread_id AS waiter, holder.trx_mysql_thread_id AS holder, locked.lock_table AS locked_table
            FROM information_schema.innodb_lock_waits AS waits
            JOIN information_schema.innodb_trx AS waiter ON waiter.trx_id = waits.requesting_trx_id
            JOIN information_schema.innodb_trx AS holder ON holder.trx_id = waits.blocking_trx_id
            JOIN information_schema.innodb_locks AS locked ON locked.lock_id = waits.requested_lock_id
            WHERE holder.trx_mysql_thread_id = ?', [$fixture['holder']]);
        echo json_encode($waits, JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    }
    if ($operation === 'hold') {
        DB::transaction(function () use ($fixture, $id): void {
            Company::query()->whereKey($fixture['company_id'])->lockForUpdate()->firstOrFail();
            echo 'LOCKED '.$id.PHP_EOL;
            fflush(STDOUT);
            $release = trim((string) fgets(STDIN));
            if ($release === 'cancel') {
                $platform = User::query()->where('email', $fixture['platform_email'])->firstOrFail();
                app(SubscriptionService::class)->cancel($platform, (string) $fixture['main_subscription']);
            } elseif ($release !== 'release') {
                throw new RuntimeException('The hold was not released by the coordinator.');
            }
        });
        echo '{"status":200}'.PHP_EOL;
        exit(0);
    }
    echo 'READY '.$id.PHP_EOL;
    fflush(STDOUT);
    if ($operation === 'alert') {
        echo json_encode(['scan' => app(InventoryIntelligenceAlertService::class)->run(false)], JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    }
    if ($operation !== 'settings') {
        throw new InvalidArgumentException('Unsupported contention worker operation.');
    }
    $admin = User::query()->findOrFail($fixture['admin_id']);
    $request = Request::create('/api/company/inventory-intelligence', 'PUT');
    $request->setUserResolver(fn () => $admin);
    $request->setLaravelSession(app('session.store'));
    $guard = Auth::guard('web');
    $guard->setUser($admin);
    $request->session()->put($guard->getName(), $admin->id);
    app(TenantSessionCredentials::class)->pin($request, $admin);
    try {
        $response = app(TenantContext::class)->runFor($admin, fn () => app(ReplenishmentSettingsService::class)->replace(
            $request, $fixture['warehouse_id'], $fixture['part'], [
                'minimum_stock' => $fixture['minimum'], 'safety_stock' => 0, 'demand_window_days' => 30,
                'dead_stock_days' => 90, 'target_coverage_days' => 30, 'preferred_supplier_id' => null,
            ],
        ));
        $result = ['status' => 200, 'minimum' => $response['minimum_stock']];
    } catch (HttpResponseException $error) {
        $response = $error->getResponse();
        $result = ['status' => $response->getStatusCode(), 'code' => $response->getData(true)['code'] ?? null];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Isolated Intelligence contention operation failed: '.get_class($error).PHP_EOL);
    exit(1);
}
