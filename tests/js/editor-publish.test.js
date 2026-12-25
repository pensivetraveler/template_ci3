/**
 * 시각 빌더의 고객사 단계 (빌더-290): 바꿀 수 있는 칸만 보이기, 게시 번호, 게시와 되돌리기, 잠기는 경우
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { Node, document, load, plain } = require('./support/editor-dom');

const { Draft, Tree, Panel, makeActions } = load('EditorDraft', 'EditorTree', 'EditorList', 'EditorLink', 'EditorPanel', 'EditorPublish');

const TEXT = new Proxy({ groups: { content: '내용' }, advanced: '고급' }, { get: (target, name) => target[name] ?? `<${String(name)}>` });
const BLOCKS = {
    'block.text': { title: '글', props: { align: { type: 'string', enum: ['start', 'end'] }, title: { type: 'lang' } }, labels: {}, controls: { groups: { content: ['title', 'src'], link: ['url'] } } },
    'block.data': { title: '자료', props: {}, labels: {}, controls: null },
    'block.repeat': { title: '카드', props: { items: { type: 'list', items: { type: 'object', props: { title: { type: 'lang', required: true } } } }, columns: { type: 'int', enum: [1, 2] } }, labels: {}, controls: { groups: { content: ['items'], style: ['columns'] } } },
};
const SCREEN = { seo: {}, sections: [], widgets: [{ id: 'a', component: 'block.text', settings: { title: '글' } }, { id: 'b', component: 'block.data', settings: { resource: 'x' } }] };

async function open(data = {}, answers = []) {
    const sent = [];
    const events = [];
    const info = { draft_id: null, row_version: 0, base_hash: 'h', file_hash: 'h', published_id: 5, screen: SCREEN, warnings: [], ...data };
    const request = async (method, body) => {
        if(method === 'GET') return { status: 200, data: plain(info), errors: [] };
        sent.push([method, plain(body)]);
        return answers.shift() ?? { status: 200, data: { ...plain(info), draft_id: 3, row_version: sent.length, screen: plain(body.screen) }, errors: [] };
    };
    const draft = new Draft({ request, blocks: BLOCKS, setTimer: () => 1, clearTimer() {}, onEvent: (name) => events.push(name) });
    await draft.open();
    return { draft, sent, events, request };
}

test('바꿀 수 있는 칸만 보인다. 자리와 화면 정보의 칸은 없다', async () => {
    const { draft } = await open();
    const root = Object.assign(new Node('div'), { isRoot: true });
    const panel = new Panel({ root, title: new Node('h2'), draft, fields: { seo: {}, section: {} }, text: TEXT, getName: () => '블록', announce() {} });
    panel.show({ type: 'widget', id: 'a' });
    assert.deepEqual(plain(panel.fields.map((field) => field.name)), ['title', 'align']);
    for(const selection of [{ type: 'widget', id: 'b' }, { type: 'screen', id: '' }]) {
        panel.show(selection);
        assert.equal(panel.fields.length, 0, selection.type);
    }
});

test('고칠 수 없는 블록은 까닭만 보이고, 자료로 채우는 카드는 모양만 고친다', async () => {
    const widgets = ['lock', 'no_id', 'ok', 'constructor', 'data'].map((id) => ({ id, component: 'block.repeat', settings: id === 'data' ? { resource: 'articles' } : { items: [{ title: '카드' }], ...(id === 'ok' ? { resource: '' } : {}) } }));
    const { draft } = await open({ screen: { ...SCREEN, widgets }, closed: { lock: 'lock', no_id: 'no_id' } });
    const root = Object.assign(new Node('div'), { isRoot: true });
    const panel = new Panel({ root, title: new Node('h2'), draft, fields: { seo: {}, section: {} }, text: TEXT, getName: () => '블록', announce() {} });
    const show = (id) => {
        panel.show({ type: 'widget', id });
        return [plain(panel.fields.map((field) => field.name)), root.children[0].textContent];
    };
    assert.deepEqual(show('lock'), [[], '<closed_lock>']);
    assert.deepEqual(show('no_id'), [[], '<closed_no_id>']);
    assert.deepEqual(show('ok')[0], ['items', 'columns']);
    assert.deepEqual(show('constructor')[0], ['items', 'columns']);
    assert.deepEqual(show('data'), [['columns'], '<cards_from_data>']);
    assert.equal(panel.explain({ message: 'required key is missing' }, { schema: { url_ref: 'link' } }), '<error_empty>');
    assert.equal(panel.explain({ message: 'x' }, { schema: { url_ref: 'link' } }), '<error_link>');
});

test('좁은 창에서는 목록을 누르면 내용으로 간다', () => {
    const root = new Node('ul');
    const seen = [];
    const tree = new Tree({ root, draft: {}, text: TEXT, announce() {}, onSelect: () => seen.push('select'), onEnter: () => seen.push('enter') });
    tree.focus = () => {};
    const target = { closest: () => ({ dataset: { type: 'widget', id: 'a' } }) };
    root.fire('click', { target });
    document.isNarrow = true;
    root.fire('click', { target });
    root.fire('click', { target: { closest: () => null } });
    document.isNarrow = false;
    assert.deepEqual(seen, ['select', 'select', 'enter']);
});

test('블록을 옮기거나 지우는 키를 눌러도 바뀌지 않는다', async () => {
    const { draft } = await open();
    const tree = Object.assign(Object.create(Tree.prototype), { draft, selection: { type: 'widget', id: 'a' } });
    tree.addTools();
    tree.showTools();
    tree.move(1);
    tree.remove();
    tree.duplicate();
    assert.deepEqual(plain(draft.screen), SCREEN);
});

test('저장과 게시에 지금 게시의 번호를 함께 보낸다', async () => {
    const { draft, sent, request } = await open({}, []);
    draft.setSetting('a', 'title', '고침');
    await draft.save();
    assert.deepEqual([sent[0][0], sent[0][1].published_id, sent[0][1].draft_id], ['PUT', 5, null]);

    const send = async (method, body) => {
        sent.push([method, plain(body)]);
        return { status: 201, data: { draft_id: null, row_version: 0, base_hash: 'h', file_hash: 'h', published_id: 6, screen: draft.screen }, errors: [] };
    };
    assert.equal(await draft.publish(send, 'POST', { memo: '첫 게시' }), '');
    assert.deepEqual(sent.at(-1), ['POST', { draft_id: 3, row_version: 1, base_hash: 'h', published_id: 5, memo: '첫 게시' }]);
    assert.deepEqual([draft.info.published_id, draft.info.draft_id, draft.undoList.length], [6, null, 0]);
    assert.equal(await draft.publish(send, 'PUT', { publish_id: null }), '');
    assert.deepEqual(sent.at(-1), ['PUT', { published_id: 6, publish_id: null }]);
    assert.equal(typeof request, 'function');
});

test('게시하는 동안 친 글은 남아 다음 초안이 되고, 되돌리기 한 번이면 게시한 화면이다', async () => {
    const { draft, sent, events } = await open();
    draft.setSetting('a', 'title', 'A');
    const publish = (screen) => async (method, body) => {
        sent.push([method, plain(body)]);
        draft.setSetting('a', 'title', 'B');
        return { status: 201, data: { draft_id: null, row_version: 0, base_hash: 'h', file_hash: 'h', published_id: 6, screen }, errors: [] };
    };
    const shown = { ...SCREEN, widgets: [{ ...SCREEN.widgets[0], settings: { title: 'A' } }, SCREEN.widgets[1]] };
    events.length = 0;
    assert.equal(await draft.publish(publish(shown), 'POST', {}), '');
    assert.equal(sent[0][1].screen.widgets[0].settings.title, 'A', '게시하기 전에 저장한다');
    assert.deepEqual([draft.widget('a').settings.title, draft.needsSave, draft.info.published_id], ['B', true, 6]);
    assert.ok(!events.includes('open'), '치던 칸이 그대로 있다');
    await draft.save();
    assert.deepEqual([sent.at(-1)[1].screen.widgets[0].settings.title, sent.at(-1)[1].published_id], ['B', 6]);
    draft.undo();
    assert.equal(draft.widget('a').settings.title, 'A');
    // 처음 디자인으로 되돌리는 동안 다른 칸을 고쳤다: 손대지 않은 칸은 되돌아간다
    draft.setSetting('a', 'align', 'end');
    assert.equal(await draft.publish(publish({ ...SCREEN, widgets: [{ ...SCREEN.widgets[0], settings: {} }, SCREEN.widgets[1]] }), 'PUT', {}), '');
    assert.deepEqual(plain(draft.widget('a').settings), { title: 'B' });
});

test('저장하는 동안 친 글까지 저장하고 게시하고, 저장하지 못하면 게시하지 않는다', async () => {
    const { draft, sent } = await open();
    const { request } = draft;
    draft.request = async (method, body) => {
        if(sent.length === 0) draft.setSetting('a', 'title', '둘');
        return request(method, body);
    };
    draft.setSetting('a', 'title', '하나');
    const send = async (method, body) => { sent.push([method, plain(body)]); return { status: 500, data: null, errors: [] }; };
    assert.equal(await draft.publish(send, 'POST', {}), 'failed');
    assert.deepEqual(sent.map(([method, body]) => body.screen?.widgets[0].settings.title ?? method), ['하나', '둘', 'POST']);
    assert.equal(sent[2][1].row_version, 2);
    draft.request = async () => ({ status: 409, data: null, errors: [{ type: 'conflict' }] });
    draft.setSetting('a', 'title', '셋');
    assert.equal(await draft.publish(send, 'POST', {}), 'stopped');
    assert.equal(sent.length, 3);
});

for(const [kind, answer] of [['끊김', () => { throw new Error('lost'); }], ['502', () => ({ status: 502, errors: [] })]]) test(`고른 것의 답을 잃어도 다음 저장이 자기 것으로 알아본다: ${kind}`, async () => {
    const { draft } = await open({ screen: MINE, drift: DRIFT });
    const { request } = draft;
    let id;
    draft.request = async (method, body) => { id = body.save_id; return answer(); };
    assert.equal(await draft.choose({ id: 'a', name: 'title', action: 'discard' }), 'failed');
    const data = { draft_id: 3, row_version: 1, save_id: id, base_hash: 'h', file_hash: 'h', published_id: 5, screen: SCREEN, drift: [] };
    draft.request = async (method, body) => (method === 'GET' ? { status: 200, data, errors: [] } : body.draft_id === null ? { status: 409, errors: [{ type: 'conflict' }] } : request(method, body));
    await draft.saveAll();
    assert.deepEqual([draft.problem, draft.info.draft_id, draft.widget('a').settings.title], [null, 3, '글']);
    draft.undo();
    assert.equal(draft.widget('a').settings.title, '내 글', '고르기 전으로 되돌릴 수 있다');
});

test('게시하는 동안에는 원본을 고르지 않는다. 그사이 친 글이 남는다', async () => {
    const { draft, sent } = await open({ screen: MINE, drift: DRIFT });
    let answer;
    const publishing = draft.publish(() => new Promise((resolve) => { answer = resolve; }), 'POST', {});
    await new Promise((resolve) => { setImmediate(resolve); });
    draft.setSetting('a', 'title', '치던 글');
    assert.equal(await draft.choose({ id: 'a', name: 'title', action: 'discard' }), 'stopped');
    assert.deepEqual([sent.length, draft.widget('a').settings.title], [0, '치던 글']);
    answer({ status: 500, errors: [] });
    assert.equal(await publishing, 'failed');
});

test('다른 사람이 먼저 게시했으면 멈추고 새로 읽을 때까지 저장하지 않는다', async () => {
    const { draft, sent } = await open();
    const refuse = (status, type) => async () => ({ status, data: null, errors: [{ type }] });
    assert.equal(await draft.publish(refuse(409, 'published'), 'POST', {}), 'stopped');
    assert.deepEqual([draft.problem.type, draft.isLocked], ['published', true]);
    draft.setSetting('a', 'title', '고침');
    await draft.save();
    assert.equal(sent.length, 0);
    await draft.open();
    assert.equal(draft.isLocked, false);
    for(const [status, type, reason] of [[422, 'same', 'same'], [422, 'invalid', 'invalid'], [404, 'API_NOT_EXIST', 'denied'], [500, '', 'failed']]) {
        assert.equal(await draft.publish(refuse(status, type), 'POST', {}), reason);
        assert.equal(draft.problem, null);
    }
    assert.equal(await draft.publish(async () => { throw new Error('offline'); }, 'POST', {}), 'failed');
});

test('개발자 단계의 초안이 남아 있으면 열자마자 잠긴다', async () => {
    const { draft } = await open({ draft_id: 9, row_version: 2, is_other_stage: true });
    assert.deepEqual([draft.problem.type, draft.isLocked], ['other_stage', true]);
});

/* 원본이 바뀐 값 */

const DRIFT = [
    { id: 'a', name: 'title', type: 'changed', value: '내 글', base: '글', file: '새 글', message: '' },
    { id: 'a', name: 'align', type: 'invalid', value: 'x', base: null, file: null, message: 'wrong' },
    { id: 'gone', name: 'title', type: 'gone', value: '<b>', base: null, file: null, message: '' },
];
const MINE = { ...SCREEN, widgets: [{ id: 'a', component: 'block.text', settings: { title: '내 글' } }, SCREEN.widgets[1]] };

test('고른 것은 어느 값인지만 보내고, 새 원본을 고르면 되돌릴 수 있다', async () => {
    const answer = (screen, drift) => ({ status: 200, data: { draft_id: 3, row_version: 1, base_hash: 'h', file_hash: 'h', published_id: 5, screen, drift }, errors: [] });
    const { draft, sent, events } = await open({ screen: MINE, drift: DRIFT }, [answer(SCREEN, DRIFT.slice(1)), answer(SCREEN, DRIFT.slice(2))]);
    assert.equal(draft.info.drift.length, 3);
    assert.equal(await draft.choose({ id: 'a', name: 'title', action: 'discard' }), '');
    assert.match(sent[0][1].save_id, /^[a-z0-9]{8,40}$/);
    delete sent[0][1].save_id;
    assert.deepEqual(sent, [['PUT', { draft_id: null, row_version: 0, base_hash: 'h', published_id: 5, choice: { id: 'a', name: 'title', action: 'discard' } }]]);
    assert.deepEqual([draft.info.drift.length, draft.info.draft_id, draft.widget('a').settings.title, draft.isDirty], [2, 3, '글', false]);
    assert.ok(events.includes('saved'), '미리보기를 다시 그린다');
    // 화면이 바뀌지 않은 버리기는 되돌리기에 넣지 않는다
    assert.equal(await draft.choose({ id: 'a', name: 'align', action: 'discard' }), '');
    assert.equal(draft.undoList.length, 1);
    draft.undo();
    assert.deepEqual([draft.widget('a').settings.title, draft.needsSave], ['내 글', true]);
});

test('다시 적을 수 없는 값을 버리면 그 값이 든 앞의 화면으로 되돌아가지 않는다', async () => {
    const drift = [{ id: 'a', name: 'title', type: 'position', value: '내 글', base: null, file: '글', message: '' }];
    const { draft } = await open({ screen: MINE, drift });
    draft.setSetting('b', 'x', 1);
    await draft.save();
    draft.info.drift = drift;
    draft.request = async () => ({ status: 200, data: { ...draft.info, screen: SCREEN, drift: [] }, errors: [] });
    assert.equal(draft.undoList.length, 1);
    assert.equal(await draft.choose({ id: 'a', name: 'title', action: 'discard' }), '');
    assert.equal(draft.undo(), false);
});

test('치던 글을 먼저 저장하고, 저장하지 못하면 고르지 않는다', async () => {
    const { draft, sent } = await open({ drift: DRIFT }, [undefined, { status: 409, errors: [{ type: 'file_changed' }] }]);
    draft.setSetting('a', 'title', '고침');
    assert.equal(await draft.choose({ id: 'gone', name: 'title', action: 'discard' }), 'stopped');
    assert.deepEqual([sent.map(([, body]) => Object.keys(body).at(-1)), draft.problem.type], [['published_id', 'choice'], 'file_changed']);
    assert.equal(await draft.choose({ id: 'gone', name: 'title', action: 'discard' }), 'stopped');
    assert.equal(sent.length, 2, '잠긴 뒤에는 보내지 않는다');
    for(const [status, reason] of [[404, 'denied'], [500, 'failed'], [422, 'invalid']]) {
        const other = await open({ drift: DRIFT }, [{ status, errors: [{ type: 'x' }] }]);
        assert.equal(await other.draft.choose({ id: 'gone', name: 'title', action: 'discard' }), reason);
        assert.deepEqual([other.draft.problem, other.draft.info.drift.length], [null, 3]);
    }
});

test('값마다 고를 수 있는 것만 버튼으로 보이고, 고르면 다음 것으로 초점이 간다', async () => {
    const { draft } = await open({ screen: MINE, drift: DRIFT });
    const nodes = { dialog: Object.assign(new Node('dialog'), { close() { this.isClosed = true; } }), 'dialog-buttons': new Node('div') };
    nodes['dialog-buttons'].append(new Node('button'));
    let shown = [];
    const fields = [];
    const { drift } = makeActions({
        draft, info: { blocks: { ...BLOCKS, 'block.text': { ...BLOCKS['block.text'], labels: { title: { label: '제목' } } } } }, text: TEXT, get: (id) => nodes[id],
        fill: (key, values) => `${key} ${JSON.stringify(values)}`, ask: (name, actions, option) => { shown = option.nodes; }, goToField: (field) => fields.push(plain(field)), getName: ({ id }) => `글 ${id}`,
        makeButton: (name, run) => { const node = Object.assign(new Node('button'), { textContent: name }); node.addEventListener('click', run); return node; },
    });
    drift();
    const [status, list] = shown;
    const buttons = () => list.children.map((row) => row.all.filter((node) => node.tag === 'button').map((node) => node.textContent));
    assert.deepEqual(plain(buttons()), [['drift_keep', 'drift_original'], ['go_to_field', 'drift_discard'], ['drift_discard']]);
    assert.match(list.children[0].textContent, /글 a · 제목.*내 글.*새 글/);
    assert.match(list.children[2].textContent, /<drift_gone_block> · 제목.*<b>/, '없어진 블록의 값도 글자로 보인다');

    list.children[1].querySelector('button').click();
    assert.deepEqual([nodes.dialog.isClosed, fields], [true, [{ kind: 'widget', id: 'a', prop: 'align' }]]);

    const calls = [];
    draft.choose = async (choice) => { calls.push(plain(choice)); draft.info.drift = draft.info.drift.slice(1); return ''; };
    const press = async (index) => { list.children[0].all.filter((node) => node.tag === 'button')[index].click(); await new Promise((done) => { setTimeout(done); }); };
    await press(0);
    assert.deepEqual(calls, [{ id: 'a', name: 'title', action: 'keep' }]);
    assert.equal(document.activeElement, list.children[0].querySelector('button'));
    assert.equal(document.scrolledTo, list.children[0], '버튼만이 아니라 무엇을 고르는지부터 보인다');
    await press(1);
    await press(0);
    assert.equal(list.children.length, 0);
    assert.match(status.textContent, /<drift_done>/);
    assert.equal(document.activeElement, nodes['dialog-buttons'].children[0]);
});

test('카드 목록은 카드마다 칸 이름과 값으로 보인다', async () => {
    const widget = { id: 'c', component: 'block.repeat', settings: { items: [] } };
    const value = [{ title: '하나', text: '' }, { title: '<b>둘</b>', new_tab: true }];
    const { draft } = await open({ screen: { ...SCREEN, widgets: [widget] }, drift: [{ id: 'c', name: 'items', type: 'closed', value, base: null, file: [], message: '' }] });
    let list;
    const labels = { items: { label: '카드', props: { title: { label: '카드 제목' }, text: { label: '설명' } } } };
    const { drift } = makeActions({
        draft, info: { blocks: { 'block.repeat': { ...BLOCKS['block.repeat'], labels } } }, text: TEXT, get: () => new Node('div'), fill: (key) => key, getName: () => '카드 목록', goToField() {},
        ask: (name, actions, { nodes }) => { [, list] = nodes; }, makeButton: (name, run) => Object.assign(new Node('button'), { textContent: name, run }),
    });
    drift();
    const cells = list.children[0].all.filter((node) => node.tag === 'dd').map((node) => node.textContent);
    assert.deepEqual(plain(cells), ['1. 카드 제목: 하나\n설명: <drift_blank>\n\n2. 카드 제목: <b>둘</b>\nnew_tab: <drift_on>', '<drift_blank>']);
});

test('휴대폰 폭에서 창이 가장자리에 붙지 않고, 고른 칸·폭·블록이 눈에 보인다', () => {
    const css = fs.readFileSync(path.join(__dirname, '../../public/assets/builder/css/editor.css'), 'utf8');
    assert.match(css, /\.editor-dialog \{ max-width: min\(30rem, calc\(100vw - 2rem\)\)/);
    assert.match(css, /\.editor-panes \.btn\[aria-pressed="true"\] \{[^}]*box-shadow/);
    // 마우스가 올라간 색(:hover)보다 약하면 누른 바로 뒤에 고른 표시가 사라진다
    assert.match(css, /\.editor-tree \[role="treeitem"\]\[aria-selected="true"\] \{/);
});
