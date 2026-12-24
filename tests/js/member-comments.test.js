/**
 * 글 화면의 댓글 (빌더-235): 폼 만들기, 답글·수정·삭제 요청, 저장한 뒤 그 댓글로 가기, 오류를 알리고 쓴 글을 남기기
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/web/js/board.js'), 'utf8');

function makeElement(parts = {}, extra = {}) {
    const listeners = {};
    const attributes = {};
    const classes = new Set();
    return {
        dataset: {}, textContent: '', value: '', hidden: false, disabled: false, isFocused: false, isRemoved: false, inserted: [], listeners, attributes, classes, parts,
        classList: { toggle: (name, isOn) => (isOn ? classes.add(name) : classes.delete(name)) },
        querySelector: (selector) => parts[selector] || null,
        setAttribute: (name, value) => { attributes[name] = value; },
        removeAttribute: (name) => { delete attributes[name]; },
        addEventListener: (type, listener) => { listeners[type] = listener; },
        focus() { this.isFocused = true; },
        remove() { this.isRemoved = true; },
        after(element) { this.inserted.push(element); },
        append(element) { this.inserted.push(element); },
        contains: () => true,
        ...extra,
    };
}

function makeForm() {
    return makeElement(Object.fromEntries(['textarea', '[data-comment-invalid]', '[data-comment-error]', '[type=submit]', '[data-comment-cancel]', '[data-comment-label]'].map((selector) => [selector, makeElement()])));
}

const URL_BASE = 'https://site.test/board/article/9';

function open({ status = 200, body = { data: [{ comment_id: 45 }] }, headers = {}, search = '', hash = '', saved = null, isConfirmed = true, isStorageClosed = false, isWritable = true } = {}) {
    const buttons = makeElement({ '[data-comment-reply]': makeElement({}, { dataset: { commentReply: 'TO' } }), '[data-comment-edit]': makeElement(), '[data-comment-remove]': makeElement() }, { dataset: { commentButtons: '7' }, hidden: true });
    const text = makeElement({}, { textContent: '첫 줄\n둘째 줄' });
    const article = makeElement({ '[data-comment-text]': text, '[data-comment-error]': makeElement() });
    buttons.parentElement = article;
    const statusBox = makeElement();
    const section = makeElement(
        { '[data-comment-template]': isWritable && { content: { firstElementChild: { cloneNode: makeForm } } }, '[data-comment-status]': statusBox },
        {
            dataset: { add: '/add/9', edit: '/edit/', remove: '/remove/', view: URL_BASE, page: '2', confirm: 'SURE', writeLabel: 'WRITE', editLabel: 'EDIT', required: 'REQUIRED', saved: 'SAVED', removed: 'REMOVED', failed: 'FAILED', limit: 'LIMIT', login: 'LOGIN' },
            querySelectorAll: () => [buttons],
        },
    );
    const target = makeElement();
    const store = new Map(saved === null ? [] : [['web-comment-status', saved]]);
    const closed = () => { throw new Error('closed'); };
    const page = { section, buttons, article, text, statusBox, target, store, moved: [], replaced: [], reloads: 0, requests: [] };
    vm.runInNewContext(code, {
        window: {
            location: { href: URL_BASE + search + hash, pathname: '/board/article/9', search, hash, assign: (url) => page.moved.push(url), reload: () => { page.reloads += 1; } },
            history: { replaceState: (state, title, url) => page.replaced.push(url) },
            sessionStorage: isStorageClosed ? { getItem: closed, setItem: closed, removeItem: closed } : { getItem: (key) => store.get(key) ?? null, setItem: (key, value) => store.set(key, value), removeItem: (key) => store.delete(key) },
            setTimeout: (callback) => callback(),
            confirm: () => isConfirmed,
        },
        document: { querySelector: (selector) => (selector === '[data-comments]' ? section : null), getElementById: (id) => (id === 'comment-45' ? target : null) },
        FormData: class { constructor() { this.values = {}; } set(name, value) { this.values[name] = value; } },
        URL, Error, TypeError,
        fetch: async (url, options) => {
            page.requests.push({ url, method: options.method, values: options.body?.values });
            if (status === 0) throw new TypeError('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => body };
        },
    });
    [page.form] = section.inserted;
    page.submit = (form, value) => {
        if (value !== undefined) form.parts.textarea.value = value;
        return form.listeners.submit({ preventDefault() {} });
    };
    page.click = (name) => buttons.parts[`[data-comment-${name}]`].listeners.click();
    return page;
}

// vm 안에서 만든 객체는 원형이 달라 값만 견준다
const plain = (value) => JSON.parse(JSON.stringify(value));

test('쓰면 내용만 보내고 그 댓글이 있는 쪽으로 간다', async () => {
    const page = open();
    assert.strictEqual(page.buttons.hidden, false);
    assert.strictEqual(page.form.parts['[data-comment-cancel]'].isRemoved, true);
    await Promise.all([page.submit(page.form, '댓글'), page.submit(page.form)]);
    assert.deepStrictEqual(plain(page.requests), [{ url: '/add/9', method: 'POST', values: { content: '댓글' } }]);
    assert.deepStrictEqual([page.moved, page.store.get('web-comment-status')], [[`${URL_BASE}?comment=45#comment-45`], 'SAVED']);
});

test('답글은 부모 번호를 함께 보내고, 취소하면 버튼으로 돌아간다', async () => {
    const page = open();
    page.click('reply');
    const [form] = page.article.inserted;
    assert.deepStrictEqual([page.buttons.hidden, form.parts.textarea.isFocused, form.parts['[data-comment-label]'].textContent], [true, true, 'TO']);
    form.parts['[data-comment-cancel]'].listeners.click();
    assert.deepStrictEqual([form.isRemoved, page.buttons.hidden, page.buttons.parts['[data-comment-reply]'].isFocused], [true, false, true]);
    page.click('reply');
    await page.submit(page.article.inserted[1], '답글');
    assert.deepStrictEqual(plain(page.requests), [{ url: '/add/9', method: 'POST', values: { content: '답글', parent_id: '7' } }]);
});

test('수정은 줄바꿈까지 그대로 채우고, 같은 주소면 다시 읽는다', async () => {
    const page = open({ search: '?comment=45' });
    page.click('edit');
    const [form] = page.article.inserted;
    assert.deepStrictEqual([form.parts.textarea.value, page.text.hidden], ['첫 줄\n둘째 줄', true]);
    await page.submit(form, '고침');
    assert.deepStrictEqual(plain(page.requests), [{ url: '/edit/7', method: 'POST', values: { content: '고침' } }]);
    assert.deepStrictEqual([page.moved, page.replaced, page.reloads], [[], [`${URL_BASE}?comment=45#comment-45`], 1]);
});

test('삭제는 확인한 뒤 보내고 보던 쪽의 제목으로 간다', async () => {
    const canceled = open({ isConfirmed: false });
    await canceled.click('remove');
    assert.strictEqual(canceled.requests.length, 0);
    const page = open();
    await page.click('remove');
    assert.deepStrictEqual([page.requests[0].url, page.requests[0].method, page.moved], ['/remove/7', 'POST', [`${URL_BASE}?comments=2#comments-title`]]);
    const failed = open({ status: 404, body: { msg: '없음' } });
    await failed.click('remove');
    assert.deepStrictEqual([failed.article.parts['[data-comment-error]'].textContent, failed.moved, failed.buttons.parts['[data-comment-remove]'].disabled], ['없음', [], false]);
});

test('쓰기를 닫은 게시판에서는 폼 없이 삭제만 된다', async () => {
    const page = open({ isWritable: false, saved: 'REMOVED' });
    assert.deepStrictEqual([page.section.inserted.length, page.buttons.hidden, page.statusBox.textContent], [0, false, 'REMOVED']);
    await page.click('remove');
    assert.strictEqual(page.requests[0].url, '/remove/7');
});

test('빈 댓글은 보내지 않고 칸에 알린다', async () => {
    const page = open();
    await page.submit(page.form, ' \n ');
    const input = page.form.parts.textarea;
    assert.deepStrictEqual([page.requests.length, page.form.parts['[data-comment-invalid]'].textContent, input.isFocused, input.attributes['aria-invalid']], [0, 'REQUIRED', true, 'true']);
});

test('오류를 알리고 쓴 글과 화면은 그대로 둔다', async () => {
    const invalid = open({ status: 422, body: { errors: [{ param: 'content', msg: '길다' }] } });
    await invalid.submit(invalid.form, '댓글');
    assert.deepStrictEqual([invalid.form.parts['[data-comment-invalid]'].textContent, invalid.form.parts['[data-comment-error]'].hidden], ['길다', true]);
    for (const [options, message] of [[{ status: 401, headers: { 'Retry-After': '30' } }, 'LIMIT'], [{ status: 401 }, 'LOGIN'], [{ status: 404, body: { msg: '없음' } }, '없음'], [{ status: 0 }, 'FAILED'], [{ status: 500, body: {} }, 'FAILED']]) {
        const page = open(options);
        await page.submit(page.form, '댓글');
        const alertBox = page.form.parts['[data-comment-error]'];
        assert.deepStrictEqual([alertBox.textContent, alertBox.hidden, page.moved.length, page.form.parts.textarea.value, page.form.parts['[type=submit]'].disabled], [message, false, 0, '댓글', false]);
    }
});

test('저장한 뒤 연 화면은 결과를 한 번 알리고 그 댓글에 초점을 준다', () => {
    const page = open({ hash: '#comment-45', saved: 'SAVED' });
    assert.deepStrictEqual([page.statusBox.textContent, page.target.isFocused, page.store.size], ['SAVED', true, 0]);
    const plainVisit = open({ hash: '#comment-45' });
    assert.deepStrictEqual([plainVisit.statusBox.textContent, plainVisit.target.isFocused], ['', false]);
});

test('저장소를 막은 브라우저에서도 쓸 수 있다', async () => {
    const page = open({ isStorageClosed: true });
    await page.submit(page.form, '댓글');
    assert.strictEqual(page.moved.length, 1);
});
