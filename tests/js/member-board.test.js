/**
 * 게시판의 글쓰기·삭제 (빌더-226): 보내기 전 검사, 칸의 오류, 두 번 누르기, 로그인이 풀려도 쓴 글이 남는지
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/web/js/board.js'), 'utf8');

function makeElement(extra = {}) {
    const classes = new Set();
    const attributes = {};
    const listeners = {};
    return {
        dataset: {}, textContent: '', hidden: false, disabled: false, isFocused: false, classes, attributes, listeners,
        classList: { toggle: (name, isOn) => (isOn ? classes.add(name) : classes.delete(name)), contains: (name) => classes.has(name) },
        setAttribute: (name, value) => { attributes[name] = value; },
        removeAttribute: (name) => { delete attributes[name]; },
        addEventListener: (type, listener) => { listeners[type] = listener; },
        focus() { this.isFocused = true; },
        ...extra,
    };
}

function open({ status = 200, body = {}, headers = {}, subject = '제목', files = [], isConfirmed = true, isRemove = false } = {}) {
    const root = makeElement({ innerHTML: '<p>본문</p>' });
    const ids = { 'post-content': makeElement(), 'post-content-label': makeElement() };
    ids['post-subject'] = makeElement({ value: subject, dataset: { required: 'REQUIRED' } });
    ids['post-uploads'] = makeElement({ files, dataset: { maxFiles: '3', maxUploads: '20', maxSize: '1000', maxPost: '1050576', tooMany: 'MANY', tooBig: 'BIG', tooLarge: 'LARGE' } });
    for (const name of ['subject', 'content', 'uploads']) ids[`post-${name}-error`] = makeElement();
    const alertBox = makeElement({ hidden: true, dataset: { failed: 'FAILED', limit: 'LIMIT', login: 'LOGIN' } });
    const editorBox = makeElement({ querySelector: () => makeElement(), querySelectorAll: () => [] });
    const button = makeElement();
    const form = makeElement({
        action: '/api/memberArticles/add/3', dataset: { redirect: '/board/article' },
        querySelector: (selector) => ({ '[data-post-error]': alertBox, '[data-post-editor]': editorBox })[selector] || button,
    });
    const remove = makeElement({ hidden: true, dataset: { postRemove: '/api/memberArticles/remove/7', redirect: '/board/3', confirm: 'SURE' } });
    const page = { ids, root, alertBox, button, editorBox, form, remove, moved: [], requests: [], options: null };
    vm.runInNewContext(code, {
        window: { location: { assign: (url) => page.moved.push(url) }, confirm: () => isConfirmed },
        document: {
            querySelector: (selector) => {
                if (selector === '[data-post-error]') return alertBox;
                if (selector === '[data-post-remove]') return isRemove ? remove : null;
                if (selector === '[data-comments]') return null;
                return isRemove ? null : form;
            },
            getElementById: (id) => ids[id] || null,
        },
        Quill: class { constructor(box, options) { page.options = options; this.root = root; } on() {} focus() { root.focus(); } },
        FormData: class { constructor() { this.values = {}; } set(name, value) { this.values[name] = value; } },
        Error, TypeError,
        fetch: async (url, options) => {
            page.requests.push({ url, options });
            if (status === 0) throw new TypeError('network');
            return { ok: status < 300, status, headers: new Map(Object.entries(headers)), json: async () => body };
        },
    });
    page.submit = () => form.listeners.submit({ preventDefault() {} });
    return page;
}

test('저장하면 응답의 번호로 글 화면에 간다. 본문은 편집기의 것', async () => {
    const page = open({ status: 201, body: { data: [{ article_id: 12, url: 'https://evil.test' }] } });
    await page.submit();
    assert.deepStrictEqual(page.moved, ['/board/article/12']);
    assert.strictEqual(page.requests[0].options.method, 'POST');
    assert.strictEqual(page.requests[0].options.body.values.content, '<p>본문</p>');
});

test('두 번 눌러도 한 번만 보낸다', async () => {
    const page = open({ status: 201, body: { data: [{ article_id: 12 }] } });
    await Promise.all([page.submit(), page.submit()]);
    await page.submit();
    assert.strictEqual(page.requests.length, 1);
});

test('보내기 전에 빈 제목과 첨부의 수·크기를 알린다', async () => {
    const empty = open({ subject: '  ' });
    await empty.submit();
    assert.deepStrictEqual([empty.requests.length, empty.ids['post-subject-error'].textContent, empty.ids['post-subject'].isFocused, empty.button.disabled], [0, 'REQUIRED', true, false]);
    for (const [files, message] of [[[1, 1, 1, 1], 'MANY'], [[1001], 'BIG'], [[900, 900, 900], 'LARGE']]) {
        const page = open({ files: files.map((size) => ({ size })) });
        await page.submit();
        assert.deepStrictEqual([page.requests.length, page.ids['post-uploads-error'].textContent], [0, message]);
    }
});

test('서버의 오류는 그 칸에 알리고 초점을 옮긴다', async () => {
    const page = open({ status: 422, body: { errors: [{ param: 'content', msg: '내용 없음' }, { param: 'uploads', msg: '형식' }] } });
    await page.submit();
    assert.deepStrictEqual([page.ids['post-content-error'].textContent, page.ids['post-uploads-error'].textContent], ['내용 없음', '형식']);
    assert.ok(page.root.isFocused && page.editorBox.classes.has('is-invalid'));
    assert.deepStrictEqual([page.button.disabled, page.moved.length, page.alertBox.hidden], [false, 0, true]);
});

test('요청 제한·풀린 로그인·연결 실패는 폼 위에 알리고 화면을 옮기지 않는다', async () => {
    for (const [options, message] of [[{ status: 401, headers: { 'Retry-After': '30' } }, 'LIMIT'], [{ status: 401 }, 'LOGIN'], [{ status: 404, body: { msg: '없음' } }, '없음'], [{ status: 0 }, 'FAILED'], [{ status: 500 }, 'FAILED']]) {
        const page = open(options);
        await page.submit();
        assert.deepStrictEqual([page.alertBox.textContent, page.alertBox.hidden, page.moved.length, page.button.disabled], [message, false, 0, false]);
    }
});

test('편집기는 이미지를 받지 않고 Tab 을 가두지 않는다', () => {
    const { options } = open();
    assert.ok(!options.formats.includes('image') && !options.formats.includes('color'));
    assert.strictEqual(options.modules.keyboard.bindings.tab, false);
});

test('삭제는 확인한 뒤 POST 로 보내고 목록으로 간다', async () => {
    const page = open({ isRemove: true });
    assert.strictEqual(page.remove.hidden, false);
    await page.remove.listeners.click();
    assert.deepStrictEqual([page.requests[0].url, page.requests[0].options.method, page.moved], ['/api/memberArticles/remove/7', 'POST', ['/board/3']]);
    const canceled = open({ isRemove: true, isConfirmed: false });
    await canceled.remove.listeners.click();
    assert.strictEqual(canceled.requests.length, 0);
});
