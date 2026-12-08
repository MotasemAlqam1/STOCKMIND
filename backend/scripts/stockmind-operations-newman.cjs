'use strict';

const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { readFileSync, unlinkSync, writeFileSync } = require('node:fs');
const { dirname, resolve } = require('node:path');
const { createInterface } = require('node:readline/promises');
const { backend, php, env: companyEnv, reservePort, stop } = require('./stockmind-company-newman.cjs');

const base = 'http://127.0.0.1:18081';
const nonce = randomBytes(32).toString('hex');
const secret = '  ' + randomBytes(20).toString('base64') + '!"\\{}  ';
const env = { ...companyEnv, CACHE_PREFIX: 'stockmind_operations_' + nonce.slice(0, 12), STOCKMIND_OPERATIONS_PROOF: nonce };

function fixture(script, command, input) {
    const run = spawnSync(php, [script, command], {
        cwd: backend, env, input: input ? JSON.stringify(input) : undefined, encoding: 'utf8', windowsHide: true,
    });
    assert.equal(run.status, 0, 'Operations fixture command failed: ' + command);
    return JSON.parse(run.stdout);
}

function exportFile(suite, suffix) {
    return JSON.parse(readFileSync(resolve(backend, 'postman', 'STOCKMIND_' + suite + '_' + suffix + '.json'), 'utf8'));
}

function environmentFor(suite, fixtures, proof, mutations) {
    const environment = exportFile(suite, 'Local.postman_environment');
    assert.ok(environment.name.endsWith('Disposable Local'));
    const values = Object.fromEntries(environment.values.map(entry => [entry.key, entry.value]));
    assert.equal(values.base_url, base);
    assert.equal(values.frontend_url, env.FRONTEND_URL);
    assert.equal(values.allow_mutations, 'false');
    const settings = { ...fixtures, fixture_password: secret, proof_nonce: nonce, proof_schema: proof.database,
        proof_port: proof.port, allow_mutations: String(mutations) };
    for (const entry of environment.values) {
        if (entry.key !== 'allow_mutations' && Object.hasOwn(settings, entry.key)) {
            assert.ok(entry.value === '', 'Export must leave private fixture values blank.');
        }
        if (Object.hasOwn(settings, entry.key)) entry.value = String(settings[entry.key]);
    }

    return environment;
}

async function httpProof(proof) {
    for (let attempt = 0; attempt < 60; attempt++) {
        const response = await fetch(base + '/__stockmind_operations_fixture_verify', { signal: AbortSignal.timeout(1000) }).catch(() => null);
        if (response?.ok) {
            const actual = await response.json();
            assert.ok(actual.nonce === nonce && actual.cache === 'database'
                && Object.entries(proof).every(([key, value]) => actual[key] === value), 'The running Laravel process failed disposable HTTP proof.');
            return;
        }
        await new Promise(resolveWait => setTimeout(resolveWait, 150));
    }
    throw new Error('Could not prove the running Laravel HTTP fixture.');
}

async function runNewman(suite, environment, requiredEndpoints) {
    const newman = require(process.env.NEWMAN_MODULE || 'newman');
    const collection = JSON.parse(readFileSync(resolve(backend, 'postman', 'STOCKMIND_' + suite + '.postman_collection.json'), 'utf8'));
    const items = collection.item.flatMap(folder => folder.item);
    const expected = items.length;
    const contracts = new Map(items.flatMap(item => {
        const contract = item.request.description?.match(/Contract ([A-Z]+ \/api\/company\/[\w/{}-]+)/)?.[1];
        return contract ? [[item.name, contract]] : [];
    }));
    assert.equal(new Set(contracts.values()).size, requiredEndpoints);
    const started = new Set();
    const completed = new Set();
    const covered = new Set();
    const statuses = {};

    await new Promise((done, fail) => {
        newman.run({ collection, environment, timeoutRequest: 10000, timeout: 300000 }, (error, summary) => {
            if (error || !summary) return fail(new Error(suite + ' Newman runtime did not complete.'));
            const { stats, failures } = summary.run;
            const result = { suite, requests: completed.size, assertions: stats.assertions.total, failures: failures.length,
                skipped: expected - completed.size, runtime: stats.prerequestScripts.failed + stats.testScripts.failed + stats.requests.failed,
                covered: [...covered].sort(), statuses };
            console.log(JSON.stringify(result));
            for (const failure of failures) console.error('Failed: ' + (failure.source?.name ?? 'runtime') + ' [' + (failure.at ?? 'check') + ']');
            if (started.size !== expected || result.skipped || result.runtime || result.failures || covered.size !== requiredEndpoints) {
                return fail(new Error(suite + ' Newman verification failed.'));
            }
            done();
        }).on('beforeRequest', (_error, args) => started.add(args.item.name)).on('request', (error, args) => {
            if (!error && args.response) {
                const code = args.response.code;
                completed.add(args.item.name);
                statuses[code] = (statuses[code] ?? 0) + 1;
                const label = contracts.get(args.item.name);
                if (label && code >= 200 && code < 300) covered.add(label);
                console.log(args.item.name + ' ' + code);
            }
        });
    });
}

async function desktop(suite, environment) {
    const file = resolve(dirname(env.STOCKMIND_TEST_DATADIR), 'stockmind-' + suite.toLowerCase() + '-desktop-' + nonce.slice(0, 12) + '.json');
    writeFileSync(file, JSON.stringify(environment, null, 2), { flag: 'wx', mode: 0o600 });
    const terminal = createInterface({ input: process.stdin, output: process.stdout });
    try {
        console.log('Private disposable environment file ' + file);
        await terminal.question('Press Enter after the Desktop walkthrough to clean up. ');
    } finally {
        terminal.close();
        unlinkSync(file);
    }
}

async function runOperations({ suite, requiredEndpoints, desktopMode = false,
    script = 'scripts/stockmind-operations-test-support.php',
    stateInput = () => undefined,
    verifyState = (before, after) => {
        assert.deepEqual(after, before, 'Protected inventory, procurement, movement, or assignment data changed.');
        console.log('Verified unchanged inventory, procurement, history, and assignment fixture rows.');
    },
}) {
    await reservePort(18081);
    const proof = fixture(script, 'verify');
    console.log(JSON.stringify({ suite, isolation: proof, url: base }));
    const fixtures = fixture(script, 'seed', { fixture_password: secret });
    let server;
    try {
        const state = stateInput(fixtures);
        const snapshot = fixture(script, 'state', state);
        const environment = environmentFor(suite, fixtures, proof, !desktopMode);
        server = spawn(php, ['-S', '127.0.0.1:18081', resolve(backend, 'scripts', 'stockmind-operations-test-router.php')], {
            cwd: resolve(backend, 'public'), env, stdio: 'ignore', windowsHide: true,
        });
        await httpProof(proof);
        if (desktopMode) await desktop(suite, environment);
        else await runNewman(suite, environment, requiredEndpoints);
        verifyState(snapshot, fixture(script, 'state', state), desktopMode, fixtures);
    } finally {
        await stop(server);
        assert.deepEqual(fixture(script, 'cleanup'), { clean: true });
        console.log('Verified fixture tables empty and owned operations HTTP server stopped.');
    }
}

module.exports = { runOperations };

if (require.main === module) {
    const mode = process.argv[2];
    const settings = { warehouse: ['Warehouse', 18], catalog: ['Catalog', 25] };
    const entry = Object.hasOwn(settings, mode) ? settings[mode] : null;
    const task = entry
        ? runOperations({ suite: entry[0], requiredEndpoints: entry[1], desktopMode: process.argv.includes('--desktop') })
        : Promise.reject(new Error('Choose warehouse or catalog.'));
    task.catch(error => {
        console.error(error.message);
        process.exitCode = 1;
    });
}
