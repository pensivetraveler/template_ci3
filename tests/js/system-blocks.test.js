/**
 * 시스템 설정(block.system-config)·시스템 코드(block.system-code) 블록: 자기 요소·자기 주소만 쓰고, 지우면 이벤트가 남지 않는다 (빌더-170)
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');
const outside = () => { throw new Error('document 에서 찾았다'); };
const plain = (value) => JSON.parse(JSON.stringify(value));

/** 선택자 하나에 답하는 버튼. closest 는 가진 것만 돌려준다 */
const button = (parents, dataset = {}) => {
    const node = { dataset };
    node.closest = (selector) => (parents[selector] === true ? node : parents[selector] ?? null);
    return node;
};

/** 블록·폼·목록 요소. 진짜 EventTarget 이라 리스너가 남았는지 볼 수 있다 */
class Node extends EventTarget {
    constructor(id, children = [], tabs = []) {
        super();
        this.dataset = { widget: id };
        this.children = children;
        this.tabs = tabs;
    }
    querySelector(selector) { return this.children.find((node) => selector === `[data-widget="${node.dataset.widget}"]`) ?? null; }
    querySelectorAll() { return this.tabs; }
    contains(node) { return node === this || this.children.includes(node); }
    fire(type, target) {
        const event = new Event(type);
        Object.defineProperty(event, 'target', { value: target });
        this.dispatchEvent(event);
    }
}

/** 환경값 폼: 값 칸에 끼운 선택 상자를 기억한다 */
class ConfigForm extends Node {
    constructor(id) {
        super(id);
        this.select = null;
        this.offcanvas = new EventTarget();
        this.cmb_cfg = { value: 'A_B' };
        this.big_cfg = { name: 'big_cfg' };
        this.cfg_type = { value: 'text', handlers: {} };
        this.cfg_options = { value: 'x|X표시\ny\n|비움', handlers: {} };
        this.cfg_val = { value: 'y', style: {}, events: [], after: (select) => { this.select = select; }, dispatchEvent: (event) => this.cfg_val.events.push(event.type) };
    }
    closest() { return this.offcanvas; }
    querySelector(selector) { return this.select && selector === `#${this.select.id}` ? { remove: () => { this.select = null; } } : null; }
}

function load(script, widgets) {
    const calls = { deleted: [], forms: [], picked: [], storage: {}, shown: [], alerts: [] };
    const $ = (target) => {
        const nodes = Array.isArray(target) ? target : [target];
        return {
            on: (type, handler) => nodes.forEach((node) => { node.handlers[type] = handler; }),
            off: (namespace) => nodes.forEach((node) => Object.keys(node.handlers).filter((type) => type.endsWith(namespace)).forEach((type) => delete node.handlers[type])),
            val: () => nodes[0].value,
            selectpicker: (...args) => calls.picked.push([nodes[0].name, ...args]),
        };
    };
    const context = {
        console, AbortController, Event, $,
        document: { querySelector: outside, querySelectorAll: outside, createElement: () => {
            const select = new EventTarget();
            select.options = [];
            select.add = (option) => select.options.push(option);
            return select;
        } },
        Option: function (label, value) { this.label = label; this.value = value; },
        FormValidation: { plugins: { Message: class {} } },
        common: { WIDGETS: widgets, API_URI: '/api/screen', IDENTIFIER: ['wrong'], API_PARAMS: { big_cd: 'WRONG' }, LOCALE: 'ko' },
        sessionStorage: { getItem: (key) => calls.storage[key] ?? null, setItem: (key, value) => { calls.storage[key] = value; } },
        bootstrap: { Tab: { getOrCreateInstance: (tab) => ({ show: () => calls.shown.push(tab.dataset.bsTarget) }) } },
        getLocale: (text) => text,
        getRedirectActionData: (node, identifiers) => ({ [identifiers[0]]: node.dataset.id }),
        deleteData: (key, callback, screen) => calls.deleted.push([key, screen.API_URI]),
        showAlert: (options) => calls.alerts.push(options),
        getAjaxErrorMessage: () => 'error',
        moveMessageOutOfInputGroup: () => {}, onLoadedLayout: () => {}, preparePlugins: () => {}, reload: () => {},
    };
    vm.runInNewContext(read('class/BuilderWidgets.js').replace(/\n\$\(function[\s\S]*$/, '\n') + '\n' + read(script) + '\nObject.assign(this, { BuilderWidgets });', context);
    context.BuilderWidgets.register('block.form', (element, id) => ({
        id, form: element, savedMessage: 'saved', init() {}, bindOffcanvas() {}, destroy() {},
        validate(options) { this.options = options; },
        save(options) { this.saving = options; },
        markServerErrors() { calls.forms.push([id, 'marked']); },
        ready: (mode) => calls.forms.push([id, mode]),
        fetch: (key) => calls.forms.push([id, plain(key)]),
    }));
    return { context, calls };
}

/* 시스템 설정 */

function loadConfig(storage = {}) {
    const widgets = {};
    for(const id of ['a', 'b']) {
        widgets[id] = { component: 'block.system-config', form: `${id}-form`, big: `${id}-big`, DISABLED_OPTIONS: { A_B: ['x'] }, CONTEXT: { API_URI: `/api/${id}`, IDENTIFIER: ['cmb_cfg'], API_PARAMS: [] } };
        widgets[`${id}-form`] = widgets[`${id}-big`] = { component: 'block.form', owner: id };
    }
    const loaded = load('app-page-system-config.js', widgets);
    Object.assign(loaded.calls.storage, storage);
    const blocks = ['a', 'b'].map((id) => new Node(id, [new ConfigForm(`${id}-form`), new Node(`${id}-big`)], [0, 1].map((index) => ({ dataset: { bsTarget: `#${id}-tab-${index}` } }))));
    blocks.forEach((block) => loaded.context.BuilderWidgets.mountElement(block));
    const press = (block, action, id, parents = {}) => block.fire('click', button({ '[data-config-action]': true, ...parents }, { configAction: action, id }));
    return { ...loaded, blocks, press };
}

test('시스템 설정: 블록이 둘이어도 버튼은 자기 폼·자기 주소를 쓴다', () => {
    const { calls, blocks: [a, b], press } = loadConfig();
    press(a, 'edit', 'SYS_X');
    press(b, 'editBig', 'SYS');
    press(b, 'addBig');
    press(b, 'add', undefined, { '.tab-pane': { dataset: { bigCfg: 'MAIL' } } });
    assert.deepStrictEqual(calls.forms, [['a-form', 'update'], ['a-form', { cmb_cfg: 'SYS_X' }], ['b-big', 'update'], ['b-big', { cmb_cfg: 'SYS_000' }], ['b-big', 'create'], ['b-form', 'create']]);
    assert.deepStrictEqual(calls.picked, [['big_cfg', 'val', 'MAIL']]);

    press(a, 'delete', 'SYS_X');
    press(b, 'deleteBig', 'SYS');
    assert.deepStrictEqual(plain(calls.deleted), [[{ cmb_cfg: 'SYS_X' }, '/api/a'], [{ cmb_cfg: 'SYS_000' }, '/api/b']]);
});

test('시스템 설정: 비밀번호 유형은 가려 입력하고 저장된 값이 있으면 그렇다고만 알린다 (179)', () => {
    const { blocks: [a] } = loadConfig();
    const form = a.children[0];
    const block = { form: { id: 'a-form', form, record: { cfg_val_set: 'Y' } }, config: { SECRET_PLACEHOLDER: '설정됨' } };
    const { context } = loadConfig();
    const sync = vm.runInContext('BuilderSystemConfig.prototype.syncValueControl', context);
    form.cfg_type.value = 'password';
    sync.call(block);
    assert.deepStrictEqual([form.cfg_val.type, form.cfg_val.placeholder], ['password', '설정됨']);
    block.form.record = null;
    sync.call(block);
    assert.strictEqual(form.cfg_val.placeholder, '');
    form.cfg_type.value = 'text';
    sync.call(block);
    assert.strictEqual(form.cfg_val.type, 'text');
});

test('시스템 설정: 드롭다운이면 선택 상자를 보이고 고른 값을 입력칸에 넣는다', () => {
    const { blocks: [a, b] } = loadConfig();
    const form = a.children[0];
    form.cfg_type.value = 'dropdown';
    form.cfg_type.handlers['change.builderSystemConfig-a']();
    assert.strictEqual(form.select.id, 'a-form-cfg_val-select');
    assert.strictEqual(form.cfg_val.style.display, 'none');
    assert.deepStrictEqual(form.select.options.map((option) => [option.value, option.label, option.disabled]), [['x', 'X표시', true], ['y', 'y', false], ['', '비움', false]]);
    assert.strictEqual(form.select.value, 'y');
    assert.strictEqual(b.children[0].select, null);

    form.select.value = 'x';
    form.select.dispatchEvent(new Event('change'));
    assert.strictEqual(form.cfg_val.value, 'x');
    assert.deepStrictEqual(form.cfg_val.events, ['input', 'change']);

    // 폼을 비우면(닫힘) 유형도 돌아가 입력칸이 다시 보인다
    form.cfg_type.value = 'text';
    form.offcanvas.dispatchEvent(new Event('hidden.bs.offcanvas'));
    assert.strictEqual(form.select, null);
    assert.strictEqual(form.cfg_val.style.display, '');
});

test('시스템 설정: 보던 탭을 블록마다 기억하고, 없는 탭이면 그대로 둔다', () => {
    const { calls, blocks: [a, b] } = loadConfig({ 'a-tab': '#a-tab-1', 'b-tab': '#a-tab-1' });
    assert.deepStrictEqual(calls.shown, ['#a-tab-1']);
    b.fire('shown.bs.tab', b.tabs[1]);
    a.fire('shown.bs.tab', b.tabs[0]);
    assert.deepStrictEqual(calls.storage, { 'a-tab': '#a-tab-1', 'b-tab': '#b-tab-1' });
});

test('시스템 설정: 저장 오류는 이유를 알림으로, 422 는 칸에 보인다', () => {
    const { context, calls } = loadConfig();
    const save = (id, jqXHR) => {
        const form = context.BuilderWidgets.get(id);
        form.options.onValid();
        form.saving.error(jqXHR);
    };
    save('a-form', { status: 400, responseJSON: { errors: [{ msg: '하나' }, { msg: '둘' }] } });
    save('a-big', { status: 422, responseJSON: { errors: [{ msg: '형식' }] } });
    save('a-big', { status: 500 });
    assert.deepStrictEqual(calls.alerts.map((alert) => alert.text), ['하나\n둘', '형식', 'error']);
    save('a-form', { status: 422, responseJSON: { errors: [{ msg: '형식' }] } });
    assert.deepStrictEqual(calls.forms, [['a-form', 'marked']]);
});

test('시스템 설정: 지우면 이 블록의 이벤트만 끊긴다', () => {
    const { context, calls, blocks: [a, b], press } = loadConfig();
    context.BuilderWidgets.unmount(a);
    for(const id of ['a', 'a-form', 'a-big']) assert.strictEqual(context.BuilderWidgets.get(id), null);

    const form = a.children[0];
    assert.deepStrictEqual([form.cfg_type.handlers, form.cfg_options.handlers], [{}, {}]);
    form.cfg_type.value = 'dropdown';
    form.dispatchEvent(new Event('fetchFrmValues'));
    form.offcanvas.dispatchEvent(new Event('hidden.bs.offcanvas'));
    assert.strictEqual(form.select, null);
    press(a, 'addBig');
    a.fire('shown.bs.tab', a.tabs[0]);
    assert.deepStrictEqual([calls.forms, calls.storage], [[], {}]);

    press(b, 'addBig');
    assert.deepStrictEqual(calls.forms, [['b-big', 'create']]);
    assert.deepStrictEqual(Object.keys(b.children[0].cfg_type.handlers), ['change.builderSystemConfig-b']);
});

/* 시스템 코드 */

function loadCode() {
    const widgets = {};
    for(const id of ['a', 'b']) {
        widgets[id] = { component: 'block.system-code', list: `${id}-list`, big: `${id}-big`, CONTEXT: { API_URI: `/api/${id}`, API_PARAMS: { big_cd: 'USR' } } };
        widgets[`${id}-list`] = { component: 'block.list', owner: id };
        widgets[`${id}-big`] = { component: 'block.form', owner: id };
    }
    const loaded = load('app-page-system-code.js', widgets);
    const tables = {};
    loaded.context.BuilderWidgets.register('block.list', (element, id) => {
        const log = tables[id] = [];
        const table = { responsive: { recalc: () => table }, columns: { adjust: () => table }, draw: (reset) => log.push(['draw', reset]), ajax: { reload: (_, reset) => log.push(['reload', loaded.context.BuilderWidgets.context(id).API_PARAMS.big_cd, reset]) } };
        return { element, table, init() {}, destroy() {} };
    });
    const blocks = ['a', 'b'].map((id) => new Node(id, [new Node(`${id}-list`), new Node(`${id}-big`)]));
    blocks.forEach((block) => loaded.context.BuilderWidgets.mountElement(block));
    const tab = (id) => button({ '.system-code-nav .nav-item': { dataset: { id } } });
    return { ...loaded, tables, blocks, tab, press: (block, selector) => block.fire('click', button({ [selector]: true })) };
}

test('시스템 코드: 탭은 자기 목록만 그 대분류로 다시 읽고, 대분류 버튼은 고른 것을 쓴다', () => {
    const { context, calls, tables, blocks: [a, b], tab, press } = loadCode();
    assert.deepStrictEqual(tables, { 'a-list': [['draw', false]], 'b-list': [['draw', false]] });

    b.fire('click', tab('COM'));
    b.fire('shown.bs.tab', tab('COM'));
    assert.deepStrictEqual(tables, { 'a-list': [['draw', false]], 'b-list': [['draw', false], ['reload', 'COM', false], ['draw', false]] });
    assert.strictEqual(context.common.API_PARAMS.big_cd, 'WRONG');

    press(a, '.edit-big-cd');
    press(b, '.edit-big-cd');
    press(b, '.add-big-cd');
    press(b, '.delete-big-cd');
    assert.deepStrictEqual(calls.forms, [['a-big', 'update'], ['a-big', { cmb_cd: 'USR000' }], ['b-big', 'update'], ['b-big', { cmb_cd: 'COM000' }], ['b-big', 'create']]);
    assert.deepStrictEqual(plain(calls.deleted), [[{ cmb_cd: 'COM000' }, '/api/b']]);

    // 안내 탭: 대분류를 비우고 다시 읽지 않는다
    b.fire('click', tab(''));
    b.fire('shown.bs.tab', tab(''));
    assert.strictEqual(tables['b-list'].length, 3);
    assert.strictEqual(context.BuilderWidgets.context('b').API_PARAMS.big_cd, undefined);
});

test('시스템 코드: 지우면 이 블록의 이벤트만 끊긴다', () => {
    const { context, calls, tables, blocks: [a, b], tab, press } = loadCode();
    context.BuilderWidgets.unmount(a);
    for(const id of ['a', 'a-list', 'a-big']) assert.strictEqual(context.BuilderWidgets.get(id), null);
    a.fire('click', tab('COM'));
    a.fire('shown.bs.tab', tab('COM'));
    press(a, '.add-big-cd');
    assert.deepStrictEqual([tables['a-list'], calls.forms], [[['draw', false]], []]);
    press(b, '.add-big-cd');
    assert.deepStrictEqual(calls.forms, [['b-big', 'create']]);
});
