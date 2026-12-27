/**
 * 댓글 블록과 상세 블록의 열람 기록·본문 HTML (빌더-172): 댓글은 글자로만 그리고, 블록마다 자기 레코드의 댓글만 부르고, 지우면 이벤트·요청이 남지 않는다
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');
const escapeHtml = read('app-page-utils.js').match(/function escapeHtml[\s\S]*?\n\}/)[0];

function load(widgets, screen = {}) {
    const state = { requests: [], alerts: [], submits: [], validations: [], ready: [] };
    const elements = {};
    Object.keys(widgets).forEach((id) => {
        const field = () => ({ value: '' });
        const form = { _event: field(), comment_id: field(), parent_id: field(), depth: field(), content: field(), article_id: field(), product_id: field() };
        const parts = {};
        const element = { dataset: { widget: id }, form, parts, handlers: [], contains: (node) => node === element };
        element.querySelector = (selector) => {
            if(selector === 'form') return form;
            const name = selector.match(/^\[data-comment="(.+)"\]$/)?.[1];
            if(!name) return elements[id].fields?.[selector] ?? null;
            parts[name] ??= { innerHTML: '', innerText: '', attributes: {}, setAttribute(key, value) { this.attributes[key] = value; } };
            return parts[name];
        };
        elements[id] = element;
    });

    const $ = (target) => {
        if(typeof target === 'function') return state.ready.push(target);
        const chain = {
            on(event, selector, handler) { target.handlers.push({ event, selector, handler }); return chain; },
            off(namespace) { target.handlers = target.handlers.filter((item) => !item.event.endsWith(namespace)); return chain; },
        };
        return chain;
    };
    const context = {
        console: { ...console, warn() {} }, $,
        document: { querySelector: (selector) => elements[selector.match(/^\[data-widget="(.+)"\]$/)?.[1]] ?? null },
        CSS: { escape: (value) => value },
        isObject: (value) => value !== null && typeof value === 'object' && !Array.isArray(value),
        isArray: Array.isArray,
        getLocale: (text) => text,
        makeEllipsis: (text) => text,
        renderViewValue: (element, column, value) => { element.textContent = value; },
        showAlert: (option) => state.alerts.push(option),
        submitAjax: (form, option) => state.submits.push({ form, ...option }),
        Swal: { fire: () => ({ then: (callback) => callback({ isConfirmed: true }) }) },
        executeAjax: (option) => {
            const request = { ...option, aborted: false, abort() { request.aborted = true; } };
            state.requests.push(request);
            return request;
        },
        FormValidation: {
            plugins: Object.fromEntries(['Trigger', 'Bootstrap5', 'SubmitButton', 'AutoFocus'].map((name) => [name, class {}])),
            formValidation: (form) => {
                const fv = { form, handlers: {}, destroyed: false, on(event, handler) { fv.handlers[event] = handler; return fv; }, destroy() { fv.destroyed = true; } };
                state.validations.push(fv);
                return fv;
            },
        },
        common: { WIDGETS: widgets, KEY: '5', IDENTIFIER: ['article_id'], API_PARAMS: {}, LOCALE: {}, ...screen },
    };
    vm.runInNewContext([escapeHtml, ...['class/BuilderWidgets.js', 'class/BuilderComments.js', 'class/BuilderView.js'].map(read)].join('\n')
        + '\nObject.assign(this, { BuilderWidgets });', context);
    return { ...context, ...state, elements };
}

const config = (more) => ({ component: 'block.comments', COMMENT_API_URI: '/api/comments', COMMENT_FIELD: 'article_id', ...more });
const comment = (more) => ({ comment_id: 1, content: 'a', created_dt: '2026-12-24 01:02:03', creater: { name: 'n', id: 'i' }, mine_yn: true, is_admin: false, reply_list: [], ...more });

/** 댓글 하나의 버튼 */
function button(name, { id = '7', mine = 'true', editable = mine, removable = mine, content = '글' } = {}) {
    const item = { getAttribute: (key) => ({ 'data-comment-id': id, 'data-mine-yn': mine, 'data-editable-yn': editable, 'data-removable-yn': removable })[key], querySelector: () => ({ innerText: content }) };
    return { closest: () => item, classList: { contains: (value) => value === `btn-comment-${name}` } };
}
const click = (element, selector, target) => element.handlers.find((item) => item.selector === selector).handler({ target });

test('댓글·답글의 내용과 작성자는 글자로만 그린다', () => {
    const { BuilderWidgets, elements, requests } = load({ a: config() });
    BuilderWidgets.mountElement(elements.a);
    const attack = '<img src=x onerror=alert(1)>"\'';
    const hostile = { content: attack, creater: { name: attack, id: '<script>' }, comment_id: '"><b>', mine_yn: '" onclick="x', is_admin: '"><u>', created_dt: '<i>4567890 <s>' };
    requests[0].success({ data: [comment({ ...hostile, reply_list: [comment(hostile)] })] });
    const html = elements.a.parts.list.innerHTML;
    assert.doesNotMatch(html, /<(img|script|b>|u>|s>|i>)/);
    assert.doesNotMatch(html, /" onclick="x/);
    assert.strictEqual(html.split('&lt;img src=x onerror=alert(1)&gt;&quot;&#39;').length - 1, 4);
});

test('내 댓글에만 수정·삭제가, 답글에는 답글 버튼이 없다', () => {
    const { BuilderWidgets, elements, requests } = load({ a: config() });
    BuilderWidgets.mountElement(elements.a);
    const count = (name) => elements.a.parts.list.innerHTML.split(`btn-comment-${name}"`).length - 1;
    requests[0].success({ data: [comment({ mine_yn: false, reply_list: [comment()] })] });
    assert.deepStrictEqual([count('reply'), count('edit'), count('delete')], [1, 1, 1]);
    // 고치고 지울 수 있는지는 서버의 값으로. 값이 없으면 내 것만
    requests[0].success({ data: [comment({ mine_yn: false, removable_yn: true, reply_list: [comment({ mine_yn: false, removable_yn: false })] })] });
    assert.deepStrictEqual([count('reply'), count('edit'), count('delete')], [1, 0, 1]);
    assert.match(elements.a.parts.list.innerHTML, /data-mine-yn="false" data-editable-yn="false" data-removable-yn="true"/);
    requests[0].success({ data: [comment({ mine_yn: false, editable_yn: true, removable_yn: true, reply_list: [comment({ mine_yn: false, editable_yn: true, removable_yn: true })] })] });
    assert.deepStrictEqual([count('reply'), count('edit'), count('delete')], [1, 2, 2]);
    requests[0].success({ data: [] });
    assert.strictEqual(elements.a.parts.list.innerHTML, '');
});

test('블록마다 자기 레코드의 댓글만 부른다', () => {
    const { BuilderWidgets, elements, requests } = load({
        a: config(),
        b: config({ CONTEXT: { KEY: 9 } }),
        v: { component: 'block.view', CONTEXT: { KEY: '8' } }, c: config({ owner: 'v', COMMENT_API_URI: '/api/productComments', COMMENT_FIELD: 'product_id' }),
        d: config({ CONTEXT: { KEY: { article_id: '3' } } }),
        // 키가 없으면 부르지 않는다 (조건 없는 조회는 모든 댓글이다)
        e: config({ CONTEXT: { KEY: '' } }),
    });
    ['a', 'b', 'c', 'd', 'e'].forEach((id) => BuilderWidgets.mountElement(elements[id]));
    assert.deepStrictEqual(requests.map(({ url, data }) => [url, { ...data }]), [
        ['/api/comments', { article_id: '5' }], ['/api/comments', { article_id: 9 }], ['/api/productComments', { product_id: '8' }], ['/api/comments', { article_id: '3' }],
    ]);
    assert.deepStrictEqual([elements.b.form.article_id.value, elements.c.form.product_id.value], [9, '8']);
});

test('등록·답글·수정·삭제 요청은 전과 같다', () => {
    const { BuilderWidgets, elements, requests, submits, validations, alerts } = load({ a: config() });
    BuilderWidgets.mountElement(elements.a);
    const { form, parts } = elements.a;
    const values = () => [form.comment_id.value, form.parent_id.value, form.depth.value, form.content.value];
    const submit = () => { validations[0].handlers['core.form.valid'](); return submits.at(-1).url; };
    requests[0].success({ data: [] });

    assert.deepStrictEqual(values(), [0, 0, 0, '']);
    click(elements.a, '.btn-comment', button('reply'));
    assert.deepStrictEqual(values(), [0, '7', 1, '']);
    assert.deepStrictEqual([parts['target-action'].innerText, parts.target.attributes['data-loaded']], ['Reply', 'true']);
    click(elements.a, '.btn-write-cancel');
    assert.deepStrictEqual([values(), parts.target.attributes['data-loaded']], [[0, 0, 0, ''], 'false']);

    click(elements.a, '.btn-comment', button('edit'));
    assert.deepStrictEqual(values(), ['7', 0, 0, '글']);
    assert.strictEqual(submit(), '/api/comments/7');
    submits[0].success();
    alerts.at(-1).callback();
    assert.strictEqual(requests.length, 2, '저장하면 목록을 새로 부른다');

    click(elements.a, '.btn-comment', button('delete'));
    assert.deepStrictEqual([requests[2].method, requests[2].url], ['delete', '/api/comments/7']);
    click(elements.a, '.btn-comment', button('delete', { mine: 'false' }));
    assert.strictEqual(requests.length, 3, '남의 댓글');
    assert.strictEqual(alerts.at(-1).type, 'warning');

    // 지울 수 있는 남의 댓글: 삭제는 보내고 수정은 막는다
    click(elements.a, '.btn-comment', button('delete', { mine: 'false', removable: 'true' }));
    assert.deepStrictEqual([requests.length, requests[3].method], [4, 'delete']);
    click(elements.a, '.btn-comment', button('edit', { id: '8', mine: 'false', removable: 'true' }));
    assert.deepStrictEqual([form.comment_id.value, alerts.at(-1).type], [0, 'warning']);
    // 고칠 수 있는 남의 댓글
    click(elements.a, '.btn-comment', button('edit', { id: '9', mine: 'false', editable: 'true' }));
    assert.strictEqual(form.comment_id.value, '9');
});

test('지우면 이벤트·검증·요청이 남지 않고, 늦게 온 응답이 그리지 않는다', () => {
    const { BuilderWidgets, elements, requests, validations } = load({ a: config() });
    const comments = BuilderWidgets.mountElement(elements.a);
    assert.strictEqual(elements.a.handlers.length, 2);
    BuilderWidgets.unmount(elements.a);
    assert.deepStrictEqual([elements.a.handlers.length, validations[0].destroyed, requests[0].aborted, BuilderWidgets.instances.size], [0, true, true, 0]);
    requests[0].success({ data: [comment()] });
    comments.reload();
    assert.deepStrictEqual([requests.length, elements.a.parts.list], [1, undefined]);
});

test('상세를 열면 설정이 있을 때만 열람을 기록하고, 정화된 칸만 HTML 로 넣는다', () => {
    const { BuilderWidgets, elements, requests } = load({
        a: { component: 'block.view', READ_API_URI: '/api/articleRead', VIEW_HTML: ['content'], VIEW_COLUMNS: [{ field: 'subject' }, { field: 'content' }] },
        b: { component: 'block.view', CONTEXT: { KEY: '6' } },
    });
    const [a, b] = ['a', 'b'].map((id) => BuilderWidgets.mountElement(elements[id]));
    a.markRead();
    b.markRead();
    assert.deepStrictEqual(requests.map(({ url, method, data }) => [url, method, { ...data }]), [['/api/articleRead', 'put', { article_id: '5' }]]);

    elements.a.fields = { '#a-subject': {}, '#a-content': {} };
    a.render({ subject: '<b>', content: '<p>글</p>' });
    assert.deepStrictEqual(elements.a.fields, { '#a-subject': { textContent: '<b>' }, '#a-content': { innerHTML: '<p>글</p>' } });
});
