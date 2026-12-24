/**
 * 사용자 페이지의 로그인·가입·로그아웃 폼 (빌더-201): 오류를 칸에 알리고, 서버가 준 주소로만 옮긴다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/web/js/auth.js'), 'utf8');

function makeElement(extra = {}) {
    const classes = new Set();
    const attributes = {};
    return {
        dataset: {}, textContent: '', hidden: false, disabled: false, isFocused: false, classes, attributes,
        classList: { toggle: (name, isOn) => (isOn ? classes.add(name) : classes.delete(name)) },
        setAttribute: (name, value) => { attributes[name] = value; },
        removeAttribute: (name) => { delete attributes[name]; },
        focus() { this.isFocused = true; },
        ...extra,
    };
}

async function submit(name, status, body, redirect = '', { isMember = false, headers = {} } = {}) {
    const ids = {};
    for (const field of ['id', 'password']) {
        ids[`auth-${field}`] = makeElement({ id: `auth-${field}` });
        ids[`auth-${field}-error`] = makeElement();
    }
    const alertBox = makeElement({ hidden: true, dataset: { limit: 'LIMIT', failed: 'FAILED' } });
    const button = makeElement();
    const notice = makeElement({ textContent: 'DONE' });
    const done = makeElement({ hidden: true, querySelector: () => notice });
    const moved = [];
    const requests = [];
    let reloads = 0;
    let onSubmit;
    const form = makeElement({
        action: '/api/auth/' + name,
        dataset: { authForm: name, redirect, ...(isMember ? { authMember: '' } : {}) },
        querySelector: (selector) => (selector === '[data-auth-error]' ? alertBox : button),
        querySelectorAll: () => Object.values(ids).filter((element) => element.classes.has('is-invalid')),
        addEventListener: (type, listener) => { onSubmit = listener; },
    });
    vm.runInNewContext(code, {
        window: { location: { assign: (url) => moved.push(url), reload: () => { reloads += 1; } } },
        document: {
            querySelector: (selector) => (selector === '[data-auth-done]' ? done : form),
            getElementById: (id) => ids[id] || null,
        },
        FormData: class {}, URLSearchParams: class {},
        fetch: async (url, options) => {
            requests.push({ url, options });
            if (status === 0) throw new Error('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => body };
        },
    });
    await onSubmit({ preventDefault() {} });
    return { ids, alertBox, button, notice, done, form, moved, requests, reloads };
}

test('성공하면 서버가 정한 주소로 옮긴다', async () => {
    const page = await submit('login', 200, { data: [{ redirect_to: 'https://evil.test' }] }, 'https://site.test/orders');
    assert.deepStrictEqual(page.moved, ['https://site.test/orders']);
    assert.strictEqual(page.requests[0].options.method, 'POST');
    assert.strictEqual(page.requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
});

test('칸의 오류는 그 칸에 알리고 초점을 옮긴다. 칸이 없는 오류는 폼 위에', async () => {
    const page = await submit('signup', 422, { msg: 'M', errors: [{ param: 'password', msg: '짧음' }, { param: 'agree', msg: '동의 필요' }] });
    assert.strictEqual(page.ids['auth-password-error'].textContent, '짧음');
    assert.strictEqual(page.ids['auth-password'].attributes['aria-invalid'], 'true');
    assert.ok(page.ids['auth-password'].isFocused);
    assert.strictEqual(page.alertBox.textContent, '동의 필요');
    assert.strictEqual(page.button.disabled, false);
});

test('로그인 실패·요청 제한·연결 실패는 폼 위에 알린다', async () => {
    const failed = await submit('login', 404, { msg: '확인해주세요', errors: [{ param: null, msg: 'error occurred' }] }, '/x');
    assert.deepStrictEqual([failed.alertBox.textContent, failed.alertBox.hidden, failed.moved.length], ['확인해주세요', false, 0]);
    assert.strictEqual((await submit('login', 401, { msg: '토큰' }, '/x')).alertBox.textContent, 'LIMIT');
    assert.strictEqual((await submit('login', 0, null, '/x')).alertBox.textContent, 'FAILED');
});

test('가입하면 폼을 감추고 안내로 옮긴다. 승인 대기 안내는 서버의 문구', async () => {
    const page = await submit('signup', 201, { data: [{ user_id: 1 }] });
    assert.deepStrictEqual([page.form.hidden, page.done.hidden, page.done.isFocused, page.notice.textContent], [true, false, true, 'DONE']);
    assert.strictEqual((await submit('signup', 201, { data: [{ notice: '승인 대기' }] })).notice.textContent, '승인 대기');
});

test('이미 로그아웃된 사람의 로그아웃은 첫 화면으로', async () => {
    assert.deepStrictEqual((await submit('logout', 401, {}, '/home')).moved, ['/home']);
});

test('회원 화면의 401: 요청 제한은 알리고, 로그인이 풀렸으면 화면을 다시 연다', async () => {
    const limited = await submit('password', 401, {}, '', { isMember: true, headers: { 'Retry-After': '30' } });
    assert.deepStrictEqual([limited.alertBox.textContent, limited.reloads], ['LIMIT', 0]);
    const expired = await submit('password', 401, {}, '', { isMember: true });
    assert.deepStrictEqual([expired.alertBox.textContent, expired.reloads], ['', 1]);
});
