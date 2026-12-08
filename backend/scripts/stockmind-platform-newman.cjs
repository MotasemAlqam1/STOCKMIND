
'use strict';

const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { readFileSync } = require('node:fs');
const { createServer } = require('node:net');
const { resolve } = require('node:path');
const { once } = require('node:events');

const backend = resolve(__dirname, '..');
const php = process.env.PHP_BINARY || 'php';
const newman = require(process.env.NEWMAN_MODULE || 'newman');
const baseUrl = 'http://127.0.0.1:18081';
const suffix = randomBytes(8).toString('hex');
const secret = () => randomBytes(24).toString('base64');
const credentials = {
    admin_email: 'phase06-platform-' + suffix + '@example.test',
    admin_password: secret(),
    demo_password: secret(),
    secondary_admin_email: 'phase06-secondary-' + suffix + '@example.test',
    secondary_admin_password: secret(),
    tenant_password: secret(),
    new_admin_password: '  ' + randomBytes(16).toString('hex') + '!"\\{{tenant_password}}  ',
};

const env = {
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    APP_URL: baseUrl,
    FRONTEND_URL: 'http://localhost:5173',
    SANCTUM_STATEFUL_DOMAINS: 'localhost:5173',
    SESSION_DRIVER: 'database',
    SESSION_CONNECTION: 'null',
    SESSION_TABLE: 'sessions',
    SESSION_COOKIE: 'stockmind_phase06_session',
    SESSION_DOMAIN: 'null',
    SESSION_SECURE_COOKIE: 'false',
    CACHE_STORE: 'database',
    CACHE_PREFIX: 'stockmind_phase06_' + suffix,
    DB_CACHE_CONNECTION: 'null',
    DB_CACHE_TABLE: 'cache',
    DB_CACHE_LOCK_CONNECTION: 'null',
    DB_CACHE_LOCK_TABLE: 'cache_locks',
    STOCKMIND_ADMIN_EMAIL: credentials.admin_email,
    STOCKMIND_ADMIN_PASSWORD: credentials.admin_password,
    STOCKMIND_DEMO_PASSWORD: credentials.demo_password,
    STOCKMIND_RUN_SECONDARY_EMAIL: credentials.secondary_admin_email,
    STOCKMIND_RUN_SECONDARY_PASSWORD: credentials.secondary_admin_password,
};

const temporaryTables = ['payments', 'subscriptions', 'notifications', 'sessions', 'users', 'companies', 'plans'];
const bootstrap = String.raw`<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
$database = $db->getDatabaseName();
if (!in_array($db->getDriverName(), ['mysql', 'mariadb'], true)
    || $db->getConfig('host') !== '127.0.0.1'
    || (int) $db->getConfig('port') <= 3306
    || !preg_match('/^stockmind_phase0[56]_test_[a-f0-9]{12}$/D', $database)
    || config('app.url') !== 'http://127.0.0.1:18081'
    || config('session.driver') !== 'database'
    || config('session.connection') !== null || config('session.table') !== 'sessions'
    || config('cache.default') !== 'database' || config('cache.prefix') !== getenv('CACHE_PREFIX')
    || config('cache.stores.database.connection') !== null || config('cache.stores.database.lock_connection') !== null
    || config('cache.stores.database.table') !== 'cache' || config('cache.stores.database.lock_table') !== 'cache_locks') exit(1);
$actual = $db->selectOne('select database() as name, @@port as port');
if ($actual->name !== $database || (int) $actual->port !== (int) $db->getConfig('port')) exit(1);
`;

function database(code, label, expected) {
    const result = spawnSync(php, [], { input: bootstrap + code, env, cwd: backend, encoding: 'utf8', windowsHide: true });
    const output = result.stdout.trim();
    if (result.status !== 0 || !expected.test(output)) {
        throw new Error(label + ' failed. Check the isolated database settings and migrations.');
    }
    return output;
}

function readJson(name) {
    return JSON.parse(readFileSync(resolve(backend, 'postman', name), 'utf8'));
}

function runCollection(collectionFile, environmentFile) {
    const collection = readJson(collectionFile);
    const environment = readJson(environmentFile);
    const settings = { ...credentials, base_url: baseUrl, allow_mutations: 'true' };
    for (const variable of environment.values) {
        if (Object.hasOwn(credentials, variable.key) && variable.key.endsWith('password')) {
            assert.equal(variable.value, '', 'Exported password field must be empty.');
        }
        if (Object.hasOwn(settings, variable.key)) variable.value = settings[variable.key];
    }
    const items = collection.item.flatMap(item => item.item || [item]);
    const requests = new Map();
    return new Promise((done, fail) => {
        newman.run({ collection, environment, timeoutRequest: 10000 }, (error, summary) => {
            if (error || !summary) return fail(new Error(collection.info.name + ' runtime failed.'));
            const stats = summary.run.stats;
            const count = stats.requests.total;
            const failedNames = new Set(summary.run.failures.map(failure => failure.source?.name || 'runtime'));
            const badStatuses = [...requests.values()].filter(status => !status).length;
            const runtime = stats.prerequestScripts.failed + stats.testScripts.failed + stats.requests.failed;
            const failures = summary.run.failures.length;
            const passed = [...requests].filter(([name, status]) => status && !failedNames.has(name)).length;
            console.log(collection.info.name + ' | requests=' + count + ', passed=' + passed
                + ', assertions=' + stats.assertions.total + ', failures=' + failures
                + ', skipped or not reached=' + (items.length - count) + ', runtime errors=' + runtime);
            if (failures) console.log('Failed checks in: ' + [...failedNames].join(', '));
            if (count !== items.length || failures || badStatuses || runtime) {
                return fail(new Error(collection.info.name + ' did not complete successfully.'));
            }
            done();
        }).on('request', (error, args) => {
            const status = args.response?.code || 0;
            requests.set(args.item.name, status);
            console.log(args.item.name + ' ' + status);
        });
    });
}

async function reserveLoopback() {
    const listener = createServer();
    listener.listen(18081, '127.0.0.1');
    await once(listener, 'listening');
    await new Promise((done, fail) => listener.close(error => error ? fail(error) : done()));
}

async function main() {
    await reserveLoopback();
    const verified = database(String.raw`
foreach (` + JSON.stringify(temporaryTables).replace(/"/g, "'") + String.raw` as $table) {
    if ($db->table($table)->exists()) exit(1);
}
echo $database.' on port '.$actual->port;
`, 'Verification of empty isolated schema', /^stockmind_phase0[56]_test_[a-f0-9]{12} on port \d+$/);
    console.log('Verified ' + verified + '.');
    let server;
    try {
        database(String.raw`
foreach ([Database\Seeders\SuperAdminSeeder::class, Database\Seeders\PlanSeeder::class, Database\Seeders\StockmindDemoSeeder::class] as $seeder) {
    $app->make($seeder)->run();
}
$user = new App\Models\User(['name' => 'Disposable Secondary Admin',
    'email' => getenv('STOCKMIND_RUN_SECONDARY_EMAIL'), 'password' => getenv('STOCKMIND_RUN_SECONDARY_PASSWORD')]);
$user->role = App\Enums\UserRole::SuperAdmin;
$user->save();
echo 'DISPOSABLE_ACCOUNTS_SEEDED';
`, 'Seeding disposable accounts', /^DISPOSABLE_ACCOUNTS_SEEDED$/);
        server = spawn(php, ['-S', '127.0.0.1:18081',
            resolve(backend, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {
            env, cwd: resolve(backend, 'public'), windowsHide: true, stdio: 'ignore',
        });
        server.on('error', () => {});
        for (let attempt = 0; ; attempt++) {
            if (server.exitCode !== null || attempt >= 40) throw new Error('Isolated Laravel server failed to start.');
            const health = await fetch(baseUrl + '/up', { signal: AbortSignal.timeout(1000) }).catch(() => null);
            if (health?.ok) break;
            await new Promise(done => setTimeout(done, 150));
        }

        await runCollection('STOCKMIND_Auth.postman_collection.json', 'STOCKMIND_Local.postman_environment.json');
        if (!process.argv.includes('--auth-only')) {
            await runCollection('STOCKMIND_Platform.postman_collection.json', 'STOCKMIND_Platform_Local.postman_environment.json');
        }
    } finally {
        if (server?.pid && server.exitCode === null && server.signalCode === null) {
            const exited = once(server, 'exit');
            server.kill();
            await exited;
        }

        // The preflight required these tables to be empty in a dedicated schema.
        database(String.raw`
$db->transaction(function () use ($db) {
    // Break the companies-to-approver reference before removing the disposable accounts.
    $db->table('companies')->whereNotNull('approved_by')->update(['approved_by' => null]);
    foreach (` + JSON.stringify(temporaryTables).replace(/"/g, "'") + String.raw` as $table) {
        $db->table($table)->delete();
        if ($db->table($table)->exists()) throw new RuntimeException('Fixture rows remain.');
    }
    $prefix = config('cache.prefix');
    $keyColumn = $db->getQueryGrammar()->wrap('key');
    foreach (['cache', 'cache_locks'] as $table) {
        $db->table($table)->whereRaw("LEFT({$keyColumn}, ?) = ?", [strlen($prefix), $prefix])->delete();
    }
});
echo 'Disposable fixture rows removed.';
`, 'Isolated fixture cleanup', /^Disposable fixture rows removed\.$/);
        console.log('Disposable fixture rows removed from the isolated schema.');
    }
}

main().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
