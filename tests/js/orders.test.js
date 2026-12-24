/**
 * 주문의 취소와 관리자 주문 화면 (빌더-252): 한 번만 보내고, 409 면 새 상태를 그리고, 받는 사람을 주소에 넣지 않고, 화면이 본 상태를 함께 보낸다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets', file), 'utf8');

/* ---------- 회원: web/js/orders.js ---------- */

function openDetail({ status = 200, headers = {}, confirm = true, canRefresh = true } = {}) {
    const page = { requests: [], order: 'OLD', confirms: 0 };
    const button = { disabled: true };
    const box = { textContent: '', focused: false, focus() { this.focused = true; } };
    let submit;
    let form = {
        action: '/api/memberOrders/cancel',
        dataset: { confirm: 'SURE?', failed: 'FAILED', limit: 'LIMIT', login: 'LOGIN' },
        querySelector: () => button,
        addEventListener: (type, listener) => { submit = listener; },
    };
    const order = { replaceWith: (node) => { page.order = node; form = null; } };
    vm.runInNewContext(read('web/js/orders.js'), {
        window: { location: { href: '/orders/detail/NO' }, confirm: () => { page.confirms += 1; return confirm; } },
        document: { querySelector: (selector) => ({ 'form[data-order-cancel]': form, '[data-order-message]': box, '[data-order]': order })[selector], adoptNode: (node) => node },
        DOMParser: class { parseFromString() { return { querySelector: () => (canRefresh ? 'NEW' : null) }; } },
        FormData: class { constructor() { return [['order_no', 'NO']]; } },
        URLSearchParams,
        fetch: async (url, options) => {
            if (options === undefined) return { ok: canRefresh, text: async () => '<html>' };
            page.requests.push([url, options.method, String(options.body)]);
            if (status === 0) throw new TypeError('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => ({ msg: `MSG${status}` }) };
        },
    });
    return Object.assign(page, { button, box, submit: () => submit({ preventDefault() {} }) });
}

test('두 번 눌러도 취소는 한 번만 보내고 주문을 새로 그린다', async () => {
    const page = openDetail();
    assert.strictEqual(page.button.disabled, false);
    await Promise.all([page.submit(), page.submit()]);
    assert.deepStrictEqual(page.requests, [['/api/memberOrders/cancel', 'POST', 'order_no=NO']]);
    assert.deepStrictEqual([page.order, page.box.textContent, page.box.focused], ['NEW', 'MSG200', true]);
});

test('확인하지 않으면 보내지 않는다', async () => {
    const page = openDetail({ confirm: false });
    await page.submit();
    assert.deepStrictEqual([page.confirms, page.requests, page.button.disabled], [1, [], false]);
});

test('그 사이에 바뀌었으면 새 상태를 그리고 까닭을 알린다', async () => {
    const page = openDetail({ status: 409 });
    await page.submit();
    assert.deepStrictEqual([page.order, page.box.textContent], ['NEW', 'MSG409']);
});

test('실패, 요청 제한, 풀린 로그인은 주문을 그대로 두고 다시 누를 수 있다', async () => {
    for (const [options, message] of [[{ status: 500 }, 'FAILED'], [{ status: 404 }, 'FAILED'], [{ status: 0 }, 'FAILED'], [{ canRefresh: false }, 'FAILED'], [{ status: 401 }, 'LOGIN'], [{ status: 401, headers: { 'Retry-After': '60' } }, 'LIMIT']]) {
        const page = openDetail(options);
        await page.submit();
        assert.deepStrictEqual([page.order, page.box.textContent, page.button.disabled], ['OLD', message, false], JSON.stringify(options));
    }
});

/* ---------- 관리자: admin/js/orders_preset.js, orders_view_preset.js ---------- */

test('받는 사람은 주소로 가는 조건에서 빼고 머리글로 보낸다', () => {
    let listener;
    vm.runInNewContext(read('admin/js/orders_preset.js'), { document: {}, $: () => ({ on: (type, callback) => { listener = callback; } }), encodeURIComponent });
    const settings = { ajax: {} };
    const data = { filters: { where: { status: 'paid' }, like: [{ field: 'receiver_name', value: ' 홍길동 ' }] } };
    listener({}, settings, data);
    assert.deepStrictEqual({ ...settings.ajax.headers }, { 'X-Order-Receiver': encodeURIComponent('홍길동') });
    assert.strictEqual(JSON.stringify(data), '{"filters":{"where":{"status":"paid"},"like":[]}}');
    // 이름을 지우고 다시 찾으면 앞의 이름이 남지 않는다
    listener({}, settings, { filters: { like: [{ field: 'receiver_name', value: '' }] } });
    assert.deepStrictEqual({ ...settings.ajax.headers }, {});
    listener({}, settings, {});
    assert.deepStrictEqual({ ...settings.ajax.headers }, {});
});

function openMoves({ canMove = true, isConfirmed = true } = {}) {
    const page = { ajax: [], alerts: [], reload: () => {} };
    const context = vm.createContext({
        appPlugins: { view: {} },
        common: { ORDER: { canMove, noMoves: 'NONE', noPermission: 'DENIED' } },
        document: { createElement: () => ({ addEventListener(type, listener) { this.click = listener; } }) },
        Swal: { fire: () => ({ then: (callback) => callback({ isConfirmed }) }) },
        executeAjax: (options) => page.ajax.push(options),
        showAlert: (options) => page.alerts.push(options),
        getAjaxErrorMessage: () => 'ERROR',
        reload: page.reload,
    });
    vm.runInContext(read('admin/js/orders_view_preset.js'), context);
    page.draw = (moves) => {
        const element = { textContent: '', buttons: [], replaceChildren(...nodes) { this.buttons = nodes; } };
        context.appPlugins.view.moves(element, moves, { order_id: '7', status: 'paid' }, {}, { context: { API_URI: '/admin/api/orders' } });
        return element;
    };
    return page;
}

const PREPARE = [{ to: 'preparing', text: '준비 시작', confirm: '?' }];

test('상태 바꾸기는 서버가 준 것만 버튼으로 그리고, 화면이 본 상태를 함께 보낸다', () => {
    const page = openMoves();
    const element = page.draw(PREPARE);
    assert.deepStrictEqual(element.buttons.map((button) => [button.textContent, button.type]), [['준비 시작', 'button']]);
    element.buttons[0].click();
    const [request] = page.ajax;
    assert.deepStrictEqual([request.url, request.method, { ...request.data }], ['/admin/api/orders/move/7', 'patch', { from: 'paid', to: 'preparing' }]);
    request.error({ status: 409 });
    request.error({ status: 500 });
    assert.deepStrictEqual(page.alerts.map((alert) => alert.callback === page.reload), [true, false]);
});

test('권한이 없거나 옮길 곳이 없으면 버튼 대신 글을 보이고, 확인하지 않으면 보내지 않는다', () => {
    const denied = openMoves({ canMove: false }).draw(PREPARE);
    const none = openMoves().draw([]);
    assert.deepStrictEqual([denied.textContent, denied.buttons, none.textContent, none.buttons], ['DENIED', [], 'NONE', []]);
    const page = openMoves({ isConfirmed: false });
    page.draw(PREPARE).buttons[0].click();
    assert.deepStrictEqual(page.ajax, []);
});
