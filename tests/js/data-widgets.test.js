/**
 * 달력·차트 블록 (빌더-171)·통계 카드(빌더-181): 보이는 기간만 묻고, 서버 값은 글자로만 들어가고, 지우면 인스턴스·요청이 남지 않는다
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');
const escapeHtml = read('app-page-utils.js').match(/function escapeHtml[\s\S]*?\n\}/)[0];
const ATTACK = '<img src=x onerror=alert(1)>"\'';

function load(widgets) {
    const state = { requests: [], calendars: [], charts: [], modals: [] };
    const elements = {};
    const makeNode = (tag = 'div') => ({
        tag, children: [], textContent: '', hidden: null,
        classList: { toggle(name, on) { this.hidden = on; } },
        append(node) { this.children.push(node); },
        replaceChildren(...nodes) { this.children = nodes; },
    });
    Object.keys(widgets).forEach((id) => {
        const parts = {};
        const element = { dataset: { widget: id }, parts, contains: (node) => node === element };
        element.querySelector = (selector) => {
            const name = selector.match(/^\[data-(?:calendar|chart|stat)="(.+)"\]$/)[1];
            return (parts[name] ??= makeNode());
        };
        elements[id] = element;
    });
    class Library {
        constructor(element, options) { Object.assign(this, { element, options, destroyed: 0, refetched: 0 }); }
        render() { this.rendered = true; }
        refetchEvents() { this.refetched++; }
        destroy() { this.destroyed++; }
    }
    const theme = { bodyColor: '#111111', cardColor: '#ffffff', borderColor: '#dddddd' };
    const context = {
        console, $: () => {}, window: { config: { colors: theme, colors_dark: theme } },
        document: { documentElement: { lang: 'ko' }, createElement: makeNode, querySelector: (selector) => elements[selector.match(/"(.+)"/)[1]] ?? null },
        getLocale: (text) => text,
        getAjaxErrorMessage: (jqXHR) => jqXHR.responseJSON.msg,
        executeAjax: (option) => {
            const request = { ...option, aborted: false, abort() { request.aborted = true; option.error({ responseJSON: { msg: 'abort' } }); } };
            state.requests.push(request);
            return request;
        },
        Calendar: class extends Library { constructor(...args) { super(...args); state.calendars.push(this); } },
        ApexCharts: class extends Library { constructor(...args) { super(...args); state.charts.push(this); } },
        dayGridPlugin: 'dayGrid', listPlugin: 'list',
        BuilderModal: { open: async (option) => { state.modals.push(option); return { changed: option.key === 'changed' }; } },
        common: { WIDGETS: widgets, LOCALE: {} },
    };
    vm.runInNewContext([escapeHtml, ...['BuilderWidgets', 'BuilderCalendar', 'BuilderChart', 'BuilderStat'].map((name) => read(`class/${name}.js`))].join('\n')
        + '\nObject.assign(this, { BuilderWidgets, BuilderChart });', context);
    Object.values(elements).forEach((element) => context.BuilderWidgets.mountElement(element));
    return { ...context, ...state, elements };
}
/** vm 안에서 만든 값의 원형을 맞춘다 */
const plain = (value) => JSON.parse(JSON.stringify(value));

const calendar = (more) => ({ component: 'block.calendar', DATA_URI: '/api/items/widgetData', SOURCE: 'a/b/c', CALENDAR_VIEW: 'month', ...more });
const chart = (more) => ({ component: 'block.chart', DATA_URI: '/api/items/widgetData', SOURCE: 'a/b/d', CHART_TYPE: 'bar', CHART_AGGREGATE: 'count', CHART_UNIT: '', ...more });
const stat = () => ({ component: 'block.stat', DATA_URI: '/api/items/widgetData', SOURCE: 'a/b/s' });
const range = (month) => ({ start: new Date(2026, month, 1), end: new Date(2026, month + 1, 1) });
const event = (more) => ({ key: 5, title: 'a', start: '2026-01-01', end: null, allDay: true, color: 'info', ...more });
const nothing = () => {};

test('달력은 보이는 기간과 블록 이름만 보낸다', () => {
    const { calendars, requests } = load({ a: calendar() });
    assert.strictEqual(requests.length, 0);
    calendars[0].options.events(range(0), nothing, nothing);
    assert.strictEqual(requests[0].url, '/api/items/widgetData');
    assert.deepStrictEqual(plain(requests[0].data), { source: 'a/b/c', start: '2026-01-01', end: '2026-02-01' });
    assert.strictEqual(calendars[0].options.editable, false);
    assert.strictEqual(calendars[0].options.selectable, false);
});

test('일정의 색은 정해진 이름만 클래스가 되고 제목은 글자로 넘긴다', () => {
    const { calendars, requests, elements } = load({ a: calendar() });
    let events;
    calendars[0].options.events(range(0), (list) => { events = list; }, nothing);
    requests[0].success({ data: [{ events: [event({ title: ATTACK, color: 'x" onclick="y' }), event()], truncated: true }] });
    assert.deepStrictEqual(plain(events.map(({ title, classNames, extendedProps }) => [title, classNames, extendedProps])), [
        [ATTACK, ['fc-event-primary'], { key: 5 }], ['a', ['fc-event-info'], { key: 5 }],
    ]);
    // HTML 을 직접 만드는 옵션을 쓰지 않는다
    Object.keys(calendars[0].options).forEach((name) => assert.doesNotMatch(name, /Content$|DidMount$/));
    assert.strictEqual(elements.a.parts.message.textContent, 'Too many items to display');
});

test('다른 달로 넘어간 뒤 늦게 온 응답은 버리고, 오류는 달력에 알린다', () => {
    const { calendars, requests, elements } = load({ a: calendar() });
    const got = [];
    const ask = (month) => calendars[0].options.events(range(month), () => got.push(month), (error) => got.push(error.message));
    ask(0);
    ask(1);
    assert.strictEqual(requests[0].aborted, true);
    requests[0].success({ data: [{ events: [], truncated: false }] });
    requests[1].error({ responseJSON: { msg: 'Permission Denied' } });
    assert.deepStrictEqual(got, ['Permission Denied']);
    assert.strictEqual(elements.a.parts.message.textContent, 'Permission Denied');
});

test('일정을 누르면 상세를 모달로 띄우고, 바뀌었으면 다시 부른다', async () => {
    const { calendars, modals } = load({ a: calendar({ STACK: { view: 'a/b/c-modal' } }), b: calendar() });
    assert.strictEqual('eventClick' in calendars[1].options, false);
    let prevented = 0;
    for(const key of [5, 'changed']) {
        calendars[0].options.eventClick({ event: { extendedProps: { key } }, jsEvent: { preventDefault: () => prevented++ } });
        await new Promise(setImmediate);
    }
    assert.deepStrictEqual(plain(modals), [{ source: 'a/b/c-modal', key: 5 }, { source: 'a/b/c-modal', key: 'changed' }]);
    assert.deepStrictEqual([prevented, calendars[0].refetched], [2, 1]);
});

test('ApexCharts 가 HTML 로 넣는 글자만 이스케이프한다', () => {
    const { requests, charts, elements, BuilderChart } = load({ a: chart(), b: chart({ CHART_TYPE: 'donut' }) });
    assert.deepStrictEqual(plain(requests[0].data), { source: 'a/b/d' });
    const data = { data: [{ points: [{ label: ATTACK, value: 3 }, { label: 'b', value: 1 }], others: 2, truncated: true }] };
    requests.forEach((request) => request.success(data));

    const safe = '&lt;img src=x onerror=alert(1)&gt;&quot;&#39;';
    const [bar, donut] = charts.map(({ options }) => options);
    assert.strictEqual(bar.tooltip.x.formatter(ATTACK, { dataPointIndex: 0 }), safe);
    assert.strictEqual(bar.tooltip.x.formatter(ATTACK), safe);
    assert.strictEqual(bar.xaxis.categories[0], ATTACK);
    assert.strictEqual(donut.legend.formatter(ATTACK, { seriesIndex: 0 }), `${safe} 3`);
    assert.strictEqual(donut.tooltip.y.title.formatter(ATTACK), safe);
    assert.deepStrictEqual(plain(donut.series), [3, 1, 2]);
    assert.deepStrictEqual(plain(donut.colors), [...BuilderChart.palette.light.slice(0, 2), BuilderChart.palette.others]);
    // 낭독기용 표는 글자로
    assert.deepStrictEqual(elements.a.parts.table.children.map(({ children }) => children.map(({ textContent }) => textContent)), [['Item', 'Count'], [ATTACK, '3'], ['b', '1'], ['Others', '2']]);
});

test('값이 없으면 그리지 않고, 다시 부르면 앞의 차트를 지운다', () => {
    const { BuilderWidgets, requests, charts, elements } = load({ a: chart() });
    const answer = (points) => requests.at(-1).success({ data: [{ points, others: null, truncated: false }] });
    answer([{ label: 'a', value: 1 }]);
    BuilderWidgets.get('a').reload();
    answer([{ label: 'a', value: 0 }, { label: 'b', value: null }]);
    assert.deepStrictEqual([charts.length, charts[0].destroyed, elements.a.parts.message.textContent, elements.a.parts.table.children.length], [1, 1, 'No data to display', 0]);
});

test('지우면 인스턴스를 없애고 늦게 온 응답을 그리지 않는다', () => {
    const { BuilderWidgets, calendars, charts, requests, elements } = load({ a: calendar(), b: chart() });
    const got = [];
    calendars[0].options.events(range(0), () => got.push('success'), () => got.push('failure'));
    const [chartRequest, calendarRequest] = requests;
    const [first, second] = [BuilderWidgets.get('a'), BuilderWidgets.get('b')];
    chartRequest.success({ data: [{ points: [{ label: 'a', value: 1 }], others: null }] });

    BuilderWidgets.unmount(elements.a);
    BuilderWidgets.unmount(elements.b);
    assert.deepStrictEqual([calendars[0].destroyed, charts[0].destroyed, calendarRequest.aborted, BuilderWidgets.instances.size], [1, 1, true, 0]);
    calendarRequest.success({ data: [{ events: [event()], truncated: true }] });
    chartRequest.success({ data: [{ points: [{ label: 'a', value: 1 }], others: null }] });
    first.reload();
    second.reload();
    assert.deepStrictEqual([got, charts.length, requests.length, calendars[0].refetched], [[], 1, 2, 0]);
});

test('통계 카드는 블록 이름만 보내고, 값 없음과 오류를 0 과 구별한다', () => {
    const { BuilderWidgets, requests, elements } = load({ a: stat() });
    const shown = () => [elements.a.parts.value.textContent, elements.a.parts.message.textContent, elements.a.parts.message.classList.hidden];
    assert.deepStrictEqual(plain(requests[0].data), { source: 'a/b/s' });

    const answers = [[0, '0'], [1234.567, Number(1234.57).toLocaleString()], [null, '-']];
    answers.forEach(([number, text]) => {
        requests.at(-1).success({ data: [{ value: number }] });
        assert.deepStrictEqual(shown(), [text, '', true]);
        BuilderWidgets.get('a').reload();
    });
    requests.at(-1).error({ responseJSON: { msg: ATTACK } });
    assert.deepStrictEqual(shown(), ['-', ATTACK, false]);
});

test('통계 카드를 지우거나 다시 부르면 앞의 응답을 버린다', () => {
    const { BuilderWidgets, requests, elements } = load({ a: stat() });
    const instance = BuilderWidgets.get('a');
    instance.reload();
    assert.strictEqual(requests[0].aborted, true);
    requests[0].success({ data: [{ value: 1 }] });
    BuilderWidgets.unmount(elements.a);
    requests[1].success({ data: [{ value: 2 }] });
    instance.reload();
    assert.deepStrictEqual([elements.a.parts, requests[1].aborted, requests.length], [{}, true, 2]);
});
