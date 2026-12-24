/**
 * 한 화면에 목록이 둘일 때: 블록마다 자기 화면 값(API_URI·IDENTIFIER·PAGE_*_URI)을 쓰고, 서로의 버튼에 반응하지 않는다 (빌더-158)
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');

function load(widgets) {
    const $ = () => ({});
    $.fn = { dataTable: { ext: {} } };
    const context = {
        console, $,
        Node: class {}, EventTarget: class {}, XMLHttpRequest: class {},
        document: { querySelector: () => null },
        common: { WIDGETS: widgets, API_URI: '/api/screen', API_PARAMS: { a: 1 }, IDENTIFIER: ['screen_id'], PAGE_VIEW_URI: '/screen/view', CURRENT_URI: '/screen', KEY: 7 },
    };
    context.window = context;
    vm.runInNewContext(['../../base/js/pattern.js', '../../base/js/utils.js', 'class/BuilderWidgets.js', 'app-page-list.js', 'class/BuilderList.js', 'app-page-common.js', 'app-page-utils.js'].map(read).join('\n')
        + '\nObject.assign(this, { BuilderWidgets, BuilderList, getColumnClickAction });', context);
    return context;
}

const listConfig = (more) => ({ component: 'block.list', LIST_COLUMNS: [{ field: 'name', onclick: { kind: 'view' } }], LIST_PAGING: true, ...more });
const foreign = (name) => ({ API_URI: `/api/${name}`, API_PARAMS: [], IDENTIFIER: [`${name}_id`], PAGE_VIEW_URI: `/${name}/view`, CURRENT_URI: `/${name}`, KEY: '' });
/** closest 만 있는 노드. widget 은 들어 있는 블록 id, listWidget 은 반응형 상세 모달의 표시 */
const nodeIn = (dataset) => ({ closest: () => (dataset ? { dataset } : null) });

test('CONTEXT 가 있는 블록은 자기 값을, 없는 값과 없는 블록은 common 의 지금 값을 읽는다', () => {
    const context = load({ a: listConfig({ CONTEXT: foreign('articles') }), own: listConfig({ CONTEXT: { IDENTIFIER: ['own_id'] } }), preset: listConfig(), 'a-side': { owner: 'a' } });
    const { BuilderWidgets, common } = context;

    assert.strictEqual(BuilderWidgets.context('a').API_URI, '/api/articles');
    assert.strictEqual(BuilderWidgets.context('a').KEY, '');
    assert.strictEqual(Array.isArray(BuilderWidgets.context('a').API_PARAMS), false);
    assert.strictEqual(BuilderWidgets.context('a-side'), BuilderWidgets.context('a'));
    assert.strictEqual(BuilderWidgets.context('preset'), common);
    assert.strictEqual(BuilderWidgets.contextOf(nodeIn({ widget: 'a' })).API_URI, '/api/articles');
    assert.strictEqual(BuilderWidgets.contextOf(nodeIn(null)), common);
    assert.strictEqual(BuilderWidgets.contextOf(null), common);

    // 화면 js 가 나중에 바꾼 화면 값
    common.API_URI = '/api/changed';
    common.API_PARAMS.a = 2;
    assert.strictEqual(BuilderWidgets.context('own').API_URI, '/api/changed');
    assert.strictEqual(BuilderWidgets.context('own').API_PARAMS.a, 2);
    assert.strictEqual(BuilderWidgets.context('own').IDENTIFIER[0], 'own_id');
    // 블록의 조회 조건을 바꿔도 화면 값은 그대로
    BuilderWidgets.context('a').API_PARAMS.a = 9;
    assert.strictEqual(common.API_PARAMS.a, 2);
});

function makeLists(context, ...ids) {
    return ids.map((id) => {
        const list = new context.BuilderList({}, id, context.BuilderWidgets.config(id));
        context.BuilderWidgets.instances.set(id, list);
        return list;
    });
}

test('목록이 둘이면 자기 표·모달 안의 버튼에만 반응하고, 하나면 화면 어디에 있든 반응한다', () => {
    const context = load({ a: listConfig({ view: 'a-modal', CONTEXT: foreign('articles') }), b: listConfig({ CONTEXT: foreign('companies') }) });
    const [a, b] = makeLists(context, 'a', 'b');

    for(const [dataset, owner] of [[{ widget: 'a' }, a], [{ widget: 'b' }, b], [{ listWidget: 'b' }, b], [{ widget: 'a-modal' }, a], [null, null]]) {
        assert.deepStrictEqual([a, b].filter((list) => list.owns(nodeIn(dataset))), owner ? [owner] : []);
    }
    context.BuilderWidgets.instances.delete('b');
    assert.strictEqual(a.owns(nodeIn(null)), true);
});

test('목록이 하나여도 상관없는 블록(글 본문 등) 안의 같은 클래스에는 반응하지 않는다', () => {
    const context = load({ a: listConfig({ view: 'a-modal', form: 'a-side', filter: 'f', owner: 'code' }) });
    const [a] = makeLists(context, 'a');
    assert.deepStrictEqual([{ widget: 'a' }, { widget: 'a-modal' }, { widget: 'a-side' }, { widget: 'f' }, { widget: 'code' }, { listWidget: 'a' }, null]
        .filter((dataset) => !a.owns(nodeIn(dataset))), []);
    assert.strictEqual(a.owns(nodeIn({ widget: 'view-detail' })), false);
});

test('검색 폼에서 바꾼 조회 조건은 그 폼을 쓰는 목록에만 닿는다', () => {
    const context = load({
        a: listConfig({ filter: 'f', CONTEXT: foreign('articles') }), b: listConfig({ CONTEXT: foreign('companies') }), f: { CONTEXT: foreign('articles') },
    });
    const { BuilderWidgets, common } = context;
    const change = (dataset, value) => context.onChangeTriggerAPIParams({ value, ...nodeIn(dataset) }, { target: 'partner_id' });
    change({ widget: 'f' }, '3');
    assert.deepStrictEqual(['f', 'a', 'b'].map((id) => BuilderWidgets.context(id).API_PARAMS.partner_id), ['3', '3', undefined]);
    assert.strictEqual(common.API_PARAMS.partner_id, undefined);
    // 블록 밖의 칸
    change(null, '4');
    assert.deepStrictEqual([common.API_PARAMS.partner_id, BuilderWidgets.context('b').API_PARAMS.partner_id], ['4', undefined]);
});

test('셀을 바꾸면 그 목록의 API 로, list 없이 부르면 화면의 API 로 보낸다', () => {
    const context = load({ a: listConfig({ CONTEXT: foreign('articles') }) });
    const [a] = makeLists(context, 'a');
    const calls = [];
    a.reload = () => calls.push('list');
    context.executeAjax = (option) => { calls.push(option.url); option.success({}); };
    context.showAlert = (option) => option.callback();
    context.$ = (selector) => ({ DataTable: () => ({ ajax: { reload: (...args) => calls.push([selector, ...args]) } }) });
    for(const name of ['afterSelectColumnChange', 'afterCheckboxColumnChange']) {
        calls.length = 0;
        context[name]({ articles_id: 3 }, 'open_yn', 'Y', a);
        context[name]({ screen_id: 5 }, 'open_yn', 'Y');
        assert.deepStrictEqual(calls, ['/api/articles/3', 'list', '/api/screen/5', ['.datatables-records', null, false]]);
    }
});

test('셀의 상세 주소는 그 목록의 리소스 것이다', () => {
    const context = load({ a: listConfig({ CONTEXT: foreign('articles') }), b: listConfig({ CONTEXT: foreign('companies') }) });
    const [a, b] = makeLists(context, 'a', 'b');
    const url = (column, row) => context.getColumnClickAction('x', row, column).url;

    assert.strictEqual(url(a.config.LIST_COLUMNS[0], { articles_id: 3 }), '/articles/view/3');
    assert.strictEqual(url(b.config.LIST_COLUMNS[0], { companies_id: 4 }), '/companies/view/4');
    // 목록의 컬럼이 아니면 화면 값
    assert.strictEqual(url({ field: 'name', onclick: { kind: 'view' } }, { screen_id: 5 }), '/screen/view/5');
});

test('limit 는 한 쪽의 행 수, 페이징을 끄면 앞의 그만큼만 조회한다', () => {
    const context = load({ a: listConfig({ LIST_LIMIT: 5 }), b: listConfig({ LIST_LIMIT: 5, LIST_PAGING: false }), c: listConfig() });
    const [a, b, c] = makeLists(context, 'a', 'b', 'c');
    const request = (list, length) => list.getRequestData({ draw: 1, start: 0, length, search: {}, order: [] });

    assert.strictEqual(a.getLimitOptions().pageLength, 5);
    assert.deepStrictEqual([request(b, -1).pageNo, request(b, -1).limit], [0, 5]);
    assert.strictEqual(Object.keys(c.getLimitOptions()).length, 0);
    assert.strictEqual(request(c, 10).limit, 10);
});
