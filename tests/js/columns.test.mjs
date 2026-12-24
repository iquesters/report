/**
 * Saving the columns in public/js/report.js, run in Node with stand-ins for the page.
 * Run: node --test tests/js/columns.test.mjs
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { createContext, runInContext } from 'node:vm';

/** Saves the ticked columns, or "Use the default" (null); the server answers with the ones shown now. */
async function save(address, ticked, shown, before = ['date', 'kind', 'year']) {
    const elements = {};
    const loaded = [];
    const pushed = [];
    const element = () => ({ dataset: {}, elements: {}, listeners: {}, append() {}, setAttribute() {}, removeAttribute() {}, addEventListener(type, callback) { this.listeners[type] = callback; }, querySelectorAll: () => [] });
    const location = { href: address, reload() {} };
    const filters = [{ dataset: { column: 'kind', filter: 'kind' } }, { dataset: { column: 'year', filter: 'year' } }];
    const get = (id) => (elements[id] ??= { ...element(), querySelectorAll: (selector) => (selector === '[data-column]' ? filters : []) });
    get('report').dataset.columnsUrl = '/columns';
    get('report-results').querySelector = (selector) => (selector === '[data-state]' ? { dataset: { shown: JSON.stringify(before), filters: '{}' } } : null);
    runInContext(readFileSync(new URL('../../public/js/report.js', import.meta.url), 'utf8'), createContext({
        window: { addEventListener() {}, getSelection: () => '' }, location, URL, URLSearchParams, FormData: class { entries() { return []; } [Symbol.iterator]() { return [][Symbol.iterator](); } }, console,
        history: { pushState: (state, title, url) => pushed.push(String(url)) },
        document: { body: element(), getElementById: get, querySelector: () => null },
        ResizeObserver: class { observe() {} },
        fetch: async (url) => {
            if (url === '/columns') return { ok: true, json: async () => ({ success: true, columns: shown }) };
            loaded.push(new URL(url));
            return { ok: true, redirected: false, text: async () => '' };
        },
    }));
    const panel = { querySelectorAll: () => (ticked ?? []).map((value) => ({ value })) };
    const button = ticked === null ? '[data-columns-reset]' : '[data-columns-save]';
    get('report-results').listeners.click({ target: { closest: (selector) => (selector === '[data-columns]' ? panel : selector === button ? {} : null) } });
    await new Promise((done) => { setTimeout(done, 5); });

    return { filters: [...loaded[0].searchParams.keys()].filter((key) => key.startsWith('f[')), pushed: pushed.length };
}

const both = 'https://host.test/reports/sales?f%5Bkind%5D=a&f%5Byear%5D=2005';

test('a column taken away takes its filter with it', async () => {
    assert.deepEqual(await save(both, ['date', 'kind'], ['date', 'kind']), { filters: ['f[kind]'], pushed: 1 });
});

test('"Use the default" keeps the filter of a default column', async () => {
    assert.deepEqual(await save(both, null, ['date', 'kind']), { filters: ['f[kind]'], pushed: 1 });
});

test('a filter from a shared address stays when its column was not shown before', async () => {
    assert.deepEqual(await save(both, ['date', 'kind'], ['date', 'kind'], ['date']), { filters: ['f[kind]', 'f[year]'], pushed: 0 });
});

test('the same address again is no new step for Back', async () => {
    assert.deepEqual(await save(both, ['year', 'kind'], ['year', 'kind']), { filters: ['f[kind]', 'f[year]'], pushed: 0 });
});
