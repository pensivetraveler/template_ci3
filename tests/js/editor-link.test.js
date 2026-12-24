/**
 * 시각 빌더의 링크 고르기 (빌더-225, EditorLink.js)
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { load, openPanel } = require('./support/editor-dom.js');

const classes = load('EditorDraft', 'EditorLink', 'EditorPanel');
const { EditorLink } = classes;
const pages = [{ path: '/home', title: '홈', access: 'public', alias: '/' }, { path: '/about', title: '소개', access: 'public' }, { path: '/myinfo', title: '내 정보', access: 'member' }];
const choose = (input, value) => {
    input.focus();
    input.value = value;
    input.fire('change');
};
const write = (input, value) => {
    input.focus();
    input.value = value;
    input.fire('input');
};

async function openLink(url, required = false) {
    const block = { title: '버튼', sample: {}, props: { url: { type: 'string', url_ref: 'link', required } }, controls: { groups: { content: ['url'] } } };
    const editor = await openPanel(classes, { 'block.button': block }, url === undefined ? { text: 'x' } : { url, text: 'x' }, { choices: { pages } });
    const [, kind, page, input, note] = editor.find('url').box.children;
    return { ...editor, kind, page, input, note, url: () => editor.settings().url };
}

test('종류는 주소에서 알아낸다. 여는 것만으로는 바뀌지 않는다', async () => {
    for(const [url, kind, shown] of [['/about', 'page', ''], ['/', 'page', ''], ['https://a.kr/b', 'web', 'https://a.kr/b'], ['mailto:a@b.kr?subject=x', 'mail', 'a@b.kr?subject=x'], ['tel:02-1', 'tel', '02-1'], ['/board/3', 'direct', '/board/3'], ['#top', 'direct', '#top'], [undefined, '', '']]) {
        const editor = await openLink(url);
        assert.deepStrictEqual([editor.kind.value, editor.input.hidden ? '' : editor.input.value, editor.draft.isDirty], [kind, shown, false], url);
    }
    const home = await openLink('/');
    assert.strictEqual(home.page.value, '/home');
    assert.deepStrictEqual(home.page.children.map(({ text }) => text), ['<link_pick>', '홈 (/home) · <access_public>', '소개 (/about) · <access_public>', '내 정보 (/myinfo) · <access_member>']);
});

test('종류만 바꾼 동안에는 지금 주소가 그대로고, 고르거나 적으면 바뀐다', async () => {
    const { kind, page, input, note, url, panel } = await openLink('https://a.kr');
    choose(kind, 'page');
    assert.deepStrictEqual([url(), page.hidden, input.hidden, page.value], ['https://a.kr', false, true, '']);
    assert.match(note.textContent, /지금 https:\/\/a\.kr/);
    panel.refresh();
    assert.strictEqual(kind.value, 'page', '다른 칸을 고쳐도 고른 종류가 남는다');
    choose(page, '');
    assert.strictEqual(url(), 'https://a.kr');
    choose(page, '/about');
    assert.strictEqual(url(), '/about');
    choose(kind, 'mail');
    write(input, 'a@b.kr');
    assert.strictEqual(url(), 'mailto:a@b.kr');
    choose(kind, '');
    assert.strictEqual(url(), undefined);
});

test('https:// 와 tel: 은 채워 주고, 치는 칸의 글자는 떠난 뒤에만 다시 쓴다', async () => {
    const { kind, input, url, panel } = await openLink();
    choose(kind, 'web');
    for(const [text, expected] of [['h', undefined], ['https:/', undefined], ['https://', undefined], ['https://a', 'https://a'], ['a.kr', 'https://a.kr'], ['HTTP://a.kr', 'HTTP://a.kr']]) {
        write(input, text);
        assert.deepStrictEqual([url(), input.value], [expected, text]);
    }
    write(input, 'a.kr');
    kind.focus();
    panel.refresh();
    assert.strictEqual(input.value, 'https://a.kr');
    choose(kind, 'tel');
    write(input, '010 1234 5678');
    assert.strictEqual(url(), 'tel:01012345678');
});

test('되돌리면 종류도 돌아온다. 꼭 채울 링크에는 없음이 없다', async () => {
    const { kind, input, url, draft, panel } = await openLink('/about', true);
    assert.deepStrictEqual(kind.children.map(({ value }) => value), [...EditorLink.KINDS]);
    choose(kind, 'web');
    write(input, 'b.kr');
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual([url(), kind.value], ['/about', 'page']);
    choose(kind, 'web');
    write(input, 'b');
    write(input, '');
    assert.strictEqual(url(), '');
});
