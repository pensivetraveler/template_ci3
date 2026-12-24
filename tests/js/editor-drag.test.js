/**
 * 시각 빌더의 끌어 놓기 (빌더-230): 놓일 자리, 끌기와 키보드의 결과가 같음, 취소하면 아무것도 남지 않음
 * 실행: npm run test:js. 창과 요소는 아래 Pane·View 가 쓰는 만큼만 흉내 낸다. 진짜 마우스와 iframe 은 브라우저에서 본다
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

class View {
    listeners = {};
    captured = null;
    innerWidth = 1000;
    innerHeight = 800;
    constructor() {
        const view = this;
        this.document = {
            hidden: false, activeElement: null, addEventListener: (type, run) => view.addEventListener(type, run), createElement: () => new Pane(),
            documentElement: { setPointerCapture: (id) => { view.captured = id; }, hasPointerCapture: (id) => view.captured === id, releasePointerCapture: () => { view.captured = null; } },
        };
    }
    addEventListener(type, run) { (this.listeners[type] ??= []).push(run); }
    fire(type, event = {}) {
        const sent = { type, target: this, pointerId: 1, pointerType: 'mouse', button: 0, buttons: 1, detail: 1, isStopped: false, preventDefault() { this.isPrevented = true; }, stopImmediatePropagation() { this.isStopped = true; }, ...event };
        (this.listeners[type] ?? []).forEach((run) => run(sent));
        return sent;
    }
}
class Pane {
    children = [];
    style = {};
    dataset = {};
    hidden = false;
    textContent = '';
    scrollTop = 0;
    constructor(box = [0, 0, 0, 0]) { this.box = box; }
    append(node) { this.children.push(node); }
    setAttribute() {}
    contains() { return false; }
    getBoundingClientRect() { const [left, top, right, bottom] = this.box; return { left, top, right, bottom }; }
}

const window = new View();
const read = (name) => fs.readFileSync(path.join(__dirname, `../../public/assets/builder/js/editor/${name}.js`), 'utf8');
const { EditorDraft, EditorTree, EditorPreview, EditorDrag } = vm.runInNewContext(`${['EditorDraft', 'EditorTree', 'EditorPreview', 'EditorDrag'].map(read).join('\n')}; ({ EditorDraft, EditorTree, EditorPreview, EditorDrag })`, {
    window, document: window.document, performance, URLSearchParams, requestAnimationFrame: () => 1, cancelAnimationFrame() {},
});
const plain = (value) => JSON.parse(JSON.stringify(value));

const SECTIONS = [{ id: 's1' }, { id: 's2' }, { id: 's3' }];
const widget = (id, section) => ({ id, component: 'block.text', ...(section && { section }), settings: { title: id } });
// b 와 d 사이에 다른 구역의 블록이 있고, a 는 구역을 적지 않았다. s3 은 비었다
const WIDGETS = [widget('a'), widget('b', 's2'), widget('c', 's1'), widget('d', 's2')];
const ROW = 20;

async function open({ sections = SECTIONS, widgets = WIDGETS } = {}) {
    const events = [];
    const draft = new EditorDraft({
        request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: plain({ seo: {}, sections, widgets }) }, errors: [] }),
        blocks: { 'block.text': { title: '글', sample: { title: '새 글' } } }, setTimer: () => 1, clearTimer() {}, onEvent: (name) => events.push(name),
    });
    await draft.open();
    events.length = 0;

    const said = [];
    const tree = Object.assign(Object.create(EditorTree.prototype), {
        draft, selection: { type: 'screen', id: '' }, focused: 0, focus() { this.focused++; }, onSelect() {}, announce: (message) => said.push(message),
        text: { place: '{section} {n}', place_only: '{n}', section: '구역{n}', section_named: '구역{n}', untitled: '', add_section: '구역', live_moved: '{name}>{place}', live_added: '{name}+{place}', limit: '한도 {n}' },
    });
    // 구조: 왼쪽 0~200. 한 줄이 20px 이고 지금의 초안을 따라 바뀐다
    const pane = new Pane([0, 0, 200, 700]);
    tree.root = Object.assign(new Pane(), { parentElement: pane, contains: () => false, getBoundingClientRect: () => ({ left: 0, right: 200, top: 0, bottom: tree.items.length * ROW }) });
    Object.defineProperty(tree.root, 'children', { get: () => tree.items.map((item, index) => Object.assign(new Pane([0, index * ROW, 200, (index + 1) * ROW]), { dataset: item })) });

    const frame = new View();
    const calls = [];
    const preview = {
        stage: new Pane([300, 0, 900, 700]), document: { defaultView: frame }, isLoading: false, layout: null, scrolled: 0,
        hold: () => calls.push('hold'), release: () => calls.push('release'), getLayout() { return this.layout; }, scrollBy(distance) { this.scrolled += distance; },
        // 반으로 줄여 보인다
        toScreen: ({ x, y }) => ({ x: 300 + x / 2, y: y / 2 }), read: (target) => target.source ?? { type: 'screen', id: '' },
    };
    const root = new Pane();
    window.listeners = {};
    const drag = new EditorDrag({ root, tree, preview, draft });

    const order = () => draft.sectionIds.map((id) => `${id}:${draft.widgetsIn(id).map((item) => item.id).join('')}`).join(' ');
    const rowOf = (id) => tree.items.findIndex((item) => item.id === id) * ROW;
    const item = (id) => ({ closest: (selector) => (selector.includes('treeitem') ? { dataset: tree.items.find((row) => row.id === id) } : null) });
    const button = (name) => ({ closest: (selector) => (selector === '[data-add]' ? { dataset: { add: name } } : null) });
    const at = (x, y) => ({ clientX: x, clientY: y });
    const press = (target, x = 50, y = 690) => window.fire('pointerdown', { target, ...at(x, y) });
    const move = (x, y) => window.fire('pointermove', at(x, y));
    const dropAt = (target, x, y) => { press(target); move(x, y); window.fire('pointerup', { ...at(x, y), buttons: 0 }); };
    const isClean = () => drag.line.hidden && drag.label.hidden && !('dragging' in root.dataset) && window.captured === null && frame.captured === null && calls.filter((name) => name === 'hold').length === calls.filter((name) => name === 'release').length;
    return { draft, tree, drag, preview, frame, root, events, said, calls, order, rowOf, item, button, press, move, dropAt, isClean };
}

/* 자리 찾기 */

test('구조: 블록은 줄의 위아래 반으로, 구역 줄에서는 그 구역의 맨 앞으로', () => {
    const rows = ['screen:', 'section:s1', 'widget:a', 'widget:b', 'section:s2'].map((name, i) => ({ type: name.split(':')[0], id: name.split(':')[1], top: i * 20, bottom: i * 20 + 20 }));
    const find = (y, isSection = false) => { const { near, side, y: line } = EditorDrag.findRowSlot(rows, y, isSection); return [near?.id ?? null, side, line]; };
    assert.deepStrictEqual([find(5), find(25), find(45), find(55), find(75), find(95), find(500)], [
        ['s1', 'inside', 40], ['s1', 'inside', 40], ['a', 'before', 40], ['a', 'after', 60], ['b', 'after', 80], ['s2', 'inside', 100], ['s2', 'inside', 100],
    ]);
    // 구역은 안의 블록까지 한 덩어리다: s1 은 20~80
    assert.deepStrictEqual([find(5, true), find(45, true), find(55, true), find(85, true), find(95, true)], [
        ['s1', 'before', 20], ['s1', 'before', 20], ['s1', 'after', 80], ['s2', 'before', 80], ['s2', 'after', 100],
    ]);
    assert.deepStrictEqual(plain(EditorDrag.findRowSlot(rows.slice(0, 1), 5, false)), { near: null, side: 'after', y: 20 });
});

test('미리보기: 위아래로 쌓인 블록은 가로 선, 나란한 블록은 세로 선', () => {
    const box = (id, section, left, top, right, bottom) => ({ id, section, left, top, right, bottom });
    const boxes = [box('a', 's1', 0, 0, 100, 40), box('b', 's1', 0, 40, 50, 80), box('c', 's1', 50, 40, 100, 90), box('d', 's2', 0, 120, 100, 160)];
    const areas = [box('s1', 's1', 0, 0, 100, 110), box('s2', 's2', 0, 110, 100, 170)];
    const find = (x, y) => { const { id, side, line } = EditorDrag.findBoxSlot(boxes, { x, y }, areas); return [id, side, line.left === line.right ? `x${line.left}` : `y${line.top}`]; };
    assert.deepStrictEqual([find(50, 10), find(50, 35), find(10, 60), find(45, 60), find(60, 60), find(95, 60)], [
        ['a', 'before', 'y0'], ['a', 'after', 'y40'], ['b', 'before', 'x0'], ['b', 'after', 'x50'], ['c', 'before', 'x50'], ['c', 'after', 'x100'],
    ]);
    // 구역의 여백에서는 더 가까운 다른 구역의 블록이 아니라 그 구역의 블록이다
    assert.deepStrictEqual([find(90, 108), find(60, 112), find(-30, 400)], [['c', 'after', 'x100'], ['d', 'before', 'y120'], ['d', 'after', 'y160']]);
    assert.strictEqual(EditorDrag.findBoxSlot([], { x: 1, y: 1 }), null);
});

test('저절로 스크롤: 끝에 가까울수록 빠르고 가운데서는 멈춘다', () => {
    const pull = (y) => Math.round(EditorDrag.getPull(y, 100, 500) * 100) / 100;
    assert.deepStrictEqual([pull(100), pull(124), pull(148), pull(300), pull(452), pull(476), pull(500), pull(900)], [-1, -0.5, 0, 0, 0, 0.5, 1, 1]);
    // 낮은 곳에서는 위아래가 겹치지 않는다
    assert.strictEqual(EditorDrag.getPull(140, 100, 180) + 0, 0);
});

/* 놓기 */

test('끌어 옮긴 초안은 키보드로 옮긴 것과 같고, 되돌리기 한 번이다', async () => {
    const byKey = await open();
    byKey.draft.moveWidgetBy('a', 1);
    const byDrag = await open();
    byDrag.dropAt(byDrag.item('a'), 50, byDrag.rowOf('c') + 15);
    assert.deepStrictEqual(plain(byDrag.draft.screen), plain(byKey.draft.screen));
    assert.strictEqual(byDrag.draft.undoList.length, 1);
    assert.deepStrictEqual([byDrag.tree.selection.id, byDrag.tree.focused, byDrag.said], ['a', 1, ['글: a>구역1 2']]);
    assert.ok(byDrag.isClean());

    // 다른 구역으로, 빈 구역으로
    byDrag.dropAt(byDrag.item('a'), 50, byDrag.rowOf('d') + 15);
    assert.strictEqual(byDrag.order(), 's1:c s2:bda s3:');
    byDrag.dropAt(byDrag.item('b'), 50, byDrag.rowOf('s3') + 10);
    assert.strictEqual(byDrag.order(), 's1:c s2:da s3:b');
    byDrag.draft.undo();
    byDrag.draft.undo();
    byDrag.draft.undo();
    assert.deepStrictEqual(plain(byDrag.draft.screen.widgets), WIDGETS);
});

test('구역을 끌면 안의 블록이 따라가고, 구역을 적지 않은 블록도 제 구역에 남는다', async () => {
    const byKey = await open();
    byKey.draft.moveSectionBy('s1', 1);
    const { draft, dropAt, item, rowOf, order } = await open();
    dropAt(item('s1'), 50, rowOf('d') + 15);
    assert.strictEqual(order(), 's2:bd s1:ac s3:');
    assert.deepStrictEqual([plain(draft.screen), draft.undoList.length], [plain(byKey.draft.screen), 1]);
    dropAt(item('s3'), 50, rowOf('s2') + 2);
    assert.strictEqual(order(), 's3: s2:bd s1:ac');
});

test('제자리에 놓으면 초안도 되돌리기도 저장도 생기지 않는다', async () => {
    const { draft, drag, events, press, move, dropAt, item, rowOf, isClean } = await open();
    // 자기 줄, 앞 블록의 뒤, 뒤 블록의 앞. d 는 배열에서 b 와 떨어져 있다
    for(const [id, y] of [['d', rowOf('d') + 5], ['d', rowOf('b') + 15], ['b', rowOf('d') + 5], ['b', rowOf('s2') + 10], ['s2', rowOf('b') + 2], ['s2', rowOf('c') + 15]]) {
        press(item(id));
        move(50, y);
        assert.strictEqual(drag.line.hidden, true, `${id} ${y}`);
        dropAt(item(id), 50, y);
    }
    // 끌기가 아니어도 같다. 배열에서 떨어진 블록이 붙으면 저장이 생긴다
    draft.moveWidget('b', 's2', 0);
    assert.deepStrictEqual([draft.undoList.length, events, plain(draft.screen.widgets)], [0, [], WIDGETS]);
    assert.ok(isClean());
});

test('넣기의 블록과 구역을 끌어 그 자리에 넣는다', async () => {
    const { draft, tree, dropAt, button, rowOf, order, said } = await open();
    dropAt(button('block.text'), 50, rowOf('b') + 15);
    const id = tree.selection.id;
    assert.strictEqual(order(), `s1:ac s2:b${id}d s3:`);
    assert.deepStrictEqual([draft.undoList.length, plain(draft.widget(id).settings), said], [1, { title: '새 글' }, ['글: 새 글+구역2 2']]);
    // 맨 앞에 구역을 넣어도 구역을 적지 않은 블록(a)이 딸려 가지 않는다
    dropAt(button('section'), 50, rowOf('s1') + 2);
    assert.strictEqual(order(), `${tree.selection.id}: s1:ac s2:b${id}d s3:`);
    draft.undo();
    assert.strictEqual(draft.widget('a').section, undefined);
});

test('구역이 없는 화면과 빈 화면', async () => {
    const flat = await open({ sections: [], widgets: [widget('a'), widget('b')] });
    flat.dropAt(flat.item('a'), 50, flat.rowOf('b') + 15);
    assert.deepStrictEqual([flat.order(), 'section' in flat.draft.widget('a')], [':ba', false]);

    const empty = await open({ sections: [], widgets: [] });
    empty.dropAt(empty.button('block.text'), 50, 10);
    assert.strictEqual(empty.draft.screen.widgets.length, 1);
    empty.dropAt(empty.button('section'), 50, 10);
    assert.strictEqual(empty.draft.widgetsIn(empty.draft.sectionIds[0]).length, 1);

    const one = await open({ sections: [{ id: 's1' }], widgets: [] });
    one.preview.layout = { sections: [], blocks: [], end: { left: 300, right: 900, top: 100, bottom: 100 } };
    one.dropAt(one.button('block.text'), 500, 400);
    assert.strictEqual(one.draft.widgetsIn('s1').length, 1);
});

test('100개가 차면 블록은 끌리지 않고 까닭을 알린다. 이어지는 click 으로도 넣지 않는다', async () => {
    const { draft, drag, press, move, button, said, item, dropAt, rowOf, isClean } = await open({ widgets: Array.from({ length: 100 }, (none, index) => widget(`w${index}`, 's1')) });
    press(button('block.text'));
    move(50, 40);
    assert.deepStrictEqual([drag.isActive, said], [false, ['한도 100']]);
    window.fire('pointerup', { buttons: 0 });
    assert.strictEqual(window.fire('click').isStopped, true);
    // 옮기기는 된다
    dropAt(item('w0'), 50, rowOf('w1') + 15);
    assert.deepStrictEqual([draft.widgetsIn('s1')[1].id, draft.screen.widgets.length], ['w0', 100]);
    assert.ok(isClean());
});

/* 누르기와 취소 */

test('조금 움직인 것은 누르기다. 끈 뒤의 click 은 한 번만 막고 키보드의 click 은 막지 않는다', async () => {
    const { drag, draft, press, move, item, dropAt } = await open();
    press(item('a'), 50, 50);
    move(54, 52);
    assert.strictEqual(drag.isActive, false);
    window.fire('pointerup', { clientX: 54, clientY: 52, buttons: 0 });
    assert.strictEqual(window.fire('click').isStopped, false);

    dropAt(item('a'), 950, 750);
    assert.strictEqual(window.fire('click', { detail: 0 }).isStopped, false);
    assert.strictEqual(window.fire('click').isStopped, true);
    assert.strictEqual(window.fire('click').isStopped, false);
    // 창 밖에서 놓으면 click 이 오지 않는다. 다음에 누를 때는 막지 않는다
    dropAt(item('a'), -50, 50);
    press(item('a'));
    assert.strictEqual(window.fire('click').isStopped, false);
    assert.strictEqual(draft.undoList.length, 0);
});

test('Esc, 창 밖, 창 전환, pointercancel, 놓친 손 떼기는 취소이고 자취가 없다', async () => {
    const cancels = {
        esc: () => window.fire('keydown', { key: 'Escape' }),
        outside: () => window.fire('pointerup', { clientX: -20, clientY: 50, buttons: 0 }),
        'between panes': () => window.fire('pointerup', { clientX: 250, clientY: 50, buttons: 0 }),
        blur: () => window.fire('blur'),
        hidden: () => { window.document.hidden = true; window.fire('visibilitychange'); window.document.hidden = false; },
        pointercancel: () => window.fire('pointercancel'),
        'lost up': () => window.fire('pointermove', { clientX: 50, clientY: 90, buttons: 0 }),
    };
    for(const [name, cancel] of Object.entries(cancels)) {
        const { drag, draft, root, events, press, move, item, rowOf, isClean } = await open();
        press(item('a'));
        move(50, rowOf('d') + 15);
        assert.deepStrictEqual([drag.isActive, drag.line.hidden, drag.label.textContent, 'dragging' in root.dataset, window.captured], [true, false, '글: a → 구역2 3', true, 1], name);
        assert.deepStrictEqual(events, [], '놓기 전에는 초안이 그대로다');
        cancel();
        assert.ok(isClean(), name);
        // 늦게 온 손 떼기로 옮겨지지 않는다
        window.fire('pointerup', { clientX: 50, clientY: rowOf('d') + 15, buttons: 0 });
        assert.deepStrictEqual([drag.isActive, draft.undoList.length], [false, 0], name);
    }
});

test('칸의 blur 와 다른 손가락은 끌기를 멈추지 않고, 끄는 동안의 단축키는 받지 않는다', async () => {
    const { drag, press, move, item } = await open();
    press(item('a'));
    move(50, 90);
    window.fire('blur', { target: {} });
    window.fire('pointercancel', { pointerId: 2 });
    window.fire('pointerup', { pointerId: 2 });
    const event = window.fire('keydown', { key: 'z', metaKey: true });
    assert.deepStrictEqual([drag.isActive, event.isStopped, event.isPrevented], [true, true, true]);
    drag.cancel();
    assert.strictEqual(window.fire('keydown', { key: 'z' }).isStopped, false);
});

test('터치·펜·오른쪽 단추·페이지 정보·읽기 전에는 끌지 않는다', async () => {
    const { drag, draft, item, move, tree } = await open();
    const attempt = (event, target = item('a')) => {
        window.fire('pointerdown', { target, clientX: 50, clientY: 50, ...event });
        move(50, 300);
        const { isActive } = drag;
        drag.cancel();
        return isActive;
    };
    assert.deepStrictEqual([{ pointerType: 'touch' }, { pointerType: 'pen' }, { button: 2 }, { ctrlKey: true }].map((event) => attempt(event)), [false, false, false, false]);
    assert.strictEqual(attempt({}, { closest: () => ({ dataset: tree.items[0] }) }), false);
    draft.isOpen = false;
    assert.strictEqual(attempt({}), false);
    draft.isOpen = true;
    assert.strictEqual(attempt({}), true);
});

/* 미리보기 */

test('미리보기에서는 고른 블록만 끌리고, 줄여 보이는 배율로 자리를 찾는다', async () => {
    const { drag, tree, preview, frame, order, isClean } = await open();
    drag.watchPreview();
    const target = (id) => ({ source: { type: 'widget', id }, closest: () => null });
    const box = (id, top) => ({ id, section: 's2', left: 300, right: 900, top, bottom: top + 100 });
    preview.layout = { sections: [], blocks: [box('b', 0), box('d', 100), box('gone', 200)], end: {} };
    const pull = (source, y = 380) => {
        frame.fire('pointerdown', { target: source, clientX: 100, clientY: 220 });
        const { isPrevented } = frame.fire('mousedown');
        // 미리보기 안의 (600, 380) 은 편집 화면의 (600, 190)
        frame.fire('pointermove', { clientX: 600, clientY: y });
        const { isActive } = drag;
        frame.fire('pointerup', { clientX: 600, clientY: y, buttons: 0 });
        return [isActive, isPrevented === true];
    };
    assert.deepStrictEqual(pull(target('b')), [false, false], '고르지 않은 블록의 글은 고를 수 있다');
    tree.selection = { type: 'widget', id: 'd' };
    assert.deepStrictEqual(pull(target('b')), [false, false], '다른 블록을 골랐다');
    tree.selection = { type: 'widget', id: 'b' };
    assert.deepStrictEqual(pull({ ...target('b'), closest: () => ({}) }), [false, false], '입력 칸');
    preview.isLoading = true;
    assert.deepStrictEqual(pull(target('b')), [false, false], '다시 읽는 중');
    preview.isLoading = false;
    assert.deepStrictEqual(pull(target('b')), [true, true]);
    assert.strictEqual(order(), 's1:ac s2:db s3:');
    pull(target('b'), 260);
    assert.strictEqual(order(), 's1:ac s2:bd s3:');
    // 60 은 편집 화면에서 30, b 의 위쪽 반이다. 배율을 빼먹으면 아래쪽 반이 된다
    tree.selection = { type: 'widget', id: 'd' };
    pull(target('d'), 60);
    assert.strictEqual(order(), 's1:ac s2:db s3:');
    assert.ok(isClean());
});

test('끄는 동안 블록이 사라지면: 끄던 것이면 취소, 이웃이면 다른 자리를 찾는다', async () => {
    const { draft, drag, preview, press, move, item, isClean } = await open();
    const box = (id, top) => ({ id, section: 's2', left: 300, right: 900, top, bottom: top + 100 });
    // 미리보기는 아직 앞의 화면이다
    preview.layout = { sections: [], blocks: [box('b', 0), box('d', 100)], end: {} };
    press(item('a'));
    move(600, 190);
    assert.deepStrictEqual(plain(drag.place), { section: 's2', index: 2 });
    draft.removeWidget('d');
    drag.check();
    assert.deepStrictEqual(plain(drag.place), { section: 's2', index: 1 });
    draft.removeWidget('a');
    drag.check();
    assert.deepStrictEqual([drag.isActive, isClean()], [false, true]);
});

test('끄는 동안에는 미리보기를 다시 읽지 않고, 끝나면 한 번 읽는다', () => {
    const sent = [];
    const preview = Object.assign(Object.create(EditorPreview.prototype), { isLoading: false, isStale: false, isHeld: false, turn: 0, info: { site: '', class: 'about', method: 'index' }, draftId: 3 });
    preview.frame = { contentDocument: null, contentWindow: { location: { replace: (url) => sent.push(url) } } };
    preview.hold();
    preview.reload();
    preview.reload();
    assert.strictEqual(sent.length, 0);
    preview.release();
    assert.deepStrictEqual([sent.length, preview.isLoading, preview.isStale], [1, true, false]);
    preview.hold();
    preview.release();
    assert.strictEqual(sent.length, 1);
});
