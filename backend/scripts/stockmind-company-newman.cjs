'use strict';

const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { readFileSync, unlinkSync, writeFileSync } = require('node:fs');
const { dirname, resolve } = require('node:path');
const { once } = require('node:events');
const { createServer } = require('node:net');
const { createInterface } = require('node:readline/promises');

const backend = resolve(__dirname, '..');
const php = process.env.PHP_BINARY || 'php';
const baseUrl = 'http://127.0.0.1:18081';
const secret = () => randomBytes(18).toString('base64');
const passwords = {
    fixture_password: secret(),
    company_admin_password: secret(),
    platform_admin_password: secret(),
    temporary_employee_password: secret(),
    reset_employee_password: secret(),
    replacement_employee_password: '  '+secret()+'!"\\{}  ',
};
const env = {
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_KEY: 'base64:'+randomBytes(32).toString('base64'),
    APP_URL: baseUrl,
    FRONTEND_URL: 'http://localhost:5173',
    SANCTUM_STATEFUL_DOMAINS: 'localhost:5173',
    SESSION_DRIVER: 'database',
    SESSION_CONNECTION: 'null',
    SESSION_TABLE: 'sessions',
    SESSION_COOKIE: 'stockmind_company_test',
    SESSION_DOMAIN: 'null',
    SESSION_SECURE_COOKIE: 'false',
    CACHE_STORE: 'database',
    DB_CACHE_CONNECTION: 'null',
    DB_CACHE_LOCK_CONNECTION: 'null',
    DB_CACHE_TABLE: 'cache',
    DB_CACHE_LOCK_TABLE: 'cache_locks',
    LOG_CHANNEL: 'null',
};

function database(action, input) {
    const result = spawnSync(php, ['scripts/stockmind-company-test-support.php', action], {
        cwd: backend, env, input: input ? JSON.stringify(input) : undefined, encoding: 'utf8', windowsHide: true,
    });
    assert.equal(result.status, 0, 'Isolated fixture operation failed: '+action);
    return JSON.parse(result.stdout.trim());
}

function readJson(file) {
    return JSON.parse(readFileSync(resolve(backend, 'postman', file), 'utf8'));
}

async function reservePort(port) {
    const check = createServer().listen(port, '127.0.0.1');
    await once(check, 'listening');
    await new Promise((done, fail) => check.close(error => error ? fail(error) : done()));
}

async function stop(server) {
    if (server?.pid && server.exitCode === null && server.signalCode === null) {
        const exited = once(server, 'exit');
        server.kill();
        await exited;
    }
}

async function ready(server, url) {
    for (let attempt = 0; attempt < 60; attempt++) {
        if (server.exitCode !== null) break;
        const response = await fetch(url+'/api/health', { signal: AbortSignal.timeout(1000) }).catch(() => null);
        if (response?.ok && (await response.json()).database === 'connected') return;
        await new Promise(done => setTimeout(done, 150));
    }
    throw new Error('Disposable HTTP server did not become healthy.');
}

function collectionEnvironment(fixtures, allowMutations) {
    const environment = readJson('STOCKMIND_Company_Local.postman_environment.json');
    const settings = { ...passwords, ...fixtures, base_url: baseUrl, allow_mutations: String(allowMutations) };
    for (const variable of environment.values) {
        if (variable.key.endsWith('_password') || variable.key.endsWith('_email')) {
            assert.equal(variable.value, '', 'Exported account values must be empty.');
        }
        if (Object.hasOwn(settings, variable.key)) variable.value = String(settings[variable.key]);
    }

    return environment;
}

async function runCollection(fixtures) {
    const newman = require(process.env.NEWMAN_MODULE || 'newman');
    const collection = readJson('STOCKMIND_Company.postman_collection.json');
    const environment = collectionEnvironment(fixtures, true);
    const items = collection.item.flatMap(folder => folder.item);
    const started = [];
    const status = new Map();
    await new Promise((done, fail) => {
        newman.run({ collection, environment, timeoutRequest: 10000, timeout: 480000 }, (error, summary) => {
            if (error || !summary) return fail(new Error('Company Newman runtime did not complete.'));
            const { stats, failures } = summary.run;
            const skipped = items.length - status.size;
            const runtime = stats.prerequestScripts.failed + stats.testScripts.failed + stats.requests.failed;
            console.log('Company | requests='+status.size+' assertions='+stats.assertions.total
                +' failures='+failures.length+' skipped='+skipped+' runtime='+runtime);
            for (const failure of failures) {
                console.error('Failed: '+(failure.source?.name ?? 'runtime')+' ['+(failure.at ?? 'check')+']');
            }
            if (failures.length || skipped || runtime || started.length !== items.length) {
                return fail(new Error('Company Newman verification did not pass.'));
            }
            done();
        }).on('beforeRequest', (_error, args) => started.push(args.item.name)).on('request', (error, args) => {
            if (!error && args.response) status.set(args.item.name, args.response.code);
            console.log(args.item.name+' '+(args.response?.code ?? 'no response'));
        });
    });
}

async function waitForDesktop(fixtures) {
    const path = resolve(dirname(process.env.STOCKMIND_TEST_DATADIR), 'stockmind-company-desktop-'+randomBytes(5).toString('hex')+'.json');
    writeFileSync(path, JSON.stringify(collectionEnvironment(fixtures, false), null, 2), { flag: 'wx', mode: 0o600 });
    console.log('Import the private disposable environment at '+path);
    const terminal = createInterface({ input: process.stdin, output: process.stdout });
    try {
        await new Promise(done => {
            terminal.once('close', done);
            terminal.once('SIGINT', done);
            terminal.question('Press Enter after the Desktop walkthrough to remove the fixtures and stop the server. ').then(done, done);
        });
    } finally {
        terminal.close();
        unlinkSync(path);
    }
}

async function main() {
    await reservePort(18081);
    const proof = database('verify');
    console.log('Verified '+proof.engine+' '+proof.database+' port '+proof.port
        +' / '+proof.application+' / '+proof.session_driver+' sessions / '+baseUrl);
    const fixtures = database('seed', passwords);
    let server;
    try {
        server = spawn(php, ['-S', '127.0.0.1:18081',
            resolve(backend, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], {
            env, cwd: resolve(backend, 'public'), windowsHide: true, stdio: 'ignore',
        });
        await ready(server, baseUrl);
        if (process.argv.includes('--desktop')) {
            await waitForDesktop(fixtures);
        } else {
            await runCollection(fixtures);
        }
    } finally {
        await stop(server);
        assert.equal(database('cleanup').clean, true);
        console.log('Verified fixture tables empty and owned Company HTTP server stopped.');
    }
}

module.exports = { backend, php, env, passwords, database, reservePort, ready, stop };

if (require.main === module) {
    main().catch(error => {
        console.error(error.message);
        process.exitCode = 1;
    });
}
