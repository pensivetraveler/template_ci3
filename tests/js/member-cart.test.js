/**
 * 장바구니 (빌더-243): 담기는 그 자리에서 알리고, 수량 바꾸기·지우기는 화면을 다시 열어 서버가 계산한 값을 보인다. 오류는 알리고 화면을 그대로 둔다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/web/js/cart.js'), 'utf8');

function open({ name = 'add', status = 201, body = {}, headers = {}, saved = null, isStorageClosed = false } = {}) {
    const button = { disabled: true, focus() {} };
    const listeners = {};
    const form = {
        action: `/api/memberCart/${name}`,
        dataset: { cartForm: name, done: 'DONE', focus: 'cart-item-7' },
        values: { variant_id: '3', quantity: '2' },
        querySelector: () => button,
        addEventListener: (type, listener) => { listeners[type] = listener; },
    };
    const statusBox = { textContent: '' };
    const alertBox = { textContent: '', hidden: true, dataset: { failed: 'FAILED', limit: 'LIMIT', login: 'LOGIN' }, scrollIntoView() {} };
    const target = { isFocused: false, focus() { this.isFocused = true; } };
    const store = new Map(saved === null ? [] : [['web-cart-status', saved]]);
    const closed = () => { throw new Error('closed'); };
    const page = { button, statusBox, alertBox, target, store, reloads: 0, requests: [] };
    vm.runInNewContext(code, {
        window: {
            location: { reload: () => { page.reloads += 1; } },
            sessionStorage: isStorageClosed ? { getItem: closed, setItem: closed, removeItem: closed } : { getItem: (key) => store.get(key) ?? null, setItem: (key, value) => store.set(key, value), removeItem: (key) => store.delete(key) },
            setTimeout: (callback) => callback(),
        },
        document: {
            querySelector: (selector) => ({ '[data-cart-status]': statusBox, '[data-cart-error]': alertBox })[selector] ?? null,
            querySelectorAll: () => [form],
            getElementById: (id) => (id === 'cart-item-7' ? target : null),
        },
        FormData: class { constructor(source) { return Object.entries(source.values); } },
        URLSearchParams,
        fetch: async (url, options) => {
            page.requests.push([url, options.method, String(options.body)]);
            if (status === 0) throw new TypeError('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => { if (body === null) throw new SyntaxError('html'); return body; } };
        },
    });
    page.submit = () => listeners.submit({ preventDefault() {} });
    return page;
}

test('담으면 그 자리에서 알리고, 두 번 눌러도 한 번만 보낸다', async () => {
    const page = open();
    assert.strictEqual(page.button.disabled, false);
    await Promise.all([page.submit(), page.submit()]);
    assert.deepStrictEqual(page.requests, [['/api/memberCart/add', 'POST', 'variant_id=3&quantity=2']]);
    assert.deepStrictEqual([page.statusBox.textContent, page.alertBox.hidden, page.reloads, page.button.disabled], ['DONE', true, 0, false]);
});

test('수량 바꾸기와 지우기는 화면을 다시 열고, 다시 연 화면이 결과를 한 번 알린다', async () => {
    for (const name of ['edit', 'remove']) {
        const page = open({ name, status: 200 });
        await page.submit();
        assert.deepStrictEqual([page.reloads, page.statusBox.textContent, page.button.disabled], [1, '', true]);
        const next = open({ name, saved: page.store.get('web-cart-status') });
        assert.deepStrictEqual([next.statusBox.textContent, next.target.isFocused, next.store.size], ['DONE', true, 0]);
    }
    const plain = open({ saved: '{broken' });
    assert.deepStrictEqual([plain.statusBox.textContent, plain.target.isFocused], ['', false]);
});

test('오류를 알리고 다시 누를 수 있게 둔다', async () => {
    for (const [options, message] of [
        [{ status: 422, body: { errors: [{ msg: '많다' }] } }, '많다'],
        [{ status: 404, body: { msg: '없음' } }, '없음'],
        [{ status: 401, headers: { 'Retry-After': '9' } }, 'LIMIT'],
        [{ status: 401 }, 'LOGIN'],
        [{ status: 500, body: { msg: '내부' } }, 'FAILED'],
        [{ status: 502, body: null }, 'FAILED'],
        [{ status: 0 }, 'FAILED'],
    ]) {
        for (const name of ['add', 'edit']) {
            const page = open({ name, ...options });
            await page.submit();
            assert.deepStrictEqual([page.alertBox.textContent, page.alertBox.hidden, page.statusBox.textContent, page.reloads, page.button.disabled], [message, false, '', 0, false]);
        }
    }
});

test('저장소를 막은 브라우저에서도 다시 연다', async () => {
    const page = open({ name: 'edit', status: 200, isStorageClosed: true });
    await page.submit();
    assert.strictEqual(page.reloads, 1);
});
