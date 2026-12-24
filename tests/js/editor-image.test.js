/**
 * 시각 빌더의 이미지 칸 (빌더-224): 올린 이미지가 들어가는 곳, 함께 바뀌는 값, 초점, 실패의 안내. 고르기 창의 모양은 브라우저로 본다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const document = { activeElement: null, body: { name: 'body' } };
class Node {
    children = [];
    listeners = {};
    attributes = {};
    classes = new Set();
    isConnected = true;
    textContent = '';
    classList = { toggle: (name, isOn) => this.classes[isOn ? 'add' : 'delete'](name) };
    constructor(tag) { this.tag = tag; }
    append(...nodes) { this.children.push(...nodes); }
    after(node) { this.next = node; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    addEventListener(name, run) { this.listeners[name] = run; }
    fire(name) { return this.listeners[name](); }
    contains(node) { return node === this || this.children.some((child) => child.contains?.(node)); }
    querySelector() { return this.children[0]; }
    focus() { document.activeElement = this; }
}
const read = (name) => fs.readFileSync(path.join(__dirname, `../../public/assets/builder/js/editor/${name}.js`), 'utf8');
const { EditorDraft, EditorImage } = vm.runInNewContext(`${read('EditorDraft')}\n${read('EditorImage')}; ({ EditorDraft, EditorImage })`, { document, AbortController, AbortSignal, setTimeout: (run, delay) => setTimeout(run, delay).unref(), clearTimeout, console });

const TEXT = new Proxy({ image_added: '넣음 {name}', image_uploading: '올리는 중 {name}', image_busy: '바쁨 {name}', image_error_size: '큼 {max}', image_size_kept: '크기 {width}x{height}' }, { get: (all, name) => all[name] ?? `<${String(name)}>` });
const PROPS = { src: {}, alt: {}, link: {}, width: {}, height: {} };
const SAMPLE = { src: '/sample.svg', alt: '예시' };
const PHOTO = { url: '/public/uploads/pageImages/2026/a.png', name: 'a.png', width: 800, height: 600 };

/** 블록 a·b 가 있는 초안과, a 의 이미지 칸. answer 를 부르면 서버가 답한다 */
async function open(settings = SAMPLE, props = PROPS) {
    const widgets = ['a', 'b'].map((id) => ({ id, component: 'block.image', settings: { ...settings } }));
    const draft = new EditorDraft({ request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: { seo: {}, sections: [], widgets } } }), setTimer: () => 1, clearTimer() {} });
    await draft.open();
    const said = [];
    const images = new EditorImage({ info: { image: { max_bytes: 5242880, extensions: ['png'] }, site: '' }, text: TEXT, announce: (text, isShown) => said.push([text, Boolean(isShown)]) });
    const sent = [];
    images.request = (method, { file, signal }) => new Promise((resolve, reject) => {
        sent.push({ file, signal, answer: (answer) => { resolve(answer); return new Promise((done) => setTimeout(done)); }, fail: () => { reject(new Error('offline')); return new Promise((done) => setTimeout(done)); } });
    });
    images.measure = async (url) => images.sizes?.[url] ?? {};
    const alt = new Node('input');
    alt.select = () => { alt.isSelected = true; };
    const panel = {
        make: (tag, name, text = '') => Object.assign(new Node(tag), { textContent: text }),
        makeText: (name, schema, { get }) => {
            const box = new Node('div');
            const input = new Node('input');
            box.append(input);
            return { name, box, refresh: () => { input.value = get(); } };
        },
    };
    const show = (id) => {
        const field = images.makeField(panel, 'src', { url_ref: 'image' }, {
            label: '이미지', get: () => draft.widget(id)?.settings.src, set() {},
            image: { key: `${id}.src`, read: () => draft.widget(id)?.settings, write: (values) => draft.setSettings(id, values), props, sample: SAMPLE, focusAlt: () => alt.focus() },
        });
        const tools = field.box.children[0].next;
        const [upload, pick, file] = tools.children;
        field.box.append(tools);
        const choose = (name = 'a.png', size = 10) => { file.files = [{ name, size }]; file.fire('change'); };
        return { ...field, upload, pick, file, choose, status: () => tools.next.textContent };
    };
    document.activeElement = null;
    return { draft, images, said, sent, alt, show, settings: (id = 'a') => ({ ...draft.widget(id)?.settings }) };
}
const done = { status: 201, data: PHOTO };

test('올리면 주소와 원본 크기를 함께 넣고, 견본의 설명을 비우고, 설명 칸으로 간다. 되돌리기 한 번에 돌아온다', async () => {
    const { draft, sent, said, alt, show, settings } = await open();
    const field = show('a');
    field.upload.focus();
    field.choose();
    assert.deepStrictEqual([field.status(), field.upload.attributes['aria-disabled'], field.file.value], ['올리는 중 a.png', 'true', '']);
    await sent[0].answer(done);
    assert.deepStrictEqual(settings(), { src: PHOTO.url, alt: '', width: 800, height: 600 });
    assert.strictEqual(document.activeElement, alt);
    assert.ok(alt.isSelected);
    assert.strictEqual(field.status(), '넣음 a.png <image_alt_write>');
    assert.strictEqual(field.upload.attributes['aria-disabled'], 'false');
    assert.deepStrictEqual(said.map(([text]) => text), ['올리는 중 a.png', '넣음 a.png <image_alt_write>']);
    draft.undo();
    assert.deepStrictEqual(settings(), SAMPLE);
    field.refresh();
    assert.strictEqual(field.status(), '', '되돌린 이미지에는 맞지 않는 안내다');
});

test('사용자가 적은 설명은 두고 확인하게 한다. 링크가 있으면 견본의 설명도 남긴다(비우면 저장되지 않는다)', async () => {
    const mine = await open({ src: '/x.png', alt: '우리 건물' });
    const field = mine.show('a');
    field.choose();
    await mine.sent[0].answer(done);
    assert.deepStrictEqual([mine.settings().alt, field.status()], ['우리 건물', '넣음 a.png <image_alt_check>']);

    const linked = await open({ ...SAMPLE, link: '/about' });
    const other = linked.show('a');
    other.choose();
    await linked.sent[0].answer(done);
    assert.deepStrictEqual([linked.settings().alt, other.status()], ['예시', '넣음 a.png <image_alt_write>']);
});

test('원본 크기: 앞 이미지의 크기면 바꾸고, 사용자가 정한 값이면 두고 알린다', async () => {
    for(const [size, expected, note] of [[{ width: 40, height: 30 }, [800, 600], ''], [{ width: 40, height: 31 }, [40, 31], ' 크기 800x600'], [{ width: 40 }, [40, undefined], ' 크기 800x600']]) {
        const { images, sent, show, settings } = await open({ src: '/x.png', alt: '', ...size });
        images.sizes = { '/x.png': { width: 40, height: 30 } };
        const field = show('a');
        field.choose();
        await sent[0].answer(done);
        assert.deepStrictEqual([settings().width, settings().height], expected);
        assert.strictEqual(field.status(), `넣음 a.png <image_alt_write>${note}`);
    }
    // 크기와 설명이 없는 칸(로고)
    const logo = await open({ src: '/x.png' }, { src: {} });
    logo.show('a').choose();
    await logo.sent[0].answer(done);
    assert.deepStrictEqual(logo.settings(), { src: PHOTO.url });
    assert.strictEqual(document.activeElement, null);
});

test('올리는 동안 다른 블록을 골라도 처음 블록에 들어가고, 그 사이 고친 값과 초점은 그대로다', async () => {
    const { draft, sent, show, settings } = await open();
    const first = show('a');
    first.upload.focus();
    first.choose();
    first.box.isConnected = false;
    const second = show('b');
    assert.strictEqual(second.upload.attributes['aria-disabled'], 'true', '한 번에 하나');
    second.box.children[0].focus();
    draft.setSetting('a', 'alt', '새 설명');
    draft.setSetting('b', 'alt', '둘째');
    await sent[0].answer(done);
    assert.deepStrictEqual([settings('a').src, settings('a').alt, settings('b')], [PHOTO.url, '새 설명', { ...SAMPLE, alt: '둘째' }]);
    assert.strictEqual(document.activeElement, second.box.children[0]);
    // 돌아오면 안내가 남아 있다
    second.box.isConnected = false;
    assert.strictEqual(show('a').status(), '넣음 a.png <image_alt_check>');
});

test('블록이 지워졌으면 버리고 알린다. 초안을 새로 읽으면 올리던 것을 멈춘다', async () => {
    const { draft, images, said, sent, show, settings } = await open();
    const field = show('a');
    field.choose();
    draft.removeWidget('a');
    field.box.isConnected = false;
    const before = JSON.stringify(draft.screen);
    await sent[0].answer(done);
    assert.strictEqual(JSON.stringify(draft.screen), before);
    assert.deepStrictEqual(said.at(-1), ['<image_target_gone>', true]);

    show('b').choose();
    images.cancel();
    assert.strictEqual(sent[1].signal.aborted, true);
    await sent[1].answer(done);
    assert.strictEqual(settings('b').src, '/sample.svg');
    assert.strictEqual(images.job, null);
    show('b').choose();
    images.cancel();
    const count = said.length;
    await sent[2].fail();
    assert.strictEqual(said.length, count, '멈춘 것은 실패로 알리지 않는다');
});

test('올리는 중에는 다시 올리지 않는다', async () => {
    const { said, sent, show } = await open();
    const field = show('a');
    field.choose();
    field.upload.fire('click');
    field.pick.fire('click');
    assert.strictEqual(sent.length, 1);
    assert.deepStrictEqual(said.slice(1).map(([text]) => text), ['바쁨 a.png', '바쁨 a.png']);
});

test('실패하면 값은 그대로이고 까닭을 칸에 적는다. 큰 파일은 보내지 않는다', async () => {
    const { sent, show, settings } = await open();
    const field = show('a');
    field.choose('big.png', 5242881);
    assert.deepStrictEqual([sent.length, field.status()], [0, '큼 5MB']);
    const cases = [[{ status: 422, type: 'type' }, '<image_error_type>'], [{ status: 422, type: 'pixels' }, '<image_error_pixels>'], [{ status: 422, type: 'broken' }, '<image_error_broken>'], [{ status: 422, type: 'invalid' }, '<image_error_failed>'],
        [{ status: 413 }, '큼 5MB'], [{ status: 404 }, '<image_error_denied>'], [{ status: 500, type: 'save' }, '<image_error_failed>'], [{ status: 200 }, '<image_error_failed>']];
    for(const [answer, text] of cases) {
        field.choose();
        await sent.at(-1).answer(answer);
        assert.strictEqual(field.status(), text);
        assert.strictEqual(field.upload.attributes['aria-disabled'], 'false');
    }
    field.choose();
    await sent.at(-1).fail();
    assert.strictEqual(field.status(), '<image_error_offline>');
    assert.deepStrictEqual(settings(), SAMPLE);
});
