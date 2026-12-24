/**
 * 모달 안 블록 (빌더-161): 허용된 경로만 싣고, 깊이 한도를 지키고, 닫으면 인스턴스·이벤트·설정이 남지 않는다
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');

function load(common = {}) {
    // $(document).on/off 만 네임스페이스까지 흉내 낸다
    const handlers = [];
    const alerts = [];
    const document = {
        querySelector: () => null, querySelectorAll: () => [], addEventListener() {}, removeEventListener() {}, contains: () => true,
        activeElement: null, body: { classList: { add() {} }, style: {} },
    };
    const $ = (target) => ({
        on(event, selector, handler) { if(target === document) handlers.push({ event, handler }); return this; },
        off(event) { for(let i = handlers.length - 1; i >= 0; i--) if(handlers[i].event.endsWith(event)) handlers.splice(i, 1); return this; },
        find() { return this; }, selectpicker() { return this; }, show() { return this; }, hide() { return this; },
    });
    $.fn = { dataTable: { ext: {} } };
    const instanceOf = (element) => ({
        show() { element.fire('shown'); }, hide() { element.fire('hidden'); }, dispose() { element.disposed = true; },
    });
    const context = {
        console, $, document, URL, setTimeout,
        location: new URL('https://site.test/admin/boards'),
        Node: class {}, EventTarget: class {}, XMLHttpRequest: class {},
        bootstrap: { Modal: function (element) { return instanceOf(element); }, Offcanvas: function (element) { return instanceOf(element); } },
        showAlert: (option) => alerts.push(option.text), getLocale: (text) => text,
        common: { HOST_URI: 'https://site.test/', BASE_URI: 'https://site.test/admin', WIDGETS: [], ...common },
    };
    context.window = context;
    vm.runInNewContext(['../../base/js/pattern.js', '../../base/js/utils.js', 'class/BuilderWidgets.js', 'app-page-list.js', 'class/BuilderList.js', 'class/BuilderForm.js', 'class/BuilderView.js', 'class/BuilderFragment.js', 'class/BuilderModal.js'].map(read).join('\n')
        + '\nObject.assign(this, { BuilderWidgets, BuilderList, BuilderForm, BuilderFragment, BuilderModal });', context);
    return { ...context, handlers, alerts };
}

/** 서버 응답과 DOM 대신: 목록 하나를 넣고 이벤트를 건다 */
function fakeFragments(context) {
    const { BuilderFragment, BuilderWidgets, BuilderList, common } = context;
    BuilderFragment.load = async (source, option) => ({ main: `list-table--m${option.number}`, widgets: { [`list-table--m${option.number}`]: { component: 'block.list', CONTEXT: { IDENTIFIER: ['company_id'] } } }, option });
    BuilderFragment.insert = (parent, data) => {
        if(Array.isArray(common.WIDGETS)) common.WIDGETS = {};
        Object.assign(common.WIDGETS, data.widgets);
        const listeners = {};
        const element = {
            isConnected: true, style: {}, classList: { contains: (name) => name === data.option.layout }, data,
            fragmentWidgets: Object.keys(data.widgets),
            contains: (node) => node === element || node === element.list,
            addEventListener: (event, handler) => { (listeners[event] ??= []).push(handler); },
            fire: (event) => (listeners[`${event}.bs.${data.option.layout}`] ?? []).forEach((handler) => handler({ target: element })),
            remove: () => { element.isConnected = false; },
        };
        element.list = { closest: () => null };
        return element;
    };
    BuilderFragment.mount = (element) => {
        const list = new BuilderList(element.list, element.data.main, BuilderWidgets.config(element.data.main));
        BuilderWidgets.instances.set(list.id, list);
        ['.pick-record', '.edit-record'].forEach((selector) => list.on('click', selector, () => {}));
    };
}

test('source 는 {class}/{method}[/{id}] 뿐이다', () => {
    const { BuilderFragment } = load();
    assert.strictEqual(BuilderFragment.getUrl('companies/list'), 'https://site.test/admin/companies/fragment/list');
    assert.strictEqual(BuilderFragment.getUrl('boards/list/list-form'), 'https://site.test/admin/boards/fragment/list/list-form');
    for(const source of ['', 'companies', '../x/list', '//evil.test/a', 'https://evil.test/a', 'a/b?c=1', 'a/b/c/d', 'a/b/%2e%2e', null, {}]) {
        assert.strictEqual(BuilderFragment.getUrl(source), null, String(source));
    }
});

test('자원은 이 사이트의 public/assets 아래 js·css 만 싣는다', async () => {
    const { BuilderFragment } = load();
    const base = 'https://site.test/public/assets/';
    assert.strictEqual(BuilderFragment.getAssetPath(`${base}builder/vendor//libs/a.js?v=1`), '/public/assets/builder/vendor/libs/a.js');
    for(const url of ['https://evil.test/public/assets/a.js', '//evil.test/public/assets/a.js', `${base}../../uploads/a.js`, `${base}%2e%2e/%2e%2e/uploads/a.js`,
        `${base}..%2f..%2fuploads/a.js`, `${base}a.php`, `${base}a.js/b`, 'https://site.test/uploads/a.js', 'data:text/javascript,1//public/assets/a.js', 'javascript:1', 'http://site.test/public/assets/a.js']) {
        assert.strictEqual(BuilderFragment.getAssetPath(url), null, url);
    }

    const loaded = [];
    BuilderFragment.loadAsset = async (file) => { loaded.push(file); };
    await BuilderFragment.loadAssets([`${base}a.js`, `${base}b.css`, `${base}a.js?v=2`]);
    await BuilderFragment.loadAssets([`${base}b.css`]);
    assert.deepStrictEqual(loaded, ['/public/assets/a.js', '/public/assets/b.css']);
    await assert.rejects(BuilderFragment.loadAssets([`${base}c.js`, 'https://evil.test/x.js']), /not allowed/);
    assert.ok(!loaded.some((file) => file.includes('x.js')));
});

test('여러 번 열고 닫아도 인스턴스·이벤트·설정이 남지 않는다', async () => {
    const context = load();
    fakeFragments(context);
    const { BuilderModal, BuilderWidgets, handlers, common } = context;
    const ids = new Set();
    for(let i = 0; i < 5; i++) {
        const result = BuilderModal.open({ source: 'companies/list', mode: 'pick', text: 'company_name' });
        await new Promise(setImmediate);
        assert.strictEqual(BuilderModal.stack.length, 1);
        assert.strictEqual(handlers.length, 2);
        const [id, list] = [...BuilderWidgets.instances][0];
        ids.add(id);

        BuilderModal.pick(list, { company_id: 7, company_name: '가나' });
        assert.deepStrictEqual({ ...await result }, { id: 7, text: '가나' });
        assert.deepStrictEqual([BuilderModal.stack.length, handlers.length, BuilderWidgets.instances.size, Object.keys(common.WIDGETS).length], [0, 0, 0, 0]);
    }
    assert.strictEqual(ids.size, 5, '번호를 다시 쓰지 않는다');
});

test('깊이 한도를 넘으면 열지 않고, 아래 것을 닫으면 위의 것도 닫힌다', async () => {
    const context = load({ MODAL_MAX_DEPTH: 2 });
    fakeFragments(context);
    const { BuilderModal, alerts } = context;
    const first = BuilderModal.open({ source: 'a/list', mode: 'manage' });
    // 두 번 눌러도 하나
    assert.strictEqual(await BuilderModal.open({ source: 'a/list' }), null);
    await new Promise(setImmediate);
    const second = BuilderModal.open({ source: 'b/list', mode: 'pick', layout: 'offcanvas' });
    await new Promise(setImmediate);
    assert.strictEqual(BuilderModal.stack.length, 2);
    assert.strictEqual(await BuilderModal.open({ source: 'c/list' }), null);
    assert.deepStrictEqual(alerts, ['Too many windows are open']);

    BuilderModal.markChanged(BuilderModal.stack[0].element.list);
    BuilderModal.close(BuilderModal.stack[0]);
    assert.strictEqual(await second, null);
    assert.deepStrictEqual({ ...await first }, { changed: true });
    assert.strictEqual(BuilderModal.stack.length, 0);
});

test('받지 못하면 문구를 알리고 null, 다음 열기를 막지 않는다', async () => {
    const context = load();
    context.BuilderFragment.load = async () => { throw new Error('Not Authorized'); };
    assert.strictEqual(await context.BuilderModal.open({ source: 'a/list' }), null);
    assert.strictEqual(await context.BuilderModal.open({ source: 'a/list' }), null);
    assert.deepStrictEqual(context.alerts, ['Not Authorized', 'Not Authorized']);
});
