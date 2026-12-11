'use strict';

const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { backend, php, env: shared, reservePort, stop } = require('./stockmind-company-newman.cjs');

const base = 'http://127.0.0.1:18081';
const nonce = randomBytes(32).toString('hex');
const password = randomBytes(24).toString('hex');
const env = {
    ...shared, APP_URL: base,
    APP_CONFIG_CACHE: resolve(process.env.STOCKMIND_TEST_DATADIR || '', 'm07-unconfigured-cache.php'),
    CACHE_PREFIX: 'stockmind_m07_fixture_' + nonce.slice(0, 12),
    STOCKMIND_M07_PROOF: nonce, STRIPE_SECRET_KEY: 'sk_test_' + 'fixtureOnly',
    STRIPE_ACCOUNT_ID: 'acct_fixture', STRIPE_CHECKOUT_ENABLED: 'true',
    STRIPE_CHECKOUT_ORIGIN: shared.FRONTEND_URL,
    STRIPE_WEBHOOK_SECRET: 'whsec_' + randomBytes(24).toString('hex'),
};

function execute(action, input) {
    const result = spawnSync(php, ['scripts/stockmind-m07-test-support.php', action], {
        cwd: backend, env, encoding: 'utf8', windowsHide: true,
        input: input ? JSON.stringify(input) : undefined, timeout: 25000,
    });
    assert.equal(result.status, 0, 'Milestone 07 fixture operation failed: ' + action);
    return JSON.parse(result.stdout);
}

const assets = file => JSON.parse(readFileSync(resolve(backend, 'postman', file), 'utf8'));

async function verifyHttp(proof) {
    for (let attempt = 0; attempt < 60; attempt++) {
        const response = await fetch(base + '/__stockmind_m07_fixture_verify', { signal: AbortSignal.timeout(1000) }).catch(() => null);
        if (response?.ok) {
            assert.deepEqual(await response.json(), proof, 'HTTP proof must match the CLI-verified fixture');
            return;
        }
        await new Promise(done => setTimeout(done, 125));
    }
    throw new Error('Disposable Milestone 07 HTTP server did not become ready.');
}

async function runCollection(newman, suite, proof, fixtures) {
    const collection = assets('STOCKMIND_' + suite + '.postman_collection.json');
    const environment = assets('STOCKMIND_Milestone_07_Local.postman_environment.json');
    const settings = {
        ...fixtures, base_url: base, allow_mutations: 'true', fixture_password: password,
        proof_nonce: nonce, proof_schema: proof.database, proof_port: proof.port,
    };
    for (const variable of environment.values) {
        if (!['base_url', 'frontend_url', 'allow_mutations'].includes(variable.key)) {
            assert.equal(variable.value, '', 'Exported fixture values must be blank.');
        }
        if (Object.hasOwn(settings, variable.key)) variable.value = String(settings[variable.key]);
    }
    const expected = collection.item.reduce((total, folder) => total + folder.item.length, 0);
    let responses = 0;
    await new Promise((done, fail) => {
        newman.run({ collection, environment, timeout: 120000, timeoutRequest: 15000, ignoreRedirects: true }, (error, summary) => {
            if (error || !summary) return fail(new Error(suite + ' Newman run did not finish.'));
            const { stats, failures } = summary.run;
            console.log(suite + ' | requests=' + responses + ' assertions=' + stats.assertions.total
                + ' failures=' + failures.length + ' skipped=' + (expected - responses));
            failures.forEach(item => console.error('Failed: ' + (item.source?.name ?? 'runtime') + ' [' + (item.at ?? 'check') + ']'));
            if (responses !== expected || failures.length || stats.requests.failed || stats.testScripts.failed || stats.prerequestScripts.failed) {
                return fail(new Error(suite + ' Newman verification failed.'));
            }
            done();
        }).on('request', (error, args) => {
            if (!error && args.response) responses++;
            console.log(suite + ' | ' + args.item.name + ' | ' + (args.response?.code ?? 'no response'));
        });
    });
}

async function main() {
    assert.match(process.env.DB_DATABASE || '', /^stockmind_phase06_test_[a-f0-9]{12}$/);
    assert.equal(process.env.DB_HOST, '127.0.0.1');
    assert.ok(Number(process.env.DB_PORT) > 3306 && process.env.STOCKMIND_TEST_DATADIR);
    const newman = require(process.env.NEWMAN_MODULE || 'newman');
    await reservePort(18081);
    const proof = execute('verify');
    let fixtures;
    let server;
    try {
        fixtures = execute('seed', { password });
        const before = execute('state', fixtures);
        server = spawn(php, ['-S', '127.0.0.1:18081', resolve(backend, 'scripts/stockmind-m07-test-router.php')], {
            cwd: backend, env, windowsHide: true, stdio: 'ignore',
        });
        await verifyHttp(proof);
        console.log('Verified disposable MariaDB and real Laravel HTTP with isolated provider doubles.');
        await runCollection(newman, 'Stripe', proof, fixtures);
        const billing = execute('state', fixtures);
        assert.deepEqual(billing, {
            paid: 'paid', paid_amount: '1.25', currency: 'USD', paid_term: 'active', activation_method: 'stripe',
            paid_count: 1, checkout_count: 1, operational: true, ai_purchased: true, forecasting_purchased: false,
            review_term: 'pending', review_payment: 'paid', notifications: 1, manual_paid: 2,
            events: [
                { event_id: 'evt_fixtureMismatch', status: 'failed', error_message: 'checkout_identity_or_amount_mismatch' },
                { event_id: 'evt_fixturePaid', status: 'processed', error_message: null },
                { event_id: 'evt_fixtureReview', status: 'failed', error_message: 'company_inactive' },
            ],
            stock: before.stock, movements: before.movements, orders: before.orders, chats: 0,
        }, 'Stripe commit and reconciliation invariants');
        await runCollection(newman, 'AI', proof, fixtures);
        assert.deepEqual(execute('state', fixtures), { ...billing, chats: 4 }, 'AI may write only the four expected chat turns');
        console.log('Committed Stripe invariants verified. AI left billing, purchasing, stock, movements and notifications unchanged.');
    } finally {
        await stop(server);
        if (fixtures) assert.deepEqual(execute('cleanup'), { clean: true });
    }
}

main().catch(error => {
    console.error(error.message.split(/\r?\n/)[0]);
    process.exitCode = 1;
});
