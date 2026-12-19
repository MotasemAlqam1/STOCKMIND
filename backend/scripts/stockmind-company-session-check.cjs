'use strict';

const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { existsSync, mkdtempSync, readFileSync, rmdirSync, unlinkSync, writeFileSync } = require('node:fs');
const { dirname, join, resolve } = require('node:path');
const { backend, php, env, passwords, database, reservePort, ready, stop } = require('./stockmind-company-newman.cjs');

const primary = 'http://127.0.0.1:18082';
const delayed = 'http://127.0.0.1:18083';
const origin = 'http://localhost:5173';
const prefix = '/api/company';
let requests = 0;

class Jar {
    constructor(cookies = new Map()) {
        this.cookies = new Map(cookies);
    }

    clone() {
        return new Jar(this.cookies);
    }

    async send(method, path, status, body, options = {}) {
        const url = options.server || primary;
        const headers = {
            Accept: 'application/json', Origin: origin, Referer: origin+'/',
            Cookie: [...this.cookies].map(([key, value]) => key+'='+value).join('; '),
        };
        if (this.cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(this.cookies.get('XSRF-TOKEN'));
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (options.barrier) headers['X-Stockmind-Test-Barrier'] = options.barrier;
        const response = await fetch(url+path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body),
            signal: AbortSignal.timeout(15000) });
        requests++;
        for (const cookie of response.headers.getSetCookie()) {
            const pair = cookie.split(';', 1)[0];
            const equals = pair.indexOf('=');
            if (equals > 0) this.cookies.set(pair.slice(0, equals), pair.slice(equals+1));
        }
        assert.equal(response.status, status, method+' '+path);
        return status === 204 ? null : response.json();
    }

    async login(email, password) {
        await this.send('GET', '/sanctum/csrf-cookie', 204);
        return this.send('POST', '/login', 200, { email, password });
    }
}

const passwordBody = (current, password) => ({ current_password: current, password, password_confirmation: password });
const employeeBody = password => ({ name: 'Disposable HTTP Employee', email: randomBytes(12).toString('hex')+'@example.test',
    role: 'warehouse_employee', password, password_confirmation: password });

async function waitFile(path) {
    for (let attempt = 0; attempt < 120; attempt++) {
        if (existsSync(path) && readFileSync(path, 'utf8').trim() !== '') return;
        await new Promise(done => setTimeout(done, 50));
    }
    throw new Error('Controlled HTTP session barrier did not start.');
}

async function staleAttempt(jar, directory, server, mode, mutation) {
    for (const name of ['started','release','finished']) {
        const file = join(directory, name);
        if (existsSync(file)) unlinkSync(file);
    }
    const stale = jar.clone();
    const running = stale.send('GET', '/api/auth/me', 200, undefined, { server: delayed, barrier: mode });
    running.catch(() => {});
    try {
        await waitFile(join(directory, 'started'));
        assert.equal(Number(readFileSync(join(directory,'started'),'utf8')), server.pid);
        await mutation();
    } finally {
        writeFileSync(join(directory, 'release'), 'continue');
    }
    await running;
    const evidence = JSON.parse(readFileSync(join(directory,'finished'),'utf8'));
    assert.equal(evidence.pid, server.pid);
    assert.equal(evidence.row_after_save, mode === 'insert');
    await stale.send('GET', '/api/auth/me', 401);
    return evidence.row_after_save;
}

async function verifyPlatformPasswordChange(fixtures) {
    const current = new Jar();
    const other = new Jar();
    const password = passwords.platform_admin_password;
    const profile = '/api/platform/profile';
    const { data: { id } } = await current.login(fixtures.platform_admin_email, password);
    assert.equal((await other.login(fixtures.platform_admin_email, password)).data.id, id);
    assert.equal((await current.send('GET', profile, 200)).data.id, id);
    assert.equal((await other.send('GET', profile, 200)).data.id, id);

    const replacement = randomBytes(24).toString('hex');
    await current.send('PATCH', profile+'/password', 204, passwordBody(password, replacement));
    assert.equal((await current.send('GET', profile, 200)).data.id, id);
    await other.send('GET', profile, 401);
    console.log('Super Admin with independent database sessions: password change 204, initiating session 200, other session 401.');
}

async function verify(fixtures, work, worker) {
    await verifyPlatformPasswordChange(fixtures);
    const admin = new Jar();
    await admin.login(fixtures.company_admin_email, passwords.company_admin_password);
    const payload = employeeBody(passwords.temporary_employee_password);
    const { data: { id } } = await admin.send('POST', prefix+'/employees', 201, payload);
    const current = new Jar();
    const other = new Jar();
    assert.equal((await current.login(payload.email, payload.password)).data.must_change_password, true);
    await other.login(payload.email, payload.password);
    const preChange = current.clone();
    await current.send('PATCH', '/api/auth/password', 204, passwordBody(payload.password, passwords.replacement_employee_password));
    assert.equal((await current.send('GET', '/api/auth/me', 200)).data.must_change_password, false);
    await preChange.send('GET', '/api/auth/me', 401);
    await other.send('GET', '/api/auth/me', 401);

    const reset = { password: passwords.reset_employee_password, password_confirmation: passwords.reset_employee_password };
    const normal = await staleAttempt(current, work, worker, 'normal', () =>
        admin.send('PATCH', prefix+'/employees/'+id+'/password', 204, reset));
    console.log('Password reset with independent delayed HTTP worker: normal save recreated row='+normal+'; replay 401.');
    const samePassword = new Jar();
    assert.equal((await samePassword.login(payload.email, reset.password)).data.must_change_password, true);
    const reopened = await staleAttempt(samePassword, work, worker, 'insert', async () => {
        await admin.send('PATCH', prefix+'/employees/'+id+'/deactivate', 200, {});
        await admin.send('PATCH', prefix+'/employees/'+id+'/activate', 200, {});
    });
    const fresh = new Jar();
    assert.equal((await fresh.login(payload.email, reset.password)).data.must_change_password, true);
    console.log('Deactivate/reactivate with unchanged password and independent delayed HTTP worker: late insert='+reopened
        +'; replay 401; fresh login 200.');
    console.log('Self-service changed password; current session 200, prior current cookie and second cookie jar each 401.');

    const forced = new Jar();
    await forced.login(fixtures.forced_admin_email, passwords.fixture_password);
    assert.equal((await forced.send('GET', prefix+'/account-status', 200)).data.reason_code, 'password_change_required');
    assert.equal((await forced.send('GET', prefix+'/profile', 403)).code, 'password_change_required');
    for (let i = 0; i < 5; i++) {
        assert.ok((await forced.send('PATCH', '/api/auth/password', 422,
            passwordBody(passwords.reset_employee_password, passwords.replacement_employee_password))).errors.current_password);
    }
    await forced.send('PATCH', '/api/auth/password', 429, passwordBody(passwords.fixture_password, passwords.replacement_employee_password));
    const manager = new Jar();
    await manager.login(fixtures.manager_email, passwords.fixture_password);
    assert.equal((await manager.send('GET', prefix+'/warehouses/options', 403)).code, 'role_denied');

    const peer = new Jar();
    await peer.login(fixtures.peer_admin_email, passwords.fixture_password);
    assert.equal((await peer.send('GET', prefix+'/notifications/unread-count', 200)).data.count, 1);
    for (const [key, state, conflict] of [
        ['other_admin_email','unlimited',null],
        ['unknown_limit_admin_email','unknown','employee_limit_unavailable'],
        ['invalid_limit_admin_email','unknown','employee_limit_unavailable'],
        ['above_limit_admin_email','finite','employee_limit_reached'],
    ]) {
        const jar = new Jar();
        await jar.login(fixtures[key], passwords.fixture_password);
        const usage = (await jar.send('GET', prefix+'/plan-usage', 200)).data.employees;
        assert.equal(usage.limit_state, state);
        if (key === 'above_limit_admin_email') {
            assert.equal(usage.over_limit, true);
            assert.equal(usage.used, 2);
        }
        const result = await jar.send('POST', prefix+'/employees', conflict ? 409 : 201, employeeBody(passwords.temporary_employee_password));
        if (conflict) assert.equal(result.code, conflict);
        const after = (await jar.send('GET', prefix+'/plan-usage', 200)).data.employees;
        assert.equal(after.used, usage.used+(conflict ? 0 : 1));
    }
    console.log('Supplementary HTTP checks passed: 429, forced Company Admin access, warehouse role denial, peer inbox, unlimited/unknown/invalid/above-limit capacity.');
}

async function main() {
    await reservePort(18082);
    await reservePort(18083);
    const proof = database('verify');
    console.log('Verified '+proof.engine+' '+proof.database+' port '+proof.port+' with database sessions.');
    const fixtures = database('seed', passwords);
    let server, worker, work;
    const start = (port, router, extra) => spawn(php, ['-S', '127.0.0.1:'+port, router], {
        env: { ...env, ...extra }, cwd: resolve(backend, 'public'), windowsHide: true, stdio: 'ignore',
    });
    try {
        work = mkdtempSync(join(dirname(process.env.STOCKMIND_TEST_DATADIR), 'phase03-session-'));
        server = start(18082, resolve(backend,'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'));
        worker = start(18083, resolve(backend,'scripts/stockmind-company-session-router.php'), { STOCKMIND_SESSION_SYNC_DIR: work });
        await Promise.all([ready(server, primary), ready(worker, delayed)]);
        assert.notEqual(server.pid, worker.pid);
        await verify(fixtures, work, worker);
        console.log('Verified '+requests+' HTTP responses across independent PHP processes.');
    } finally {
        await Promise.all([stop(worker), stop(server)]);
        if (work) {
            for (const file of ['started','release','finished']) if (existsSync(join(work,file))) unlinkSync(join(work,file));
            rmdirSync(work);
        }
        assert.equal(database('cleanup').clean, true);
        console.log('Verified session fixtures removed and both owned HTTP workers stopped.');
    }
}

main().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
