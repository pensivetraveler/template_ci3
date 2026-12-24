/**
 * 시각 빌더의 카드 항목 목록 (빌더-225, EditorList.js): 추가·복제·옮기기·지우기, 초점, 되돌리기, 422 의 칸 찾기
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { document, load, plain, openPanel } = require('./support/editor-dom.js');

const classes = load('EditorDraft', 'EditorImage', 'EditorList', 'EditorPanel');
const { EditorDraft } = classes;

const BLOCKS = {
    'block.repeat': {
        title: '카드', sample: {},
        props: {
            items: { type: 'list', items: { type: 'object', props: {
                title: { type: 'lang', required: true }, text: { type: 'lang' }, image: { type: 'string', url_ref: 'image' }, alt: { type: 'lang' },
                url: { type: 'string' }, new_tab: { type: 'bool', default: false }, price: { type: 'object' },
            } } },
        },
        labels: { items: { label: '카드들', item: '카드', props: { title: { label: '제목' }, alt: { error: '설명을 적으세요' } } } },
        controls: { groups: { content: ['items'] }, items: { items: { show_if: { alt: 'image', new_tab: 'url' }, inputs: { text: 'textarea' } } } },
    },
};
const cards = (...titles) => titles.map((title) => ({ title }));

async function open(items) {
    const editor = await openPanel(classes, BLOCKS, { items, columns: 3 });
    const list = () => editor.find('items').box.querySelector('ol');
    const rows = () => list().children.map((node) => {
        const [toggle, up, down, duplicate, remove] = node.children[0].children;
        return { node, toggle, up, down, duplicate, remove, body: node.children[1] };
    });
    const input = (row, label) => rows()[row].body.children.find((box) => box.children[0].textContent.startsWith(label)).querySelector('input, textarea');
    const type = (node, value) => {
        node.focus();
        node.value = value;
        node.fire('input');
    };
    return { ...editor, list, rows, input, type, adder: editor.find('items').box.children[2], items: () => editor.settings().items, titles: () => editor.settings().items.map(({ title }) => title) };
}

test('접힌 항목으로 보이고, 펴면 정의의 칸이 이름과 함께 나온다. 모르는 칸은 보존한다', async () => {
    const { rows, input, items, type, draft } = await open([{ title: '하나', price: { won: 3 } }, { title: '둘' }]);
    assert.deepStrictEqual(rows().map(({ toggle, body }) => [toggle.textContent, toggle.getAttribute('aria-expanded'), body.hidden, body.children.length]), [['카드 1: 하나', 'false', true, 0], ['카드 2: 둘', 'false', true, 0]]);
    assert.strictEqual(draft.isDirty, false, '열기만 해서는 바뀌지 않는다');
    rows()[0].toggle.click();
    assert.deepStrictEqual([rows()[0].toggle.getAttribute('aria-expanded'), rows()[0].body.hidden, input(0, '제목 (꼭)').value, input(0, 'text').tag], ['true', false, '하나', 'textarea']);
    assert.strictEqual(draft.isDirty, false, '펴기만 해서는 바뀌지 않는다');
    type(input(0, '제목'), '하나!');
    assert.deepStrictEqual(items(), [{ title: '하나!', price: { won: 3 } }, { title: '둘' }]);
    assert.strictEqual(rows()[0].toggle.textContent, '카드 1: 하나!');
});

test('추가하면 펴서 첫 칸으로, 지우면 다음·앞·추가 버튼으로 초점이 간다', async () => {
    const { rows, adder, titles, said, input } = await open(cards('하나'));
    adder.click();
    assert.deepStrictEqual(titles(), ['하나', '']);
    assert.strictEqual(document.activeElement, input(1, '제목'));
    assert.strictEqual(said.at(-1), '카드 2: 제목 없음 + 2번째');
    rows()[0].remove.click();
    assert.strictEqual(document.activeElement, rows()[0].toggle);
    rows()[0].remove.click();
    assert.deepStrictEqual([titles(), document.activeElement === adder, said.at(-1)], [[], true, '카드 1: 제목 없음 지움']);
});

test('옮겨도 편 항목과 초점이 따라가고, 끝에서는 알리기만 한다. 값이 같은 항목끼리도 같다', async () => {
    const { rows, titles, said } = await open(cards('같음', '같음', '셋'));
    rows()[0].toggle.click();
    const { node, down } = rows()[0];
    down.click();
    assert.deepStrictEqual([rows()[1].node === node, rows()[1].body.hidden, rows()[0].body.hidden, document.activeElement === down], [true, false, true, true]);
    down.click();
    assert.deepStrictEqual([titles(), said.at(-1)], [['같음', '셋', '같음'], '카드 3: 같음 → 3번째']);
    down.click();
    assert.deepStrictEqual([titles(), said.at(-1), down.getAttribute('aria-disabled')], [['같음', '셋', '같음'], '끝', 'true']);
});

test('복제는 바로 뒤에 넣고, 고쳐도 원래 것은 그대로다', async () => {
    const { rows, titles, input, type } = await open([{ title: '하나', url: '/a' }, { title: '둘' }]);
    rows()[0].duplicate.click();
    assert.strictEqual(document.activeElement, rows()[1].toggle);
    rows()[1].toggle.click();
    type(input(1, '제목'), '사본');
    assert.deepStrictEqual(titles(), ['하나', '사본', '둘']);
});

test('이어서 누른 추가·지우기는 되돌리기 한 번씩이고, 한 칸에 친 글은 한 번이다', async () => {
    const { rows, adder, titles, draft, panel, input, type } = await open(cards('하나', '둘'));
    rows()[0].remove.click();
    adder.click();
    type(input(1, '제목'), 'ㄱ');
    type(input(1, '제목'), '가');
    assert.deepStrictEqual(titles(), ['둘', '가']);
    for(const expected of [['둘', ''], ['둘'], ['하나', '둘']]) {
        draft.undo();
        panel.refresh(true);
        assert.deepStrictEqual(titles(), expected);
        assert.strictEqual(rows().length, expected.length);
    }
});

test('되돌리면 편 항목과 초점이 같은 항목에 남고, 사라진 항목의 초점은 옆으로 간다', async () => {
    const { rows, adder, draft, panel, input } = await open(cards('하나', '둘', '셋'));
    rows()[2].toggle.click();
    rows()[0].remove.click();
    input(1, '제목').focus();
    const field = document.activeElement;
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual(rows().map(({ body }) => body.hidden), [true, true, false]);
    assert.strictEqual(document.activeElement, field, '같은 칸이다');
    adder.click();
    draft.undo();
    panel.refresh(true);
    assert.strictEqual(document.activeElement, rows()[2].toggle);
});

test('치는 칸을 다시 만들거나 다시 쓰지 않고, 조건이 있는 칸은 값이 생기면 보인다', async () => {
    const { rows, input, type, items, panel } = await open(cards('하나'));
    rows()[0].toggle.click();
    const title = input(0, '제목');
    type(title, '하');
    title.value = '핟';
    panel.refresh();
    assert.deepStrictEqual([input(0, '제목') === title, title.value], [true, '핟'], '조합 중인 글자');
    const isHidden = (label) => rows()[0].body.children.find((box) => box.textContent.startsWith(label)).hidden;
    assert.deepStrictEqual([isHidden('alt'), isHidden('new_tab')], [true, true]);
    type(input(0, 'image'), '/a.png');
    assert.deepStrictEqual([isHidden('alt'), isHidden('new_tab')], [false, true]);
    assert.strictEqual(items()[0].alt, '', '이미지가 있으면 설명은 빈 글자라도 적는다');
    type(input(0, 'alt'), '');
    assert.strictEqual(items()[0].alt, '');
});

test('422 의 칸(items[1].alt)을 찾아 항목을 펴고 초점을 준다. 다시 접은 것은 거듭 펴지 않는다', async () => {
    const { panel, rows, input } = await open(cards('하나', '둘'));
    const problem = EditorDraft.findField({ param: 'widgets[0].settings.items[1].alt', msg: 'required with image' }, { widgets: [{ id: 'a' }] });
    assert.deepStrictEqual(plain(problem), { kind: 'widget', id: 'a', prop: 'items', message: 'required with image', path: 'items[1].alt' });
    panel.showErrors([problem]);
    assert.deepStrictEqual(rows().map(({ body, toggle }) => [body.hidden, toggle.getAttribute('data-error')]), [[true, null], [false, '']]);
    assert.strictEqual(rows()[1].body.children[3].children.at(-1).textContent, '설명을 적으세요');
    rows()[1].toggle.click();
    panel.showErrors([problem]);
    assert.strictEqual(rows()[1].body.hidden, true);
    panel.focus('items', problem.path);
    assert.deepStrictEqual([rows()[1].body.hidden, document.activeElement === input(1, 'alt')], [false, true]);
    panel.showErrors([]);
    assert.deepStrictEqual([rows()[1].toggle.getAttribute('data-error'), rows()[1].body.children[3].children.at(-1).textContent], [null, '']);
});

test('목록 자체의 오류는 목록에 보인다', async () => {
    const { panel, find } = await open(cards('하나'));
    panel.showErrors([{ kind: 'widget', id: 'a', prop: 'items', message: 'required key' }]);
    assert.strictEqual(find('items').error.textContent, '<error_value> (required key)');
});

/** 카드의 이미지 칸에서 파일을 고르고, 서버의 답을 미룬다 */
async function upload(editor, row) {
    let answer;
    editor.panel.images.request = () => new Promise((resolve) => { answer = resolve; });
    if(editor.rows()[row].body.hidden) editor.rows()[row].toggle.click();
    const box = editor.input(row, 'image').parent;
    box.all.find((node) => node.textContent === '<image_upload>').focus();
    const file = box.all.find((node) => node.type === 'file');
    file.files = [{ name: 'a.png', size: 1 }];
    file.fire('change');
    return async () => {
        answer({ status: 201, data: { url: '/up.png', name: 'a.png', width: 8, height: 6 } });
        await new Promise((resolve) => setTimeout(resolve));
    };
}
const images = (editor) => editor.items().map(({ title, image }) => (image ? `${title}=${image}` : title));

test('카드에 이미지를 올리면 주소와 빈 설명이 함께 들어가고 설명 칸으로 간다. 되돌리기 한 번에 돌아온다', async () => {
    const editor = await open(cards('하나', '둘'));
    const finish = await upload(editor, 1);
    await finish();
    assert.deepStrictEqual(editor.items(), [{ title: '하나' }, { title: '둘', image: '/up.png', alt: '' }]);
    assert.strictEqual(document.activeElement, editor.input(1, 'alt'));
    assert.strictEqual(editor.input(1, 'image').value, '/up.png');
    editor.draft.undo();
    assert.deepStrictEqual(editor.items(), cards('하나', '둘'));
});

test('올리는 동안 카드를 옮기고 고치고 앞의 카드를 지워도 그 카드에 들어간다. 내용이 같은 카드와 섞이지 않는다', async () => {
    const editor = await open(cards('같음', '같음', '셋'));
    const finish = await upload(editor, 1);
    editor.rows()[1].down.click();
    editor.rows()[0].duplicate.click();
    editor.rows()[0].remove.click();
    assert.deepStrictEqual(editor.titles(), ['같음', '셋', '같음']);
    editor.type(editor.input(2, '제목'), '고침');
    editor.rows()[0].toggle.click();
    const focused = document.activeElement;
    await finish();
    assert.deepStrictEqual(images(editor), ['같음', '셋', '고침=/up.png']);
    assert.strictEqual(document.activeElement, focused, '칸을 떠났으면 초점을 빼앗지 않는다');
});

test('올리는 동안 카드를 지우면 아무 카드에도 넣지 않고 알린다', async () => {
    const editor = await open(cards('하나', '둘', '셋'));
    const finish = await upload(editor, 1);
    editor.rows()[1].remove.click();
    await finish();
    assert.deepStrictEqual(images(editor), ['하나', '셋']);
    assert.strictEqual(editor.said.at(-1), '<image_target_gone>');
});

test('올리는 동안 다른 것을 골라도, 그 사이 되돌려도, 돌아와 옮겨도 그 카드에 들어간다', async () => {
    const editor = await open(cards('하나', '둘', '셋'));
    const { draft, panel, rows } = editor;
    rows()[0].remove.click();
    const finish = await upload(editor, 1);
    panel.show({ type: 'screen', id: '' });
    draft.undo();
    assert.deepStrictEqual(editor.titles(), ['하나', '둘', '셋']);
    panel.show({ type: 'widget', id: 'a' });
    rows()[2].up.click();
    panel.show({ type: 'screen', id: '' });
    await finish();
    assert.deepStrictEqual(images(editor), ['하나', '셋=/up.png', '둘']);
    // 돌아와 펴면 안내가 그 카드에 있다
    panel.show({ type: 'widget', id: 'a' });
    rows()[1].toggle.click();
    assert.ok(rows()[1].body.all.some((node) => node.className.startsWith('editor-image-status') && node.textContent.includes('<image_added>')));
});

test('다른 것을 고른 동안 되돌리기로 그 카드가 사라졌으면 넣지 않는다', async () => {
    const editor = await open(cards('하나'));
    editor.adder.click();
    const finish = await upload(editor, 1);
    editor.panel.show({ type: 'screen', id: '' });
    editor.draft.undo();
    await finish();
    assert.deepStrictEqual([images(editor), editor.said.at(-1)], [['하나'], '<image_target_gone>']);
});

test('다른 것을 고른 동안 여러 번 되돌려도 한 번씩 좇아, 사라진 카드의 이미지가 남은 카드에 들어가지 않는다', async () => {
    const editor = await open(cards('하나', '셋'));
    editor.rows()[1].toggle.click();
    editor.type(editor.input(1, '제목'), '셋!');
    editor.rows()[0].duplicate.click();
    const finish = await upload(editor, 1);
    editor.panel.show({ type: 'screen', id: '' });
    editor.draft.undo();
    editor.draft.undo();
    await finish();
    assert.deepStrictEqual([images(editor), editor.said.at(-1)], [['하나', '셋'], '<image_target_gone>']);
});
