'use strict';

const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { createInterface } = require('node:readline');
const { setTimeout: delay } = require('node:timers/promises');
const { backend, php, env: sharedEnv } = require('./stockmind-company-newman.cjs');

const env = { ...sharedEnv, CACHE_PREFIX: 'stockmind_intelligence_race_' + randomBytes(6).toString('hex') };
const support = 'scripts/stockmind-intelligence-test-support.php';
const worker = 'scripts/stockmind-intelligence-contention-worker.php';
const options = { cwd: backend, env, encoding: 'utf8', windowsHide: true, timeout: 18000 };
const running = new Set();

function phpJson(script, args, input) {
    const fixtureCommand = script === support;
    const result = spawnSync(php, [script, ...args], {
        ...options, timeout: fixtureCommand ? 45000 : options.timeout,
        input: input ? JSON.stringify(input) : undefined,
    });
    assert.equal(result.status, 0, 'Disposable PHP command failed: ' + (fixtureCommand ? args[0] : 'observe')
        + (result.error?.code ? ' (' + result.error.code + ')' : ''));
    return JSON.parse(result.stdout);
}

function start(operation, data) {
    const process = spawn(php, [worker, JSON.stringify([operation, data])], {
        ...options, stdio: ['pipe', 'pipe', 'ignore'],
    });
    running.add(process);
    let ready;
    let failReady;
    const id = new Promise((resolve, reject) => { ready = resolve; failReady = reject; });
    id.catch(() => {});
    const lines = createInterface({ input: process.stdout });
    let result;
    lines.on('line', line => {
        const marker = /^(?:READY|LOCKED) (\d+)$/.exec(line);
        if (marker) ready(Number(marker[1]));
        else if (line.startsWith('{')) result = JSON.parse(line);
    });
    const done = new Promise((resolve, reject) => {
        process.on('close', code => {
            running.delete(process);
            if (code === 0 && result) resolve(result);
            else {
                const error = new Error('Disposable contention worker failed: ' + operation);
                failReady(error);
                reject(error);
            }
        });
        process.on('error', error => { failReady(error); reject(error); });
    });
    done.catch(() => {});
    return { id, done, release: command => process.stdin.end(command + '\n') };
}

async function observe(holder, waiters, database) {
    const [blocking, ...expected] = await Promise.all([holder.id, ...waiters.map(waiter => waiter.id)]);
    const since = performance.now();
    while (performance.now() - since < 6500) {
        const locks = phpJson(worker, [JSON.stringify(['observe', { holder: blocking }])]);
        const companyLocks = locks.filter(row => row.locked_table === '`' + database + '`.`companies`');
        if (expected.every(id => companyLocks.some(row => Number(row.waiter) === id))) {
            return { blocker: blocking, waiters: expected, table: 'companies', observed_after_ms: Math.round(performance.now() - since) };
        }
        await delay(110);
    }
    throw new Error('Expected independent InnoDB company-row waiters were not observed.');
}

async function main() {
    const proof = phpJson(support, ['verify']);
    const data = phpJson(support, ['seed'], { fixture_password: randomBytes(24).toString('base64') });
    const fixture = Object.fromEntries(['company_id', 'admin_id', 'warehouse_id', 'main_subscription', 'platform_email']
        .map(key => [key, data[key]]));
    const state = () => phpJson(support, ['state'], data);
    try {
        const original = state();
        let holder = start('hold', fixture);
        await holder.id;
        const firstAlert = start('alert', {});
        const alertWait = await observe(holder, [firstAlert], proof.database);
        assert.deepEqual(await start('alert', {}).done, { scan: null });
        holder.release('release');
        await holder.done;
        const repeated = await firstAlert.done;
        assert.equal(repeated.scan.changes, 0);
        assert.equal(state().alert_count, 1);
        assert.equal(state().alert_id, original.alert_id);
        console.log(JSON.stringify({ race: 'duplicate-alerts', ...alertWait, overlapping_worker: 'lease_busy', active_alerts: 1 }));

        holder = start('hold', fixture);
        await holder.id;
        const writes = [8, 12].map(minimum => start('settings', { ...fixture, part: data.zero_part, minimum }));
        const settingsWait = await observe(holder, writes, proof.database);
        holder.release('release');
        await holder.done;
        const values = await Promise.all(writes.map(write => write.done));
        assert.deepEqual(values, [{ status: 200, minimum: 8 }, { status: 200, minimum: 12 }]);
        const saved = state();
        assert.equal(saved.settings_count, 1);
        assert.ok([8, 12].includes(saved.settings.minimum_stock));
        console.log(JSON.stringify({ race: 'settings-insert-versus-insert', ...settingsWait, rows: saved.settings_count, final_minimum: saved.settings.minimum_stock }));

        holder = start('hold', fixture);
        await holder.id;
        const denied = start('settings', { ...fixture, part: data.new_part, minimum: 1 });
        const authorizationWait = await observe(holder, [denied], proof.database);
        holder.release('cancel');
        await holder.done;
        assert.deepEqual(await denied.done, { status: 403, code: 'subscription_inactive' });
        await start('alert', {}).done;
        const cancelled = state();
        assert.equal(cancelled.subscription_status, 'cancelled');
        assert.equal(cancelled.new_part_settings, 0);
        assert.equal(cancelled.alert_resolved, true);
        assert.equal(cancelled.alert_id, original.alert_id);
        assert.deepEqual(cancelled.protected, original.protected);
        console.log(JSON.stringify({ race: 'subscription-cancellation-versus-settings', ...authorizationWait,
            settings_status: 403, new_settings_rows: 0, existing_alert_resolved: true }));
    } finally {
        await Promise.all([...running].map(child => new Promise(resolve => {
            child.once('close', resolve);
            child.kill();
        })));
        assert.deepEqual(phpJson(support, ['cleanup']), { clean: true });
        console.log('Verified contention fixtures were removed.');
    }
}

main().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
