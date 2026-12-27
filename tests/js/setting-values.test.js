// 화면 스크립트 중 설정·DB 값을 읽는 함수만 꺼내 브라우저 없이 확인한다 (npm run test:js, 빌더-282)
const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const acorn = require('acorn');

const js = path.join(__dirname, '../../public/assets');

// 파일 안(중첩 포함)에서 이름이 같은 함수 선언을 찾아 context 에서 실행할 수 있게 한다
function load(file, name, context) {
    const code = readFileSync(path.join(js, file), 'utf8');
    const find = (node) => {
        if (!node || typeof node !== 'object') return null;
        if (node.type === 'FunctionDeclaration' && node.id.name === name) return node;
        for (const child of Object.values(node)) {
            const found = find(child);
            if (found) return found;
        }
        return null;
    };
    const node = find(acorn.parse(code, { ecmaVersion: 2022 }));
    assert.ok(node, `${file} 에 ${name} 이 없음`);
    vm.runInContext(code.slice(node.start, node.end), context);
    return context[name];
}

const context = () => vm.createContext({ console: { warn() {}, error() {}, log() {} } });
const plain = (value) => JSON.parse(JSON.stringify(value));

test('change_after 는 JSON 과 예전 작은따옴표 형식을 모두 읽는다', () => {
    const parse = load('builder/js/app-page-utils.js', 'parseChangeAfter', context());
    const read = (changeAfter) => plain(parse({ dataset: { changeAfter } }));
    const value = { callback: 'fn', params: { target: `it's "x"` } };
    assert.deepEqual(read(JSON.stringify(value)), value);
    assert.deepEqual(read(`{'callback':'fn','params':{'target':'grade_cd'}}`), { callback: 'fn', params: { target: 'grade_cd' } });
    assert.equal(read('{broken'), null);
    assert.equal(read(undefined), null);
});

test('select2 change 가 따옴표가 든 params 를 콜백에 넘긴다', () => {
    const handlers = {};
    const chain = { data() {}, attr() {}, parent() {}, wrap: () => chain, select2: () => chain, off: () => chain,
        on(name, handler) { handlers[name] = handler; return chain; } };
    const ctx = context();
    let received;
    Object.assign(ctx, { window: { fn: (node, params) => { received = params; } }, $: () => chain, appPlugins: { form: {} }, setSelectEmptyOption() {}, focusSelect2() {} });
    load('builder/js/app-page-utils.js', 'parseChangeAfter', ctx);
    const init = load('builder/js/app-page-form.js', 'initSelect2', ctx);
    init({ name: 'a', dataset: { changeAfter: JSON.stringify({ callback: 'fn', params: { target: "it's" } }) } });
    handlers['change.formSelect2']();
    assert.deepEqual(plain(received), { target: "it's" });
});

test('이동·요청 주소는 스크립트 스킴을 막는다', () => {
    const ctx = context();
    load('base/js/actions.js', 'isSafeUrl', ctx);
    const isSafeListUrl = load('builder/js/app-page-list.js', 'isSafeListUrl', ctx);
    for (const url of ['javascript:alert(1)', ' JavaScript:alert(1)', 'java\tscript:alert(1)', '\u0001 javascript:alert(1)', 'data:text/html,x', null]) {
        assert.equal(isSafeListUrl(url), false, JSON.stringify(url));
    }
    for (const url of ['/admin', 'admin/a?x=javascript:1', 'https://example.com', 'mailto:a@b.c', '#']) {
        assert.equal(isSafeListUrl(url), true, url);
    }
});

test('data-action go 는 스크립트 주소로 이동하지 않는다', () => {
    const ctx = context();
    Object.assign(ctx, { window: {}, location: { href: 'before' }, document: { addEventListener() {} } });
    vm.runInContext(readFileSync(path.join(js, 'base/js/actions.js'), 'utf8'), ctx);
    ctx.window.pageActions.go({ dataset: { href: 'javascript:alert(1)' } });
    assert.equal(ctx.location.href, 'before');
    ctx.window.pageActions.go({ dataset: { href: '/admin' } });
    assert.equal(ctx.location.href, '/admin');
});

test('setDynamicSelectOptions 는 스크립트 주소로 요청하지 않는다', () => {
    const ctx = context();
    const urls = [];
    const request = { done: () => request, fail: () => request };
    Object.assign(ctx, { document: { querySelector: () => ({ value: '1', dataset: { formField: 'a' } }) }, BuilderWidgets: { contextOf: () => ({ API_URI: '/api' }) },
        $: { ajax: (options) => { urls.push(options.url); return request; } } });
    load('base/js/actions.js', 'isSafeUrl', ctx);
    const run = load('builder/js/app-page-form.js', 'setDynamicSelectOptions', ctx);
    run('#a', { target: '#b', url: 'javascript:alert(1)' });
    run('#a', { target: '#b', url: '/x' });
    run('#a', { target: '#b' });
    assert.deepEqual(urls, ['/x', '/api/options']);
});

test('메뉴 이름(DB 값)을 HTML 로 넣지 않는다', () => {
    const title = '<img src=x onerror=alert(1)>';
    const item = { dataset: { i18n: title } };
    const ctx = context();
    Object.assign(ctx, { i18next: { language: 'en', t: (key) => key }, document: { querySelectorAll: () => [item], querySelector: () => null } });
    load('builder/js/main.js', 'localize', ctx)();
    assert.equal(item.innerHTML, undefined);
    assert.equal(item.textContent, title);
});

test('selectpicker 로 여러 번 바꿔도 change_after 대상을 찾는다 (빌더-283)', () => {
    const ctx = context();
    const fields = { method: { id: 'form_side-method' } };
    const targets = [];
    let changed;
    const node = { id: 'form_side-class', dataset: { changeAfter: JSON.stringify({ callback: 'onChangeTriggerSelect', params: { target: 'method', add_uri: 'x' } }) },
        closest: () => ({ querySelector: (selector) => fields[selector.match(/^\[data-form-field="(.*)"\]$/)[1]] ?? null }) };
    const $select = { is: () => true, each(fn) { fn.call(node); }, data() {}, off: () => $select, on(name, handler) { changed = handler; return $select; },
        selectpicker() {}, find: () => ({ addClass() {} }) };
    Object.assign(ctx, { window: {}, $: () => $select, setDynamicSelectOptions: (selector, params) => targets.push([selector, plain(params)]) });
    load('builder/js/app-page-utils.js', 'parseChangeAfter', ctx);
    ctx.window.onChangeTriggerSelect = load('builder/js/app-page-utils.js', 'onChangeTriggerSelect', ctx);
    load('builder/js/app-page-utils.js', 'initSelectpicker', ctx)(node);
    changed();
    changed();
    const expected = ['#form_side-class', { target: '#form_side-method', add_uri: 'x' }];
    assert.deepEqual(targets, [expected, expected]);
});

test('파일 삭제·순서의 종류는 list_delete 의 글자, true 면 칸 이름이다', () => {
    const type = load('builder/js/app-page-form.js', 'getListFileType', context());
    const field = (list_delete) => ({ field: 'photo', form_attributes: { list_delete } });
    assert.equal(type(field('thumbnail')), 'thumbnail');
    for (const value of [true, false, '', undefined]) assert.equal(type(field(value)), 'photo');
});

test('상세 화면의 켬·끔 스위치는 글자로 덮지 않고 상태만 맞춘다 (286)', () => {
    const ctx = context();
    load('builder/js/app-page-view.js', 'isViewFileList', Object.assign(ctx, { isArray: Array.isArray, BuilderWidgets: { contextOf: () => ({}) } }));
    load('builder/js/app-page-view.js', 'formatViewValue', ctx);
    const render = load('builder/js/app-page-view.js', 'renderViewValue', ctx);
    const input = { value: 'Y', checked: false };
    const toggle = { tagName: 'DIV', classList: { contains: (name) => name === 'custom-toggle-wrapper' }, querySelector: () => input };
    for (const [value, checked] of [['Y', true], ['N', false], ['Y', true], [null, false]]) {
        render(toggle, { field: 'use_yn' }, value);
        assert.equal(input.checked, checked);
        assert.equal(toggle.textContent, undefined);
    }
    const text = { tagName: 'DIV', classList: { contains: () => false } };
    render(text, { field: 'memo' }, '글');
    assert.equal(text.textContent, '글');
});

test('비밀번호 유형의 환경값 칸은 가려 입력하고, 값이 있다는 것만 알린다 (179)', () => {
    const sync = load('builder/js/app-page-system-config.js', 'syncCfgSecretInput', context());
    const input = {};
    sync(input, true, true, '설정됨');
    assert.deepEqual(input, { type: 'password', autocomplete: 'new-password', placeholder: '설정됨' });
    sync(input, true, false, '설정됨');
    assert.equal(input.placeholder, '');
    sync(input, false, true, '설정됨');
    assert.deepEqual(input, { type: 'text', autocomplete: 'off', placeholder: '' });
});
