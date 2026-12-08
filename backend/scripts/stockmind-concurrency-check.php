<?php

use App\Enums\{BillingCycle, CompanyStatus, SubscriptionStatus, UserRole};
use App\Models\{AppNotification, Company, Payment, Plan, Subscription, User, UserPermission};
use App\Services\PermissionService;
use App\Services\Platform\{CompanyManagementService, NotificationService, SubscriptionService};
use App\Support\Platform\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function isolatedConnection(): void
{
    $db = DB::connection();
    check(app()->environment('testing'), 'Set APP_ENV=testing.');
    check(in_array($db->getDriverName(), ['mysql', 'mariadb'], true)
        && $db->getConfig('host') === '127.0.0.1'
        && (int) $db->getConfig('port') > 3306
        && preg_match('/^stockmind_phase0[569]_test_[a-f0-9]{12}$/D', $db->getDatabaseName()) === 1,
        'A dedicated loopback test schema on an isolated MariaDB port is required.');

    $actual = $db->selectOne('SELECT DATABASE() AS db, @@port AS port, VERSION() AS version');
    check($actual->db === $db->getDatabaseName() && (int) $actual->port === (int) $db->getConfig('port')
        && str_contains($actual->version, 'MariaDB'),
        'The resolved database does not match the isolated MariaDB configuration.');
}

function worker(array $command): void
{
    DB::statement('SET SESSION innodb_lock_wait_timeout = 14');
    $id = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $marker = 'phase09-contention-'.$id;

    try {
        [$operation, $actorId, $targetId, $action] = $command;
        $actor = User::query()->findOrFail($actorId);
        $target = $operation === 'override' ? User::query()->findOrFail($targetId) : null;
        $data = DB::transaction(function () use ($id, $marker, $operation, $actor, $targetId, $target, $action) {
            // Assign each worker a distinct InnoDB write transaction ID before its locking read.
            DB::table('cache')->insert(['key' => $marker, 'value' => '', 'expiration' => 0]);
            fwrite(STDOUT, 'READY '.$id.PHP_EOL);
            fflush(STDOUT);

            $result = match ($operation) {
                'activate' => ['value' => app(SubscriptionService::class)->activate($actor, (string) $targetId, true)->status->value],
                'transition' => ['value' => app(CompanyManagementService::class)->transition(
                    $actor, (string) $targetId, $action, 'Disposable contention fixture.'
                )->status->value],
                'override' => verifyOverrideWrite($actor, $target, $action),
                'notify' => (function () use ($actor, $targetId) {
                    app(NotificationService::class)->send($actor, $targetId, 'company.fixture', 'Retried event', 'Disposable duplicate.', 'phase09-event', []);

                    return ['value' => 'deduplicated'];
                })(),
            };

            DB::table('cache')->where('key', $marker)->delete();

            return $result;
        }, 3);
        $result = ['status' => 200, ...$data];
    } catch (Conflict $error) {
        $result = ['status' => $error->getStatusCode(), 'value' => $error->render()->getData(true)['code']];
    }

    echo 'RESULT '.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
}

function verifyOverrideWrite(User $actor, User $target, string $action): array
{
    $override = app(PermissionService::class)->{$action}($actor, $target, 'company.reports.view');

    // The outer transaction still owns the account locks when this timestamp is read.
    return ['value' => $override->effect->value, 'ordered_at' => DB::selectOne('SELECT NOW(6) AS time')->time];
}

function race(callable $holdLock, array $commands, string $workerScript = __FILE__, ?callable $beforeRelease = null): array
{
    $db = DB::connection();
    config(['database.connections.contention_observer' => [
        ...$db->getConfig(), 'name' => 'contention_observer',
    ]]);
    $observer = DB::connection('contention_observer');
    check($db->selectOne('SELECT CONNECTION_ID() AS id')->id !== $observer->selectOne('SELECT CONNECTION_ID() AS id')->id,
        'The observer must use a separate database connection.');
    $workers = [];
    $db->beginTransaction();

    try {
        $holdLock();
        foreach ($commands as $command) {
            $process = new Process([PHP_BINARY, $workerScript, '--worker', json_encode($command, JSON_THROW_ON_ERROR)], base_path(), null, null, 24);
            $process->start();
            $workers[] = $process;
        }

        $ids = [];
        $waiters = 0;
        $deadline = microtime(true) + 10;
        do {
            foreach ($workers as $index => $worker) {
                if (!$worker->isRunning()) {
                    preg_match('/^RESULT (.+)$/m', $worker->getOutput(), $result);
                    preg_match('/^Contention check failed: ([a-zA-Z\\_]+)$/m', trim($worker->getErrorOutput()), $failure);
                    throw new RuntimeException('A worker exited before contention was verified. '
                        .($result[1] ?? $failure[1] ?? ('Exit status '.$worker->getExitCode().'.')));
                }
                if (preg_match('/^READY (\d+)\r?$/m', $worker->getOutput(), $match)) {
                    $ids[$index] = (int) $match[1];
                }
            }
            if (count($ids) === 2 && count(array_unique($ids)) === 2) {
                $waiters = (int) $observer->selectOne(
                    "SELECT COUNT(DISTINCT trx_mysql_thread_id) AS waiting
                       FROM information_schema.INNODB_TRX
                      WHERE trx_mysql_thread_id IN (?, ?) AND trx_state = 'LOCK WAIT'",
                    array_values($ids),
                )->waiting;
                if ($waiters === 2) {
                    break;
                }
            }
            usleep(125_000);
        } while (microtime(true) < $deadline);

        if ($waiters !== 2) {
            $states = count($ids) === 2 ? $observer->select(
                'SELECT ID AS id, COMMAND AS command, STATE AS state, t.trx_id, t.trx_state, t.trx_requested_lock_id,
                        CASE WHEN INFO LIKE "%for update%" THEN "locking read"
                             WHEN INFO LIKE "insert%" THEN "insert" ELSE "other" END AS operation
                   FROM information_schema.PROCESSLIST p
                   LEFT JOIN information_schema.INNODB_TRX t ON t.trx_mysql_thread_id = p.ID
                   WHERE ID IN (?, ?)',
                array_values($ids),
            ) : [];
            throw new RuntimeException(sprintf(
                'Expected two InnoDB lock waits for %s. Ready workers: %d. Observed waiters: %d. Worker states: %s.',
                $commands[0][0],
                count($ids),
                $waiters,
                json_encode($states, JSON_THROW_ON_ERROR),
            ));
        }
        if ($beforeRelease !== null) {
            $beforeRelease();
        }
        $db->commit();

        return array_map(function (Process $process) use ($commands) {
            $exit = $process->wait();
            $failure = trim($process->getErrorOutput());
            $class = preg_match('/^Contention check failed: [\w\\\\]+$/D', $failure) ? $failure : 'Exit status '.$exit.'.';
            check($exit === 0, 'A '.$commands[0][0].' contender failed. '.$class);
            check(preg_match('/^RESULT (.+)$/m', $process->getOutput(), $match) === 1, 'A contender did not provide a result.');

            return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        }, $workers);
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop(1);
            }
        }
        DB::purge('contention_observer');
    }
}

function company(CompanyStatus $status): Company
{
    $name = 'Phase 09 '.bin2hex(random_bytes(6));
    $company = new Company(['name' => $name, 'email' => str_replace(' ', '-', strtolower($name)).'@example.test', 'phone' => '0000000000']);
    $company->forceFill(['status' => $status])->save();

    return $company;
}

function verifyActivation(User $platform, Plan $plan, bool $competing): void
{
    $company = company(CompanyStatus::Active);
    User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
    $subscription = app(SubscriptionService::class)->create($platform, $company->id, $plan->id, BillingCycle::Monthly);

    // The public create flow prevents two pending rows. This disposable fixture models pre-existing pending records.
    $other = $competing ? $subscription->replicate() : $subscription;
    if ($competing) {
        $other->save();
    }
    $results = race(
        fn () => Company::query()->lockForUpdate()->findOrFail($company->id),
        [['activate', $platform->id, $subscription->id, null], ['activate', $platform->id, $other->id, null]],
    );
    $successes = array_values(array_filter($results, fn (array $result) => $result['status'] === 200));
    $conflicts = array_values(array_filter($results, fn (array $result) => $result['status'] === 409));
    $expected = $competing ? 'subscription_overlap' : 'subscription_activation_invalid';
    check(count($successes) === 1 && count($conflicts) === 1 && $conflicts[0]['value'] === $expected, 'Unexpected activation outcomes.');

    $active = $company->subscriptions()->where('status', 'active')->sole();
    $payment = Payment::query()->where('company_id', $company->id)->sole();
    check($payment->subscription_id === $active->id && $payment->status->value === 'paid'
        && $payment->amount === $plan->monthly_price && $payment->currency === $plan->currency
        && $payment->paid_at->eq($active->starts_at)
        && $active->expires_at->eq($active->starts_at->copy()->addMonthNoOverflow())
        && $active->activated_by === $platform->id, 'Activation dates or payment invariants were violated.');
    check(AppNotification::query()->where('company_id', $company->id)->where('type', 'subscription.activated')->count() === 1,
        'Expected one activation notification.');
    if ($competing) {
        $pending = $company->subscriptions()->where('status', 'pending')->sole();
        check($pending->starts_at === null && $pending->expires_at === null && $pending->activated_by === null
            && !$pending->payments()->exists(), 'The losing subscription was partially changed.');
    }
    echo ($competing ? 'B' : 'A').": 2 lock waiters, 1 activation, 1 payment, 1 notification, 409 {$expected}.".PHP_EOL;
}

function verifyCompanyTransitions(User $platform): void
{
    $company = company(CompanyStatus::Pending);
    User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
    $results = race(
        fn () => Company::query()->lockForUpdate()->findOrFail($company->id),
        [['transition', $platform->id, $company->id, 'approve'], ['transition', $platform->id, $company->id, 'reject']],
    );
    $company->refresh();
    $approved = $company->status === CompanyStatus::Active;
    $notice = AppNotification::query()->where('company_id', $company->id)->sole();
    check(in_array(['status' => 200, 'value' => $company->status->value], $results, true)
        && in_array(['status' => 409, 'value' => 'company_transition_invalid'], $results, true)
        && ($approved
            ? $company->approved_at !== null && $company->approved_by === $platform->id && $company->rejection_reason === null
            : $company->status === CompanyStatus::Rejected && $company->approved_at === null
                && $company->approved_by === null && $company->rejection_reason === 'Disposable contention fixture.')
        && $notice->type === ($approved ? 'company.approved' : 'company.rejected')
        && !$company->subscriptions()->exists(), 'Company transition and notification are inconsistent.');
    echo "C: 2 lock waiters, final status {$company->status->value}, 1 notification, 409 company_transition_invalid.".PHP_EOL;
}

function verifyOverrides(User $platform, Plan $plan): void
{
    $company = company(CompanyStatus::Active);
    $actor = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
    $employee = User::factory()->forCompany($company, UserRole::WarehouseEmployee)->create();
    $foreign = User::factory()->forCompany(company(CompanyStatus::Active), UserRole::WarehouseEmployee)->create();
    $service = app(SubscriptionService::class);
    $subscription = $service->create($platform, $company->id, $plan->id, BillingCycle::Monthly);
    $service->activate($platform, (string) $subscription->id, true);
    $results = race(
        fn () => User::query()->whereKey([$actor->id, $employee->id])->orderBy('id')->lockForUpdate()->get(),
        [['override', $actor->id, $employee->id, 'grant'], ['override', $actor->id, $employee->id, 'revoke']],
    );

    check(array_column($results, 'status') === [200, 200] && array_column($results, 'value') === ['grant', 'revoke']
        && $results[0]['ordered_at'] !== $results[1]['ordered_at'], 'Override commits could not be ordered.');
    usort($results, fn ($first, $second) => strcmp($first['ordered_at'], $second['ordered_at']));
    $first = $results[0]['value'];
    $last = $results[1]['value'];
    $override = UserPermission::query()->where('user_id', $employee->id)->sole();
    $permissions = app(PermissionService::class);
    check($override->permission === 'company.reports.view' && $override->effect->value === $last
        && $permissions->hasPermission($employee, 'company.reports.view') === ($last === 'grant'),
        'The effective permission does not match the last locked writer.');

    foreach ([[$employee, 'company.employees.manage'], [$foreign, 'company.reports.view']] as [$target, $permission]) {
        try {
            $permissions->grant($actor, $target, $permission);
            throw new RuntimeException('An invalid permission write was accepted.');
        } catch (AuthorizationException) {
            // Expected for a ceiling violation and a cross-tenant write.
        }
    }
    check(UserPermission::query()->count() === 1, 'An invalid write produced an override.');
    echo "D: 2 lock waiters, write order {$first} then {$last}, 1 override, effective permission matches; ceiling and tenant denials passed.".PHP_EOL;
}

function verifyNotificationDeduplication(): void
{
    $company = company(CompanyStatus::Active);
    $owner = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
    $results = race(
        fn () => app(NotificationService::class)->send($owner, $company->id, 'company.fixture', 'Original event', 'Original content.', 'phase09-event', []),
        [['notify', $owner->id, $company->id, null], ['notify', $owner->id, $company->id, null]],
    );
    $notice = AppNotification::query()->where('user_id', $owner->id)->sole();
    check(array_column($results, 'status') === [200, 200] && $notice->title === 'Original event'
        && $notice->message === 'Original content.' && $notice->deduplication_key === 'phase09-event',
        'Notification deduplication or preservation failed.');
    echo 'E: 2 lock waiters, both retries completed, 1 notification with its original content.'.PHP_EOL;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

try {
    isolatedConnection();
    if (($argv[1] ?? null) === '--worker') {
        worker(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR));
        exit(0);
    }

    $tables = ['user_permissions', 'notifications', 'payments', 'subscriptions', 'sessions', 'users', 'companies', 'plans', 'cache'];
    foreach ($tables as $table) {
        check(!DB::table($table)->exists(), 'Use an empty migrated test schema. Table is populated: '.$table);
    }

    try {
        $platform = User::factory()->superAdmin()->create();
        $plan = Plan::create(['name' => 'Phase 09 disposable plan', 'monthly_price' => '29.15', 'currency' => 'USD']);
        verifyActivation($platform, $plan, false);
        verifyActivation($platform, $plan, true);
        verifyCompanyTransitions($platform);
        verifyOverrides($platform, $plan);
        verifyNotificationDeduplication();
    } finally {
        DB::transaction(function () use ($tables) {
            DB::table('companies')->whereNotNull('approved_by')->update(['approved_by' => null]);
            foreach ($tables as $table) {
                DB::table($table)->delete();
                check(!DB::table($table)->exists(), 'Fixture cleanup did not empty '.$table.'.');
            }
        });
        echo 'Verified disposable contention fixtures removed.'.PHP_EOL;
    }
} catch (Throwable $error) {
    // Avoid printing query bindings or configuration from connection exceptions.
    fwrite(STDERR, ($error instanceof RuntimeException && get_class($error) === RuntimeException::class
        ? $error->getMessage() : 'Contention check failed: '.get_class($error)).PHP_EOL);
    exit(1);
}
