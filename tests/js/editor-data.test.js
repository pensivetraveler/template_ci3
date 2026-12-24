/**
 * 시각 빌더의 자료 연결 (빌더-225, EditorData.js): 직접 적기와 자료 바꾸기, 항목과 열 페이지
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { document, load, openPanel } = require('./support/editor-dom.js');

const classes = load('EditorDraft', 'EditorList', 'EditorLink', 'EditorData', 'EditorPanel');
const { EditorDraft } = classes;
const choose = (input, value) => {
    input.focus();
    input.value = value;
    input.fire('change');
};

const column = { ref: 'public_field' };
const REPEAT = {
    'block.repeat': {
        title: '카드', sample: { items: [{ title: '예시' }] },
        props: {
            items: { type: 'list', items: { type: 'object', props: { title: { type: 'lang', required: true } } } },
            resource: { type: 'string', ref: 'url_name' },
            bind: { type: 'object', props: { title: { ...column, required: true }, text: column, image: column, alt: column, key: column } },
            link: { type: 'string', pattern: '^/', structure: true }, filter: column, limit: { type: 'int' }, paging: { type: 'bool', default: false },
        },
        controls: { groups: { content: ['items'], data: ['resource', 'bind', 'link', 'filter', 'limit', 'paging'] }, show_if: Object.fromEntries(['bind', 'link', 'filter', 'limit', 'paging'].map((name) => [name, 'resource'])) },
    },
};
const resources = {
    articles: { title: '게시글', key: 'article_id', fields: ['article_id', 'subject', 'content'].map((name) => ({ name, label: `<${name}>` })), links: [{ path: '/board/article', title: '글' }] },
    boards: { title: '게시판', key: 'board_id', fields: ['board_id', 'board_name', 'content'].map((name) => ({ name, label: name })), links: [] },
};
async function openRepeat(settings, choices = { resources }) {
    const editor = await openPanel(classes, REPEAT, settings, { choices });
    const selects = (name) => editor.find(name).box.all.filter(({ tag }) => tag === 'select');
    const pick = (value) => editor.find('resource').box.all.find((node) => node.type === 'radio' && node.value === value).fire('change');
    return { ...editor, selects, pick, isHidden: (name) => editor.find(name).box.hidden };
}

test('자료로 바꾸면 바로 저장되는 값이 들어가고, 되돌리기 한 번이면 카드가 돌아온다', async () => {
    const before = { items: [{ title: '가' }], columns: 2 };
    const { pick, settings, draft, panel, isHidden } = await openRepeat(before);
    assert.deepStrictEqual([isHidden('items'), isHidden('bind'), draft.isDirty], [false, true, false]);
    pick('resource');
    assert.deepStrictEqual(settings(), { columns: 2, resource: 'articles', bind: { title: 'subject' } });
    assert.deepStrictEqual([isHidden('items'), isHidden('bind'), isHidden('link'), isHidden('filter')], [true, false, false, true]);
    assert.strictEqual(draft.undoList.length, 1);
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual([settings(), isHidden('items')], [before, false]);
});

test('직접 적기로 다시 바꾸면 쓰던 카드가 있고, 자료 쪽 값은 남지 않는다', async () => {
    const { pick, settings } = await openRepeat({ resource: 'articles', bind: { title: 'subject', key: 'article_id' }, link: '/board/article', filter: 'board_id', limit: 3, paging: true, columns: 1 });
    pick('items');
    assert.deepStrictEqual(settings(), { columns: 1, items: [{ title: '예시' }] });
    pick('resource');
    assert.strictEqual(settings().link, '/board/article');
    pick('items');
    assert.deepStrictEqual(settings().items, [{ title: '예시' }]);
});

test('열 페이지를 고르면 번호 항목을 함께 적고, 자료를 바꾸면 없는 항목은 뺀다', async () => {
    const { selects, settings, isHidden } = await openRepeat({ resource: 'articles', bind: { title: 'subject', text: { field: 'content' } } });
    const [link] = selects('link');
    assert.deepStrictEqual(link.children.map(({ value }) => value), ['', '/board/article']);
    choose(link, '/board/article');
    assert.deepStrictEqual([settings().link, settings().bind.key], ['/board/article', 'article_id']);
    choose(selects('resource')[0], 'boards');
    assert.deepStrictEqual(settings(), { resource: 'boards', bind: { title: 'board_name', text: { field: 'content' } } });
    document.activeElement = null;
    assert.strictEqual(isHidden('link'), true, '한 건을 보이는 페이지가 없는 자료');
});

test('목록에 없는 값은 지우지 않고 보이고, 공개 자료가 없으면 고르는 칸도 없다', async () => {
    const own = await openRepeat({ resource: 'gone', bind: { title: 'x' } });
    assert.deepStrictEqual([own.selects('resource')[0].value, own.selects('bind')[0].value, own.draft.isDirty], ['gone', 'x', false]);
    const none = await openRepeat({ items: [] }, {});
    assert.strictEqual(none.isHidden('resource'), true);
});

test('setSettings 는 여러 값을 되돌리기 한 번으로 바꾼다', async () => {
    const draft = new EditorDraft({ request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: { seo: {}, sections: [], widgets: [{ id: 'a', component: 'x', settings: [] }] } } }), setTimer: () => 1, clearTimer() {} });
    await draft.open();
    draft.setSettings('a', { b: 1, c: undefined });
    assert.strictEqual(JSON.stringify(draft.widget('a').settings), '{"b":1}');
    draft.undo();
    assert.strictEqual(draft.isDirty, false);
});
