/**
 * 메뉴 관리 블록(block.menu-list): 자기 요소·자기 주소만 쓰고, 지우면 이벤트·조회·끌기가 남지 않는다 (빌더-168)
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');

/** 트리에 든 메뉴 하나 */
const item = (id, parent = '0') => {
    const node = { dataset: { menuId: id, parentId: parent, depth: '1' } };
    node.parentElement = { children: [node] };
    return node;
};

/** 블록 요소. 진짜 EventTarget 이라 리스너가 남았는지 볼 수 있다 */
class Block extends EventTarget {
    constructor(id, formElement, items) {
        super();
        this.dataset = { widget: id };
        this.formElement = formElement;
        this.sortableContainers = [{ id: `${id}-cached` }, { id: `${id}-db` }];
        this.trees = {};
        for(const name of ['edit', 'cached', 'db']) this.trees[name] = { querySelectorAll: () => (name === 'edit' ? items : []), replaceChildren() {} };
        this.classList = { add() {}, remove() {} };
    }
    querySelector(selector) {
        const tree = selector.match(/^\[data-menu-tree="(\w+)"\]$/);
        if(tree) return this.trees[tree[1]];
        if(selector === `[data-widget="${this.formElement.dataset.widget}"]`) return this.formElement;
        return { classList: { add() {}, remove() {} } };
    }
    querySelectorAll(selector) {
        return selector.includes('data-sortable') ? this.sortableContainers : [];
    }
    contains(node) { return node === this || node === this.formElement; }
    press(action, menuItem = null) {
        const event = new Event('click');
        const button = { dataset: { menuAction: action }, closest: () => menuItem };
        Object.defineProperty(event, 'target', { value: { closest: () => button } });
        this.dispatchEvent(event);
    }
}

class FormElement extends EventTarget {
    constructor(id) { super(); this.dataset = { widget: id }; this.fields = {}; }
    querySelector(selector) {
        const name = selector.match(/name="(\w+)"/)[1];
        return this.fields[name] ??= { value: '', readonly: false, classList: { toggle: (_, on) => { this.fields[name].readonly = on; } } };
    }
}

function load(ids) {
    const calls = { ajax: [], fetch: [], sortables: [], deleted: [], ready: [] };
    const widgets = {};
    ids.forEach((id) => {
        widgets[id] = { component: 'block.menu-list', form: `${id}-form`, CONTEXT: { API_URI: `/api/${id}`, API_PARAMS: [] } };
        widgets[`${id}-form`] = { component: 'block.form', owner: id };
    });
    const context = {
        console, AbortController,
        $: () => ({}),
        document: { querySelector: () => { throw new Error('document 에서 찾았다'); }, querySelectorAll: () => { throw new Error('document 에서 찾았다'); } },
        common: { WIDGETS: widgets, API_URI: '/api/screen', LOCALE: 'ko' },
        getApiAuthHeaders: () => ({}),
        fetch: (url, options) => {
            calls.fetch.push({ url, signal: options.signal });
            return Promise.resolve({ json: () => Promise.resolve({ code: 2001, data: [{ menu_id: 1 }] }) });
        },
        Sortable: class { constructor(container) { this.container = container; this.destroyed = false; calls.sortables.push(this); } destroy() { this.destroyed = true; } },
        executeAjax: (options) => calls.ajax.push(options),
        deleteData: (...args) => calls.deleted.push(args),
        showAlert: () => {},
        confirm: () => true,
        deepEqual: () => true,
        moveMessageOutOfInputGroup: () => {},
    };
    vm.runInNewContext(read('class/BuilderWidgets.js') + '\n' + read('app-page-menu-list.js')
        + '\nBuilderMenuList.prototype.createItem = () => ({});\nObject.assign(this, { BuilderWidgets });', context);
    context.BuilderWidgets.register('block.form', (element, id) => ({
        id, form: element, init() {}, prepare() {}, bindOffcanvas() {}, validate() {}, ready: (mode) => calls.ready.push([id, mode]), fetch: (key) => calls.ready.push([id, key.menu_id]), destroy() {},
    }));
    const blocks = ids.map((id, index) => new Block(id, new FormElement(`${id}-form`), [item(String(index + 1))]));
    blocks.forEach((block) => context.BuilderWidgets.mountElement(block));
    return { context, calls, blocks };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('블록이 둘이면 버튼·옆 폼·주소가 섞이지 않는다', async () => {
    const { calls, blocks: [a, b] } = load(['a', 'b']);
    await settle();
    assert.deepStrictEqual(calls.fetch.map((call) => call.url), ['/api/a', '/api/b']);

    b.press('save');
    assert.strictEqual(calls.ajax.length, 1);
    assert.strictEqual(calls.ajax[0].url, '/api/b/saveAll');
    assert.deepStrictEqual(JSON.parse(calls.ajax[0].data), [{ menu_id: '2', parent_id: '0', depth: '1', srt: 1 }]);

    a.press('edit', item('7'));
    assert.deepStrictEqual(calls.ready, [['a-form', 'update'], ['a-form', '7']]);
    b.press('delete', item('8'));
    assert.strictEqual(calls.deleted[0][0].menu_id, '8');
    assert.strictEqual(calls.deleted[0][2].API_URI, '/api/b');
});

test('버튼마다 지금과 같은 API 를 부른다', () => {
    const { calls, blocks: [a] } = load(['a']);
    for(const action of ['reset', 'cache', 'addCode', 'recalcBaseAuth', 'syncFromConfig']) a.press(action);
    assert.deepStrictEqual(calls.ajax.map((call) => `${call.method} ${call.url}`), [
        'post /api/a/reset', 'get /api/a/caching', 'post /api/a/generateMenuCode', 'post /api/a/recalcBaseAuth', 'post /api/a/syncFromConfig',
    ]);
});

test('하위 메뉴가 있는 메뉴를 열면 주소 칸을 잠그고, 아니면 푼다', () => {
    const { blocks: [a] } = load(['a']);
    const open = (record) => a.formElement.dispatchEvent(Object.assign(new Event('refreshPlugins'), { detail: { record } }));
    const locked = () => ['class', 'method'].map((name) => a.formElement.fields[name].readonly);

    open({ is_sub_menu: '1' });
    assert.deepStrictEqual(locked(), [true, true]);
    open({ is_sub_menu: '0' });
    assert.deepStrictEqual(locked(), [false, false]);
    open({ is_sub_menu: '1' });
    open(null);
    assert.deepStrictEqual(locked(), [false, false]);
});

test('다시 조회해도 끌기는 한 번만 걸고, 지우면 이벤트·조회·끌기가 모두 끊긴다', async () => {
    const { context, calls, blocks: [a, b] } = load(['a', 'b']);
    await settle();
    a.press('refresh');
    await settle();
    const of = (id) => calls.sortables.filter((sortable) => sortable.container.id.startsWith(id));
    assert.strictEqual(of('a').length, 2);

    a.formElement.querySelector('[name="class"]');
    const instance = context.BuilderWidgets.get('a');
    context.BuilderWidgets.unmount(a);
    assert.strictEqual(context.BuilderWidgets.get('a'), null);
    assert.strictEqual(context.BuilderWidgets.get('a-form'), null);
    assert.ok(of('a').every((sortable) => sortable.destroyed));
    assert.ok(of('b').every((sortable) => !sortable.destroyed));
    assert.strictEqual(calls.fetch[0].signal.aborted, true);

    const before = calls.fetch.length;
    a.press('save');
    a.press('refresh');
    a.formElement.dispatchEvent(Object.assign(new Event('refreshPlugins'), { detail: { record: { is_sub_menu: '1' } } }));
    // 저장 알림을 뒤늦게 닫는 경우
    instance.load();
    assert.strictEqual(calls.ajax.length, 0);
    assert.strictEqual(calls.fetch.length, before);
    assert.strictEqual(a.formElement.fields.class.readonly, false);

    b.press('save');
    assert.strictEqual(calls.ajax.length, 1);
});
