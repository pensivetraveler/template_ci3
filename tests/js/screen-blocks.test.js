/**
 * 블록을 만들고 여는 흐름 (빌더-188, v4.0 감사): 틀 없는 fragment, 실패한 블록, 상세의 막, 저장 중에 닫은 모달, 폼마다 자기 버튼
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets', file), 'utf8');

function run(files, exports, more) {
    const errors = [];
    const context = {
        console: { log() {}, warn() {}, error: (...args) => errors.push(args[0]) },
        $: () => ({ find: () => ({ length: 0, selectpicker() {}, on() {} }), on() {}, off() {} }),
        document: { querySelector: () => null },
        common: { WIDGETS: {}, API_URI: '/api/screen', CURRENT_URI: '/screen', IDENTIFIER: ['screen_id'] },
        ...more,
    };
    context.window = context;
    vm.runInNewContext(`${files.map(read).join('\n')}\nObject.assign(this, { ${exports} });`, context);
    return Object.assign(context, { errors });
}

const CLASSES = ['Widgets', 'Form', 'View', 'Fragment', 'Modal'].map((name) => `builder/js/class/Builder${name}.js`);
const load = (more) => run(CLASSES, 'BuilderWidgets, BuilderForm, BuilderView, BuilderFragment, BuilderModal', { bindFormEvents() {}, ...more });

/** 블록 요소. children 은 안의 블록 */
const block = (id, children = []) => ({
    dataset: { widget: id }, matches: (selector) => selector === '[data-widget]', querySelectorAll: () => children, contains: (node) => node === undefined || children.includes(node),
});

test('틀 없는 fragment 의 뿌리가 블록이면 그것도 만들고 연다', () => {
    const { BuilderWidgets, BuilderFragment, common } = load();
    const made = [];
    BuilderWidgets.register('block.x', (element, id) => ({ element, init: () => made.push(`init ${id}`) }));
    Object.assign(common.WIDGETS, { root: { component: 'block.x' }, child: { component: 'block.x' } });
    BuilderWidgets.open = (id) => made.push(`open ${id}`);
    BuilderFragment.mount(block('root', [block('child')]));
    assert.deepStrictEqual(made, ['init root', 'init child', 'open root', 'open child']);
});

test('폼이 뿌리인 fragment 도 바꾼 칸을 표시한다', () => {
    const handlers = {};
    const node = { type: 'text', attributes: {}, addEventListener: (type, handler) => { handlers[type] = handler; }, setAttribute(name, value) { node.attributes[name] = value; } };
    const form = { matches: () => true, querySelectorAll: (selector) => (selector === 'input, textarea, select' ? [node] : []) };
    const { bindFormEvents } = run(['builder/js/app-page-form-event.js'], 'bindFormEvents', { BuilderForm: { of: () => ({ lifecycle: { refreshPlugins: true } }) } });
    bindFormEvents(form);
    handlers.change();
    assert.strictEqual(node.attributes['data-input-changed'], 'true');
});

test('블록 하나가 실패해도 나머지는 만들고, 실패한 것은 정리한다', () => {
    const context = load();
    const { BuilderWidgets, BuilderFragment, common } = context;
    const log = [];
    BuilderWidgets.register('block.bad', (element) => ({ element, init() { throw new Error('x'); }, destroy: () => log.push('destroy') }));
    BuilderWidgets.register('block.good', (element) => ({ element, init: () => log.push('good') }));
    Object.assign(common.WIDGETS, { bad: { component: 'block.bad' }, good: { component: 'block.good' } });
    const root = { querySelectorAll: () => [block('bad'), block('good')] };

    BuilderWidgets.mount(root);
    assert.deepStrictEqual([log, [...BuilderWidgets.instances.keys()], context.errors], [['destroy', 'good'], ['good'], ['bad :']]);
    // fragment 를 띄운 쪽은 실패를 안다 (모달은 알리고 닫는다)
    assert.throws(() => BuilderFragment.mount(root), /failed to mount bad/);
});

test('상세의 막은 불러온 뒤에, 받지 못하거나 그리다 실패해도 걷는다', () => {
    for(const [data, expected] of [[{ id: 1 }, { id: 1 }], [null, null], [{ fail: true }, 'throws']]) {
        const hidden = [];
        const { BuilderView, BuilderWidgets } = load({ getData: () => data, document: { body: { setAttribute() {} } } });
        const element = { querySelector: (selector) => (selector === '.view-loader' ? { classList: { add: (name) => hidden.push(name) } } : null) };
        const view = new BuilderView(element, 'v', BuilderWidgets.config('v'));
        view.render = () => { if(data.fail) throw new Error('x'); };
        if(expected === 'throws') assert.throws(() => view.load(1));
        else assert.deepStrictEqual(view.load(1), expected);
        assert.deepStrictEqual(hidden, ['d-none']);
    }
});

test('다른 모달로 여는 상세도 그 목록의 화면 값을 쓴다', () => {
    const modal = { dataset: {}, querySelectorAll: () => [], querySelector: () => null };
    const $ = () => ({});
    $.fn = { dataTable: { ext: {} } };
    const keys = [];
    const context = run([...CLASSES.slice(0, 3), 'base/js/pattern.js', 'base/js/utils.js', 'builder/js/app-page-list.js', 'builder/js/class/BuilderList.js'], 'BuilderWidgets, BuilderList', {
        $, Node: class {}, EventTarget: class {}, XMLHttpRequest: class {}, document: { getElementById: () => modal, body: { setAttribute() {} } }, bootstrap: { Modal: { getOrCreateInstance: () => ({ show() {} }) } },
        getData: (key, params, own) => { keys.push([{ ...key }, own.API_URI]); return {}; },
    });
    context.common.WIDGETS.a = { component: 'block.list', CONTEXT: { API_URI: '/api/articles', IDENTIFIER: ['article_id'] } };
    new context.BuilderList({}, 'a', context.BuilderWidgets.config('a')).openView(3, 'my-modal');
    assert.deepStrictEqual(keys, [[{ article_id: 3 }, '/api/articles']]);
});

test('상세의 파일 링크는 그 상세의 화면 주소로 받는다', () => {
    const { BuilderView, renderViewValue, ...context } = run(['base/js/pattern.js', 'base/js/utils.js', ...CLASSES.slice(0, 3), 'builder/js/app-page-view.js'], 'BuilderWidgets, BuilderView, renderViewValue', {
        Node: class {}, EventTarget: class {}, XMLHttpRequest: class {}, CSS: { escape: (value) => value },
        document: { createElement: () => ({ append(...nodes) { this.children = nodes; } }) },
    });
    const uploads = { replaceChildren(node) { this.link = node.children[0].children[0].href; }, classList: { remove() {} }, closest: () => null };
    const view = new BuilderView({ querySelector: () => uploads }, 'my-modal', { VIEW_COLUMNS: [{ field: 'uploads' }] });
    view.context = { CURRENT_URI: '/articles' };
    view.render({ uploads: [{ file_id: 4 }] });
    assert.strictEqual(uploads.link, '/articles/downloader/4');
    // 화면별 js 가 직접 부르면 요소가 든 블록의 값
    renderViewValue(uploads, {}, [{ file_id: 4 }]);
    assert.strictEqual(uploads.link, `${context.common.CURRENT_URI}/downloader/4`);
});

/** 폼 모달 하나를 띄우고 저장을 누른 상태 */
function openFormModal() {
    const alerts = [];
    const moves = [];
    // 성공·실패 콜백은 jqXHR 의 done 보다 먼저 불린다
    const request = {
        callbacks: { done: [], always: [] }, state: null,
        done(handler) { if(this.state === 'done') handler(); else if(!this.state) this.callbacks.done.push(handler); return this; },
        always(handler) { if(this.state) handler(); else this.callbacks.always.push(handler); return this; },
        settle(state, ...args) {
            this.state = state;
            this.options[state === 'done' ? 'success' : 'error'](...args);
            if(state === 'done') this.callbacks.done.forEach((handler) => handler());
            this.callbacks.always.forEach((handler) => handler());
        },
    };
    const context = load({
        submitAjax: (form, options) => { request.options = options; return request; },
        showAlert: (option) => alerts.push(option), getLocale: (text) => text, getAjaxErrorMessage: () => '실패', updateFormLifeCycle() {},
        reload: () => moves.push('reload'), redirect: () => moves.push('redirect'),
        document: { querySelectorAll: () => [], addEventListener() {}, removeEventListener() {}, querySelector: () => null },
    });
    const { BuilderModal, BuilderWidgets, BuilderForm, common } = context;
    common.WIDGETS.f = { component: 'block.form' };
    const form = { dataset: { widget: 'f' }, _mode: { value: 'create' }, querySelectorAll: () => [] };
    context.formModeName = (mode) => mode;
    const instance = BuilderWidgets.mountElement(form);
    assert.ok(instance instanceof BuilderForm);
    instance.prepare = instance.ready = instance.refresh = () => {};
    instance.validate = ({ onValid }) => { instance.submit = onValid; };
    context.$ = Object.assign(() => ({ find: () => ({ length: 0, addClass() {}, selectpicker() {} }) }));

    const entry = { mode: 'manage', main: 'f', changed: false, element: { contains: (node) => node === form, remove() {} }, instance: { dispose() {}, hide: () => BuilderModal.finish(entry) } };
    let result;
    entry.resolve = (value) => { result = { ...value }; };
    BuilderModal.stack.push(entry);
    BuilderModal.connect(entry);
    instance.openPage('create');
    instance.submit();
    return { BuilderModal, request, alerts, moves, result: () => result };
}

test('저장 중에 닫은 모달 폼은 화면을 옮기지 않고, 저장이 끝난 뒤에 바뀌었다고 알린다. 실패만 알림창을 띄운다', () => {
    for(const [state, args, changed] of [['done', [{ data: [{ redirect_to: '/x' }] }], true], ['fail', [{ status: 422, responseJSON: { errors: [{ param: 'a', msg: 'A 오류' }, { param: 'b', msg: 'B 오류' }] } }], false]]) {
        const { BuilderModal, request, alerts, moves, result } = openFormModal();
        BuilderModal.close();
        assert.strictEqual(result(), undefined, '저장이 끝나기 전에는 알리지 않는다');
        request.settle(state, ...args);
        alerts.forEach((alert) => alert.callback?.());
        assert.deepStrictEqual([alerts.length, moves, result()], [changed ? 0 : 1, [], { changed }]);
        if(!changed) assert.strictEqual(alerts[0].text, 'A 오류\nB 오류');
    }
});

test('열린 채로 저장이 끝나면 알림 뒤에 닫고, 저장하지 않고 닫으면 바로 알린다', () => {
    const { request, alerts, moves, result } = openFormModal();
    request.settle('done', { data: [{}] });
    alerts[0].callback();
    assert.deepStrictEqual([alerts.length, moves, result()], [1, [], { changed: true }]);
});

test('중복확인 버튼은 그 칸의 폼에서 찾고, select2 는 고른 칸에 표시한다', () => {
    const bound = {};
    const $ = () => ({ find: () => ({ on(type, handler) { bound[type] = handler; } }) });
    const { bindFormEvents } = run(['builder/js/app-page-form-event.js'], 'bindFormEvents', {
        $, dashed: (text) => text.replace('_', '-'), document: { querySelectorAll: () => [], querySelector: () => { throw new Error('문서 전체에서 찾음'); } },
    });
    bindFormEvents();

    const removed = [];
    const button = { removeAttribute: (name) => removed.push(name) };
    const form = { querySelector: (selector) => (selector === '[data-rel-field="id"].btn-dup-check' ? button : null) };
    bound.input.call({ name: 'id', value: 'a', dataset: { btnType: 'dup_check' }, closest: () => form, hasAttribute: () => false });
    assert.deepStrictEqual(removed, ['disabled']);

    const marks = [];
    const target = { id: 'f-group[0]', setAttribute: (...args) => marks.push(args) };
    bound['select2:select']({ target });
    bound['select2:unselect']({ target });
    assert.deepStrictEqual(marks, [['data-input-changed', true], ['data-input-changed', false]]);
});

test('파일 받기는 그 블록의 화면 주소로, 빌더 스크립트가 없는 화면에서는 화면 값으로', () => {
    const el = { dataset: { downloadId: '7' } };
    for(const [name, widgets, expected] of [['있음', { contextOf: (node) => ({ node }) }, { node: el }], ['없음', undefined, undefined]]) {
        const calls = [];
        const { pageActions } = run(['base/js/actions.js'], '', {
            document: { addEventListener() {} }, downloadFile: (...args) => calls.push(args), ...(widgets && { BuilderWidgets: widgets }),
        });
        pageActions['download-file'](el);
        assert.deepStrictEqual(calls.map(([id, context]) => [id, context]), [[7, expected]], name);
    }
});
