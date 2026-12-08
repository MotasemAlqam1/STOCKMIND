<?php

use App\Enums\UserRole;
use App\Models\{Company, Plan, User, UserPermission};
use App\Services\{EmployeeCapacity, PermissionService, TenantSessionCredentials};
use App\Services\Company\{EmployeePermissionService, EmployeeService};
use App\Services\Platform\{PlatformUserService, SubscriptionService};
use App\Support\Platform\Conflict;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};

require __DIR__.'/stockmind-concurrency-check.php';
require __DIR__.'/stockmind-company-test-support.php';

function companyWorker(array $command): void
{
    [$operation, $actorId, $value] = $command;
    DB::statement('SET SESSION innodb_lock_wait_timeout = 14');
    $connectionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $actor = User::query()->findOrFail($actorId);
    $request = Request::create('/api/company/employees', 'POST');
    $request->setUserResolver(fn () => $actor);
    $request->setLaravelSession(app('session.store'));
    $guard = Auth::guard('web');
    $guard->setUser($actor);
    $request->session()->put($guard->getName(), $actor->id);
    app(TenantSessionCredentials::class)->pin($request, $actor);

    try {
        $result = DB::transaction(function () use ($actor, $operation, $value, $request, $connectionId) {
            $key = 'phase03-worker-'.$connectionId;
            DB::table('cache')->insert(['key' => $key, 'value' => '', 'expiration' => 0]);
            fwrite(STDOUT, 'READY '.$connectionId.PHP_EOL);
            fflush(STDOUT);

            $employees = app(EmployeeService::class);
            if ($operation === 'platform') {
                $result = app(PlatformUserService::class)->setActive($actor, (string) $value, true)->id;
            } else {
                $result = app(TenantContext::class)->runFor($actor, fn () => match ($operation) {
                    'create' => $employees->create($request, ['name' => 'Disposable contender', 'role' => 'warehouse_employee',
                        'email' => $value, 'password' => bin2hex(random_bytes(18))])->id,
                    'activate' => $employees->setActive($request, (string) $value, true)->id,
                    'role' => $employees->changeRole($request, (string) $value, UserRole::WarehouseEmployee)->role->value,
                    'override' => count(app(EmployeePermissionService::class)->upsert($request, (string) $value, [
                        ['permission' => 'company.ai.use', 'effect' => 'grant'],
                    ])['overrides']),
                });
            }
            DB::table('cache')->where('key', $key)->delete();

            return $result;
        });
        $answer = ['status' => $operation === 'create' ? 201 : 200, 'value' => $result];
    } catch (Conflict $error) {
        $answer = ['status' => 409, 'value' => $error->render()->getData(true)['code']];
    } catch (HttpResponseException $error) {
        $response = $error->getResponse();
        $answer = ['status' => $response->getStatusCode(), 'value' => $response->getData(true)['code']];
    } catch (AuthorizationException) {
        $answer = ['status' => 403, 'value' => 'authorization_denied'];
    }

    echo 'RESULT '.json_encode($answer, JSON_THROW_ON_ERROR).PHP_EOL;
}

function runCompanyContention(): void
{
    companyTestEmpty();
    try {
        $platform = User::factory()->superAdmin()->create();
        $plan = Plan::create(['name' => 'Disposable contention tier', 'monthly_price' => '29.15', 'currency' => 'USD']);
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $scenario) {
            $company = companyTestCompany('capacity-'.strtolower($scenario));
            $actor = User::factory()->forCompany($company, UserRole::CompanyAdmin)->create();
            $first = User::factory()->forCompany($company, UserRole::WarehouseManager)->create(['is_active' => $scenario === 'E']);
            $second = User::factory()->forCompany($company, UserRole::WarehouseEmployee)->create(['is_active' => false]);
            $subscription = companyTestSubscription($company, $plan, 1);
            $email = 'contender-'.bin2hex(random_bytes(7)).'@example.test';
            $otherEmail = 'contender-'.bin2hex(random_bytes(7)).'@example.test';

            $commands = match ($scenario) {
                'A' => [['create', $actor->id, $email], ['create', $actor->id, $otherEmail]],
                'B' => [['activate', $actor->id, $first->id], ['activate', $actor->id, $second->id]],
                'C', 'F' => [['create', $actor->id, $email], ['platform', $platform->id, $first->id]],
                'D' => [['activate', $actor->id, $first->id], ['platform', $platform->id, $first->id]],
                'E' => [['role', $actor->id, $first->id], ['override', $actor->id, $first->id]],
            };
            $results = race(fn () => Company::query()->lockForUpdate()->findOrFail($company->id), $commands, __FILE__,
                $scenario === 'F' ? fn () => app(SubscriptionService::class)->cancel($platform, (string) $subscription->id) : null);

            $rows = EmployeeCapacity::employees(User::query()->where('company_id', $company->id));
            $active = (clone $rows)->where('is_active', true)->count();
            $total = $rows->count();
            $notices = $first->notifications()->where('type', 'user.activated')->count();
            $created = User::query()->whereIn('email', [$email, $otherEmail])->count();
            $overrides = UserPermission::query()->where('user_id', $first->id)->count();
            $outcomes = array_column($results, 'status');
            sort($outcomes);

            if (in_array($scenario, ['A','B','C'], true)) {
                $denied = array_values(array_filter($results, fn ($result) => $result['status'] === 409));
                check(count($denied) === 1 && $denied[0]['value'] === 'employee_limit_reached' && $active === 1
                    && in_array($outcomes[0], [200, 201], true) && $total === 2 + $created
                    && ($scenario !== 'A' || $created === 1) && ($scenario !== 'B' || $created === 0), $scenario.' capacity invariant failed.');
            } elseif ($scenario === 'D') {
                check($outcomes === [200, 200] && $active === 1 && $total === 2 && $first->fresh()->is_active
                    && $notices <= 1 && $results[0]['value'] === $results[1]['value'], 'D idempotency invariant failed.');
            } elseif ($scenario === 'E') {
                check($results[0]['status'] === 200 && in_array($results[1]['status'], [200, 403], true)
                    && $first->fresh()->role === UserRole::WarehouseEmployee && $overrides === 0
                    && !app(PermissionService::class)->hasPermission($first, 'company.ai.use'), 'E permission invariant failed.');
            } else {
                check($outcomes === [403, 409] && array_column($results, 'value') === ['subscription_inactive', 'subscription_inactive']
                    && $active === 0 && $created === 0 && $total === 2
                    && $subscription->fresh()->status->value === 'cancelled', 'F lifecycle invariant failed.');
            }
            $results = array_map(fn ($row) => ['status' => $row['status'], 'value' => is_int($row['value']) ? 'record' : $row['value']], $results);
            echo json_encode(['scenario' => $scenario, 'workers' => 2, 'observed_lock_waits' => 2,
                'outcomes' => $results, 'active' => $active, 'employees' => $total, 'created' => $created,
                'activation_notices' => $notices, 'overrides' => $overrides, 'subscription' => $subscription->fresh()->status->value,
                'status' => 'PASS'], JSON_THROW_ON_ERROR).PHP_EOL;
        }
    } finally {
        companyTestCleanup();
        echo 'Verified Company contention fixtures removed.'.PHP_EOL;
    }
}

try {
    [, $proof] = companyTestBoot();
    if (($argv[1] ?? '') === '--worker') {
        companyWorker(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR));
    } else {
        echo json_encode($proof, JSON_THROW_ON_ERROR).PHP_EOL;
        runCompanyContention();
    }
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof RuntimeException && get_class($error) === RuntimeException::class
        ? $error->getMessage() : 'Contention check failed: '.get_class($error)).PHP_EOL);
    exit(1);
}
