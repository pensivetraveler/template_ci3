/**
 * 로그 목록 블록 (빌더-169): 로그 내용은 글자로만 그리고, 블록마다 자기 API 를 쓰고, 지우면 이벤트·타이머·요청이 남지 않는다
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');
const TEMPLATE = '<li class="x-{flag}"><b>{level}</b>{message}<p class="{display}">{location}</p></li>';

function load(widgets = {}) {
    const state = { requests: [], timers: new Set(), filters: [], ready: [] };
    const elements = {};
    const makeElement = (id) => {
        const element = { dataset: { widget: id }, handlers: [], html: {}, contains: (node) => node === element };
        element.querySelector = (selector) => (selector === '[data-log="item"]' ? { template: TEMPLATE } : null);
        return element;
    };
    Object.keys(widgets).forEach((id) => { elements[id] = makeElement(id); });

    /** 뿌리 요소에 건 위임 이벤트와 요소별 html 만 기억한다 */
    const wrap = (element, selector = '') => {
        const $ = {
            length: element ? 1 : 0,
            find: (child) => wrap(element, child),
            on(event, target, handler) { element.handlers.push({ event, target, handler }); return $; },
            off(event, target) {
                element.handlers = element.handlers.filter((item) => !(item.event.endsWith(event) && (target === undefined || item.target === target)));
                return $;
            },
            html(value) {
                if(value === undefined) return element.template;
                element.html[selector] = value;
                return $;
            },
        };
        ['val', 'addClass', 'removeClass', 'empty', 'text'].forEach((name) => { $[name] = () => $; });
        return $;
    };
    const $ = (target) => {
        if(typeof target === 'function') return state.ready.push(target);
        return wrap(target === '#log-container' ? elements.old : (target === '#log-item' ? { template: TEMPLATE } : target));
    };
    if(widgets.old) elements.old = makeElement('old');

    const context = {
        console, $,
        document: { querySelector: (selector) => elements[selector.match(/^\[data-widget="(.+)"\]$/)?.[1]] ?? null },
        setInterval: (handler) => { const timer = { handler }; state.timers.add(timer); return timer; },
        clearInterval: (timer) => state.timers.delete(timer),
        activateFilterForm: (form, callback) => state.filters.push({ form, callback }),
        getFilterData: () => ({}),
        getLocale: (text) => text,
        executeAjax: (option) => {
            const request = { ...option, aborted: false, abort() { request.aborted = true; } };
            state.requests.push(request);
            return request;
        },
        common: { WIDGETS: widgets, API_URI: '/api/screen', API_PARAMS: { a: 1 } },
    };
    vm.runInNewContext(['class/BuilderWidgets.js', 'class/CommonLogList.js', 'class/BuilderLogList.js'].map(read).join('\n')
        + '\nObject.assign(this, { BuilderWidgets, CommonLogList, BuilderLogList });', context);
    return { ...context, ...state, elements };
}

const config = (more) => ({ component: 'block.log-list', LOG_LIMIT: 10, LOG_INTERVAL: 5000, ...more });

test('공격자가 쓴 로그 내용은 글자로만 그린다', () => {
    const context = load({ a: config() });
    const list = context.BuilderWidgets.mountElement(context.elements.a);
    context.requests[0].success({ data: [{
        flag: 'danger" onmouseover="alert(1)', level: '<script>alert(1)</script>',
        message: '<img src=x onerror=alert(1)>"\'{level}$&', display: 'd-none', location: '&lt;b&gt;',
    }] });
    const html = context.elements.a.html['[data-log="list"]'];
    assert.strictEqual(html, '<li class="x-danger onmouseoveralert1"><b>&lt;script&gt;alert(1)&lt;/script&gt;</b>'
        + '&lt;img src=x onerror=alert(1)&gt;&quot;&#039;{level}$&amp;<p class="d-none">&amp;lt;b&amp;gt;</p></li>');
    assert.strictEqual(list.renderItem({}), '<li class="x-"><b></b><p class=""></p></li>');
});

test('블록마다 자기 API·쪽 크기·검색 폼을 쓴다', () => {
    const context = load({
        a: config({ filter: 'a-filter', CONTEXT: { API_URI: '/api/logs/errors', API_PARAMS: [] } }), 'a-filter': { owner: 'a' },
        b: config({ LOG_LIMIT: 50 }),
    });
    ['a', 'b'].forEach((id) => context.BuilderWidgets.mountElement(context.elements[id]));
    assert.deepStrictEqual(context.requests.map(({ url, data }) => [url, data.limit, data.a]), [['/api/logs/errors', 10, undefined], ['/api/screen', 50, 1]]);
    assert.deepStrictEqual(context.filters.map(({ form }) => form), [context.elements['a-filter']]);
});

test('지우면 이벤트·자동 갱신·요청이 남지 않는다', () => {
    const context = load({ a: config({ filter: 'a-filter' }), 'a-filter': {} });
    const { BuilderWidgets, elements, requests, timers, filters } = context;
    const list = BuilderWidgets.mountElement(elements.a);
    assert.ok(elements.a.handlers.length >= 5);
    list.startPolling();
    assert.deepStrictEqual([timers.size, requests.length], [1, 2]);

    BuilderWidgets.unmount(elements.a);
    assert.deepStrictEqual([elements.a.handlers.length, timers.size, requests[1].aborted, BuilderWidgets.instances.size], [0, 0, true, 0]);
    // 늦게 온 검색 버튼
    filters[0].callback();
    list.reload();
    assert.strictEqual(requests.length, 2);
});

test('다시 조회하면 앞의 요청을 멈추고, 늦게 온 응답은 새 화면을 덮지 않는다', () => {
    const context = load({ a: config() });
    const { requests, timers, elements } = context;
    const list = context.BuilderWidgets.mountElement(elements.a);
    const errors = [];
    list.options.onError = (xhr) => errors.push(xhr);
    const shown = () => elements.a.html['[data-log="list"]'].match(/<\/b>(.*?)<p/)[1];

    list.pageNo = 1;
    list.fetch();
    assert.deepStrictEqual(requests.map(({ aborted }) => aborted), [true, false]);
    requests[0].error({ status: 0 });
    requests[1].success({ data: [{ message: '새것' }] });
    requests[0].success({ data: [{ message: '옛것' }] });
    assert.deepStrictEqual([shown(), errors.length], ['새것', 0]);

    // 응답이 갱신 간격보다 느려도 멈추지 않고 기다린다
    list.startPolling();
    const [timer] = timers;
    timer.handler();
    assert.deepStrictEqual([requests.length, requests[2].aborted], [3, false]);
    requests[2].error({ status: 500 });
    timer.handler();
    assert.deepStrictEqual([requests.length, errors.length], [4, 1]);
});

test('new CommonLogList({...}) 를 직접 부르는 화면은 전과 같다', () => {
    const context = load({ old: {} });
    const list = new context.CommonLogList({
        root: '#log-container', apiUri: '/api/mine', apiParams: { b: 2 }, filterSelector: null,
        listSelector: '#log-list', templateSelector: '#log-item', limit: 25,
    }).init();
    assert.deepStrictEqual([context.requests[0].url, context.requests[0].data.b, context.requests[0].data.limit], ['/api/mine', 2, 25]);
    context.requests[0].success({ data: [{ message: '<b>' }] });
    assert.match(context.elements.old.html['#log-list'], /&lt;b&gt;/);
    list.destroy();
    assert.strictEqual(context.elements.old.handlers.length, 0);
});

test('select2 를 싣지 않은 화면에서도 검색 폼을 지우면 달력이 남지 않는다', () => {
    const $ = () => ({ find: () => ({ length: 0, selectpicker() {} }) });
    const context = { $, BuilderWidgets: { register() {} } };
    context.window = context;
    vm.runInNewContext(`${read('class/BuilderForm.js')}\nthis.BuilderForm = BuilderForm;`, context);
    let destroyed = 0;
    const form = { querySelectorAll: () => [{ _flatpickr: { destroy: () => { destroyed++; } } }] };
    context.BuilderForm.prototype.destroy.call({ form });
    assert.strictEqual(destroyed, 1);
});
