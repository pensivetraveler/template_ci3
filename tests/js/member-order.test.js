/**
 * 주문서 (빌더-248): 두 번 눌러도 한 번만 보내고, 가격이 바뀌면(409) 상품 부분만 새로 읽어 적던 배송지를 남기고, 오류는 칸 아래에 보인다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/web/js/order.js'), 'utf8');

function open({ status = 201, body = { data: [{ order_no: '261225-ABC' }] }, headers = {}, hasNewForm = true } = {}) {
    const classes = new Set();
    const input = {
        id: 'order-zipcode', isFocused: false, attributes: {},
        classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)) },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        focus() { this.isFocused = true; },
    };
    const inputError = { textContent: '' };
    const button = { disabled: true };
    const alertBox = { textContent: '', hidden: true, isFocused: false, dataset: { failed: 'FAILED', limit: 'LIMIT', login: 'LOGIN' }, focus() { this.isFocused = true; } };
    const listeners = {};
    const page = { input, inputError, button, alertBox, summary: 'OLD', requests: [], moves: [], reloads: 0 };
    const fresh = { querySelectorAll: () => [{ textContent: '총액' }, { textContent: '92,000원' }] };
    page.fresh = fresh;
    const summary = { replaceWith: (node) => { page.summary = node; } };
    const form = {
        action: '/api/memberOrders/add',
        dataset: { complete: '/order/complete/' },
        values: { request_key: 'KEY', quote: 'QUOTE', zipcode: '04524' },
        querySelector: (selector) => ({ 'button[type=submit]': button, '[data-order-error]': alertBox, '[data-order-summary]': summary })[selector],
        querySelectorAll: () => (classes.has('is-invalid') ? [input] : []),
        addEventListener: (type, listener) => { listeners[type] = listener; },
    };
    vm.runInNewContext(code, {
        window: { location: { href: '/order', replace: (url) => page.moves.push(url), reload: () => { page.reloads += 1; } } },
        document: { querySelector: () => form, getElementById: (id) => ({ 'order-zipcode': input, 'order-zipcode-error': inputError })[id] ?? null, adoptNode: (node) => node },
        DOMParser: class { parseFromString() { return { querySelector: () => (hasNewForm ? fresh : null) }; } },
        FormData: class { constructor(source) { return Object.entries(source.values); } },
        URLSearchParams,
        fetch: async (url, options) => {
            if (options === undefined) return { text: async () => '<html>' };
            page.requests.push([url, options.method, String(options.body)]);
            if (status === 0) throw new TypeError('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => { if (body === null) throw new SyntaxError('html'); return body; } };
        },
    });
    page.submit = () => listeners.submit({ preventDefault() {} });
    return page;
}

test('두 번 눌러도 한 번만 보내고 완료 화면으로 간다', async () => {
    const page = open();
    assert.strictEqual(page.button.disabled, false);
    await Promise.all([page.submit(), page.submit()]);
    assert.deepStrictEqual(page.requests, [['/api/memberOrders/add', 'POST', 'request_key=KEY&quote=QUOTE&zipcode=04524']]);
    assert.deepStrictEqual([page.moves, page.button.disabled], [['/order/complete/261225-ABC'], true]);
});

test('가격이 바뀌면 상품 부분만 바꾸고 알린다. 주문할 수 없게 되었으면 화면을 다시 연다', async () => {
    const body = { msg: '바뀜', errors: [{ param: 'cart', msg: '바뀜' }] };
    const page = open({ status: 409, body });
    await page.submit();
    assert.deepStrictEqual([page.summary, page.alertBox.textContent, page.alertBox.isFocused, page.reloads, page.button.disabled], [page.fresh, '바뀜\n총액 92,000원', true, 0, false]);
    const closed = open({ status: 409, body, hasNewForm: false });
    await closed.submit();
    assert.deepStrictEqual([closed.summary, closed.reloads, closed.button.disabled], ['OLD', 1, true]);
});

test('칸의 오류는 칸 아래에, 나머지는 버튼 위에 보인다', async () => {
    const page = open({ status: 422, body: { errors: [{ param: 'zipcode', msg: '다섯 자리' }] } });
    await page.submit();
    assert.deepStrictEqual([page.inputError.textContent, page.input.attributes['aria-invalid'], page.input.isFocused, page.alertBox.hidden], ['다섯 자리', 'true', true, true]);
    const pending = open({ status: 422, body: { errors: [{ param: 'order', msg: '세 건' }] } });
    await pending.submit();
    assert.deepStrictEqual([pending.alertBox.textContent, pending.alertBox.hidden, pending.button.disabled], ['세 건', false, false]);
});

test('그 밖의 실패는 알리고 다시 누를 수 있게 둔다', async () => {
    for (const [options, message] of [
        [{ status: 401, headers: { 'Retry-After': '9' } }, 'LIMIT'],
        [{ status: 401 }, 'LOGIN'],
        [{ status: 404, body: { msg: '없음' } }, 'FAILED'],
        [{ status: 500, body: { msg: '내부' } }, 'FAILED'],
        [{ status: 502, body: null }, 'FAILED'],
        [{ status: 0 }, 'FAILED'],
    ]) {
        const page = open(options);
        await page.submit();
        assert.deepStrictEqual([page.alertBox.textContent, page.moves.length, page.button.disabled], [message, 0, false]);
    }
});
