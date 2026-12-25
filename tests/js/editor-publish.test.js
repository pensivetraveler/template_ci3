/**
 * 시각 빌더의 고객사 단계 (빌더-290): 바꿀 수 있는 칸만 보이기, 게시 번호, 게시와 되돌리기, 잠기는 경우
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { Node, load, plain } = require('./support/editor-dom');

const { Draft, Tree, Panel } = load('EditorDraft', 'EditorTree', 'EditorList', 'EditorLink', 'EditorPanel', 'EditorPublish');

const TEXT = new Proxy({ groups: { content: '내용' }, advanced: '고급' }, { get: (target, name) => target[name] ?? `<${String(name)}>` });
const BLOCKS = {
    'block.text': { title: '글', props: { align: { type: 'string', enum: ['start', 'end'] }, title: { type: 'lang' } }, labels: {}, controls: { groups: { content: ['title', 'src'], link: ['url'] } } },
    'block.data': { title: '자료', props: {}, labels: {}, controls: null },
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
