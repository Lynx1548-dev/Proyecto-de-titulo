const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const template = fs.readFileSync(path.join(__dirname, '../../resources/views/filament/session-idle.blade.php'), 'utf8');
const source = template.match(/<script>([\s\S]*?)<\/script>/)[1].replace(/@js\((.*)\)/g, (_, expression) => {
    if (expression.includes('session.lifetime')) return '900000';
    if (expression.includes('csrf_token')) return JSON.stringify('test-token');
    if (expression.includes('filament.admin.auth.login')) return JSON.stringify('/admin/login');
    if (expression.includes('session.idle-logout')) return JSON.stringify('/session/idle-logout');
    if (expression.includes('session.activity')) return JSON.stringify('/session/activity');
    return JSON.stringify('test-activity-key');
});

function browser({ fetchStatus = 204 } = {}) {
    let now = 1000000;
    const events = new Map();
    const storage = new Map();
    const requests = [];
    const redirects = [];
    const timers = new Map();
    let interval;
    let sequence = 0;
    vm.runInNewContext(source, {
        Date: class extends Date { static now() { return now; } },
        document: { hidden: false, addEventListener(name, callback) { events.set(name, callback); } },
        window: { location: { replace(url) { redirects.push(url); } } },
        localStorage: { getItem(key) { return storage.get(key); }, setItem(key, value) { storage.set(key, value); } },
        fetch: async (url) => { requests.push(url); return { status: fetchStatus }; },
        setTimeout(callback, delay) {
            timers.set(++sequence, { callback, dueAt: now + delay });
            return sequence;
        },
        clearTimeout(id) { timers.delete(id); },
        setInterval(callback) { interval = callback; },
    });
    return {
        requests, redirects,
        advance(milliseconds) {
            const target = now + milliseconds;

            while (true) {
                const next = [...timers.entries()]
                    .filter(([, timer]) => timer.dueAt <= target)
                    .sort(([, first], [, second]) => first.dueAt - second.dueAt)[0];

                if (!next) break;

                const [id, timer] = next;
                timers.delete(id);
                now = timer.dueAt;
                timer.callback();
            }

            now = target;
            interval();
        },
        interact() { events.get('keydown')({ isTrusted: true }); },
        activityInOtherTab() { storage.set('test-activity-key', String(now)); },
    };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('idle panel makes no background heartbeat and logs out at fifteen minutes', async () => {
    const panel = browser();
    panel.advance(899999);
    assert.deepEqual(panel.requests, []);
    panel.advance(1);
    await settle();
    assert.deepEqual(panel.requests, ['/session/idle-logout']);
    assert.deepEqual(panel.redirects, ['/admin/login']);
});

test('a short burst of real interaction is reported after its delay', async () => {
    const panel = browser();
    panel.interact();
    panel.advance(999);
    await settle();
    assert.deepEqual(panel.requests, []);
    panel.advance(1);
    await settle();
    assert.deepEqual(panel.requests, ['/session/activity']);
    assert.deepEqual(panel.redirects, []);
});

test('real interaction renews the deadline without background keep-alive', async () => {
    const panel = browser();
    panel.advance(840000);
    panel.interact();
    await settle();
    assert.deepEqual(panel.requests, ['/session/activity']);
    panel.advance(840000);
    assert.deepEqual(panel.redirects, []);
    panel.advance(60000);
    await settle();
    assert.deepEqual(panel.redirects, ['/admin/login']);
});

test('an expired session response with status 401 redirects to login', async () => {
    const panel = browser({ fetchStatus: 401 });
    panel.interact();
    panel.advance(1000);
    await settle();
    assert.deepEqual(panel.requests, ['/session/activity']);
    assert.deepEqual(panel.redirects, ['/admin/login']);
});

test('an expired session response with status 419 redirects to login', async () => {
    const panel = browser({ fetchStatus: 419 });
    panel.interact();
    panel.advance(1000);
    await settle();
    assert.deepEqual(panel.requests, ['/session/activity']);
    assert.deepEqual(panel.redirects, ['/admin/login']);
});

test('an idle tab respects activity in another tab using the same session', async () => {
    const panel = browser();
    panel.advance(840000);
    panel.activityInOtherTab();
    panel.advance(840000);
    assert.deepEqual(panel.redirects, []);
    panel.advance(60000);
    await settle();
    assert.deepEqual(panel.redirects, ['/admin/login']);
});
