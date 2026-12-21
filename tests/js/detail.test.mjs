/**
 * The row details panel of public/js/report.js, run in Node with stand-ins for the page.
 * Run: node --test tests/js/detail.test.mjs
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { createContext, runInContext } from 'node:vm';

function report() {
    const waiting = {};
    const elements = {};
    const element = () => ({ dataset: {}, elements: {}, listeners: {}, append() {}, addEventListener(type, callback) { this.listeners[type] = callback; }, querySelectorAll: () => [] });
    const window = { addEventListener() {}, getSelection: () => '' };
    const location = { href: 'https://host.test/reports/sales', reloads: 0, reload() { this.reloads += 1; } };
    runInContext(readFileSync(new URL('../../public/js/report.js', import.meta.url), 'utf8'), createContext({
        window, location, URL, FormData, console,
        document: { body: element(), getElementById: (id) => (elements[id] ??= element()) },
        ResizeObserver: class { observe() {} },
        fetch: (url) => new Promise((done, failed) => { waiting[url] = { done, failed }; }),
    }));
    const settle = () => new Promise((done) => { setTimeout(done, 5); });

    return {
        body: () => elements['report-detail-body'],
        location,
        open: (url) => elements['report-results'].listeners.click({ target: { closest: (selector) => (selector === 'tr[data-detail]' ? { dataset: { detail: url } } : null) } }),
        answer: async (url, html, more = {}) => { waiting[url].done({ ok: true, status: 200, redirected: false, text: async () => html, ...more }); await settle(); },
        fail: async (url) => { waiting[url].failed(new Error('offline')); await settle(); },
    };
}

test('the panel shows the row opened last, however late the others answer', async () => {
    const page = report();
    ['/a', '/b', '/c'].forEach(page.open);
    await page.answer('/c', 'Row C');
    await page.answer('/a', 'Row A');
    await page.fail('/b');
    assert.equal(page.body().innerHTML, 'Row C');
    assert.equal(page.body().textContent, 'Loading…'); // set when it opened; no error over C's details
});

test('signed out meanwhile: the page opens again, no sign-in form in the panel', async () => {
    for (const more of [{ redirected: true }, { ok: false, status: 401 }]) {
        const page = report();
        page.open('/a');
        await page.answer('/a', '<form>Sign in</form>', more);
        assert.equal(page.location.reloads, 1);
        assert.equal(page.body().innerHTML, undefined);
    }
    // Any other problem says so.
    const page = report();
    page.open('/a');
    await page.answer('/a', 'Server error', { ok: false, status: 500 });
    assert.deepEqual([page.location.reloads, page.body().textContent], [0, 'The details could not be loaded. Try again.']);
});
