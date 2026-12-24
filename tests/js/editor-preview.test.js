/**
 * 시각 빌더의 미리보기 주소 (빌더-230): 번호가 있어야 열리는 화면은 서버가 고른 견본으로 열고, 견본이 없으면 까닭을 알린다
 * 실행: npm run test:js. 그려진 화면은 브라우저에서 본다
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (name) => fs.readFileSync(path.join(__dirname, `../../public/assets/builder/js/editor/${name}.js`), 'utf8');

function open(info) {
    const urls = [];
    const fetched = [];
    const ResizeObserver = class { observe() {} };
    const { EditorPreview } = vm.runInNewContext(`${read('EditorDraft')}\n${read('EditorPreview')}; ({ EditorPreview })`, {
        ResizeObserver, URLSearchParams, getApiAuthHeaders: () => ({}), fetch: async (url) => { fetched.push(url); return { ok: false }; },
    });
    const frame = { parentElement: {}, hidden: false, contentDocument: null, addEventListener() {}, contentWindow: { location: { replace: (url) => urls.push(url) } } };
    const note = { replaceChildren(text) { this.text = text; } };
    const text = { note_file: '원본.', note_draft: '초안.', note_no_file: '아직.', note_no_sample: '{name} 없음. {name} 공개', note_sample: '견본 {name}.' };
    const preview = new EditorPreview({ frame, note, info: { site: 'http://x', class: 'board', method: 'index', isPublic: true, sample: null, ...info }, text });
    return { preview, urls, fetched, note, frame };
}
const screen = (title) => ({ sections: [], widgets: [{ id: 'a', settings: { title } }] });

test('번호 없이 열리는 화면의 주소는 그대로다', async () => {
    const { preview, urls, fetched, note } = open({});
    preview.show(null);
    preview.isLoading = false;
    preview.show(7);
    preview.isLoading = false;
    preview.update(7, screen('가'), screen('나'));
    assert.deepStrictEqual([urls, fetched, note.text], [['http://x/board/index', 'http://x/board/index?draft=7'], ['http://x/board/fragment/index/a?draft=7'], '초안.']);
});

test('견본의 번호를 화면은 주소에, 블록 조각은 key 로 보낸다', async () => {
    const { preview, urls, fetched, note } = open({ sample: { key: '가 1', name: '게시판' } });
    preview.show(null);
    assert.strictEqual(note.text, '원본. 견본 게시판.');
    preview.isLoading = false;
    preview.show(7);
    preview.isLoading = false;
    preview.update(7, screen('가'), screen('나'));
    const key = encodeURIComponent('가 1');
    assert.deepStrictEqual(urls, [`http://x/board/index/${key}`, `http://x/board/index/${key}?draft=7`]);
    assert.strictEqual(new URL(fetched[0]).searchParams.get('key'), '가 1');
});

test('공개된 자료가 없으면 아무 주소도 열지 않고 까닭을 알린다. 저장한 뒤에도 같다', async () => {
    const { preview, urls, fetched, note, frame } = open({ sample: { key: null, name: '게시글' } });
    preview.show(null);
    preview.show(7);
    preview.update(7, screen('가'), screen('나'));
    preview.update(7, screen('가'), { sections: [], widgets: [] });
    assert.deepStrictEqual([urls, fetched, note.text, frame.hidden], [[], [], '게시글 없음. 게시글 공개', true]);
});
