/**
 * 시각 빌더의 속성 패널과 블록 패널 (빌더-223): 묶음, 보일 조건, 입력 종류, 이름, 구역의 이름
 * 실행: npm run test:js. 브라우저 대신 아래 Node 가 쓰는 만큼만 흉내 낸다
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

class Node {
    children = [];
    parent = null;
    dataset = {};
    attributes = {};
    listeners = {};
    className = '';
    hidden = false;
    value = '';
    validity = { badInput: false };
    text = '';
    constructor(tag) { this.tag = tag; }
    get textContent() { return this.text + this.children.map((node) => node.textContent ?? node).join(''); }
    set textContent(text) { this.children = []; this.text = text; }
    get childElementCount() { return this.children.length; }
    get classList() {
        const names = () => this.className.split(' ').filter(Boolean);
        return { add: (name) => { this.className += ` ${name}`; }, toggle: (name, isOn) => { this.className = [...names().filter((item) => item !== name), ...(isOn ? [name] : [])].join(' '); } };
    }
    append(...nodes) { nodes.forEach((node) => { if(node instanceof Node) node.parent = this; this.children.push(node); }); }
    replaceChildren(...nodes) { this.children = []; this.text = ''; this.append(...nodes); }
    insertBefore(node, next) { this.append(node); if(next) this.children.splice(this.children.indexOf(next), 0, this.children.pop()); }
    after(node) { this.parent.insertBefore(node, this.parent.children[this.parent.children.indexOf(this) + 1]); }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    toggleAttribute(name, isOn) { if(isOn) this.attributes[name] ??= ''; else delete this.attributes[name]; }
    addEventListener(name, run) { (this.listeners[name] ??= []).push(run); }
    fire(name) { (this.listeners[name] ?? []).forEach((run) => run({ target: this })); }
    focus() { Node.document.activeElement = this; }
    get all() { return this.children.filter((node) => node instanceof Node).flatMap((node) => [node, ...node.all]); }
    contains(node) { return node === this || this.all.includes(node); }
    matches(selector) {
        if(selector === '[type="radio"]:checked') return this.type === 'radio' && this.checked;
        return selector.startsWith('.') ? this.className.split(' ').includes(selector.slice(1)) : this.tag === selector;
    }
    closest(selector) { return this.matches(selector) ? this : this.parent?.closest(selector) ?? null; }
    querySelector(selector) {
        if(selector === ':scope > .editor-field:not([hidden])') return this.children.find((node) => node.matches('.editor-field') && !node.hidden) ?? null;
        return this.all.find((node) => selector.split(', ').some((item) => node.matches(item))) ?? null;
    }
}
const document = Node.document = { activeElement: null, addEventListener() {}, createElement: (tag) => new Node(tag) };
const Option = function (text, value) { return Object.assign(new Node('option'), { text, value }); };
const DOMParser = class { parseFromString(html) { return { body: { textContent: html.replace(/<[^>]*>/g, '') } }; } };

const read = (name) => fs.readFileSync(path.join(__dirname, `../../public/assets/builder/js/editor/${name}.js`), 'utf8');
const { EditorDraft, EditorTree, EditorImage, EditorPanel } = vm.runInNewContext(`${['EditorDraft', 'EditorTree', 'EditorImage', 'EditorPanel'].map(read).join('\n')}; ({ EditorDraft, EditorTree, EditorImage, EditorPanel })`, { document, Option, DOMParser, setTimeout, clearTimeout, console });
// 되풀이해 저장하지 않게
const never = { setTimer: () => 1, clearTimer() {} };

const TEXT = new Proxy({
    section: '구역 {n}', section_named: '구역 {n} · {name}', place: '{section}의 {n}번째', untitled: '제목 없음', add_section: '구역', add_section_help: '띠', not_ready: '아직', required: '꼭',
    groups: { content: '내용', data: '자료', style: '모양', advanced: '드물게 쓰는 값' }, section_options: { width: {} },
}, { get: (target, name) => target[name] ?? `<${String(name)}>` });

const BLOCKS = {
    'block.image': {
        title: '이미지', description: '한 장', sample: { src: '/a.svg', alt: '예시' },
        props: {
            src: { type: 'string', url_ref: 'image', required: true }, alt: { type: 'lang', required: true }, link: { type: 'string' }, new_tab: { type: 'bool', default: false },
            ratio: { type: 'string', enum: ['', '1x1', '4x3', '16x9', '21x9'], default: '' }, card: { type: 'int', enum: [1, 2, 3], default: 3 }, width: { type: 'int', min: 1, max: 100 },
            memo: { type: 'string' }, limit: { type: 'int' }, bind: { type: 'object' },
        },
        labels: { src: { label: '이미지 주소' }, alt: { error: '설명을 적으세요' }, card: { options: { 1: '1장' } } },
        controls: {
            groups: { content: ['src', 'alt', 'link', 'new_tab'], data: ['limit', 'bind'], style: ['ratio', 'card'], advanced: ['width'] },
            show_if: { new_tab: 'link', limit: 'bind' }, inputs: { memo: 'textarea' },
        },
    },
    'block.record': { title: '자료 한 건', description: '', props: { level: { type: 'string', enum: ['h1', 'h2'] } }, labels: [], controls: null, sample: null },
};

async function open(widgets, sections = [], resources = undefined) {
    const draft = new EditorDraft({ request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: { seo: {}, sections, widgets } }, errors: [] }), blocks: BLOCKS, ...never });
    await draft.open();
    const tools = { querySelector: () => new Node('button') };
    const pane = new Node('div');
    const root = new Node('ul');
    pane.append(root);
    const adder = new Node('div');
    const tree = new EditorTree({ root, tools, adder, draft, text: TEXT, announce() {}, resources, onSelect() {}, onEnter() {} });
    tree.focus = () => {};
    const images = new EditorImage({ info: { image: { extensions: ['png'] } }, text: TEXT, announce() {} });
    const panel = new EditorPanel({ images, root: new Node('div'), title: new Node('h2'), draft, fields: { seo: {}, section: {} }, text: TEXT, getName: (item) => tree.getName(item) });
    document.activeElement = null;
    const find = (name) => panel.fields.find((field) => field.name === name);
    const input = (name) => find(name).box.querySelector('input, select, textarea');
    const type = (name, value) => {
        input(name).focus();
        Object.assign(input(name), typeof value === 'boolean' ? { checked: value } : { value });
        input(name).fire(typeof value === 'boolean' ? 'change' : 'input');
        panel.refresh();
    };
    return { draft, tree, panel, adder, find, input, type, settings: () => draft.screen.widgets[0].settings };
}
const image = (settings = {}) => ({ id: 'a', component: 'block.image', settings: { src: '/a.svg', alt: '가', ...settings } });
const show = async (settings) => {
    const editor = await open([image(settings)]);
    editor.panel.show({ type: 'widget', id: 'a' });
    return editor;
};

test('controls 의 묶음 차례로 보이고, 적지 않은 칸은 접힌 묶음에 모은다', async () => {
    const { panel, find, input } = await show({ old: 'x' });
    assert.deepStrictEqual([...panel.parts].map((part) => [part.tag, part.children[0].textContent, part.hidden]), [
        ['div', '내용', false], ['div', '자료', true], ['div', '모양', false], ['details', '드물게 쓰는 값', false], ['div', '<position>', false],
    ]);
    assert.ok(['width', 'memo', 'old'].every((name) => panel.parts[3].contains(find(name).box)));
    assert.strictEqual(find('src').box.children[0].textContent, '이미지 주소 (꼭)');
    assert.strictEqual(find('memo').box.children[0].textContent, 'memo', '이름이 없으면 prop 이름');
    assert.deepStrictEqual([input('src').tag, input('memo').tag, input('width').type], ['input', 'textarea', 'number']);
});

test('이미지 주소 칸에는 올리기와 고르기가 붙고, 주소는 그대로 적을 수 있다', async () => {
    const { panel, find, input, type, settings } = await show();
    const buttons = find('src').box.all.filter((node) => node.tag === 'button').map((node) => node.textContent);
    assert.deepStrictEqual(buttons, ['<image_upload>', '<image_pick>']);
    assert.strictEqual(find('link').box.querySelector('button'), null);
    type('src', 'https://example.com/a.png');
    assert.strictEqual(settings().src, 'https://example.com/a.png');
    // 오류는 파일 칸이 아니라 주소 칸에 붙는다
    panel.showErrors([{ kind: 'widget', id: 'a', prop: 'src', message: 'x' }]);
    assert.deepStrictEqual([input('src').type, input('src').getAttribute('aria-invalid')], ['text', 'true']);
});

test('조건이 맞지 않는 칸은 숨기되 값은 지우지 않는다', async () => {
    const { find, type, settings } = await show({ link: '/x', new_tab: true });
    assert.strictEqual(find('new_tab').box.hidden, false);
    type('link', '');
    assert.strictEqual(find('new_tab').box.hidden, true);
    assert.strictEqual(settings().new_tab, true);
    type('link', '/y');
    assert.strictEqual(find('new_tab').box.hidden, false);
});

test('초점이 있는 칸은 떠난 뒤에 숨기고, 숨기거나 보일 때 칸을 새로 만들지 않는다', async () => {
    const { draft, panel, find, input } = await show({ link: '/x' });
    const box = find('new_tab').box;
    input('new_tab').focus();
    draft.setSetting('a', 'link', undefined);
    panel.refresh();
    assert.strictEqual(box.hidden, false);
    input('src').focus();
    panel.refresh();
    assert.strictEqual(box.hidden, true);
    assert.strictEqual(find('new_tab').box, box);
});

test('숨긴 칸과 접힌 묶음의 값이 저장을 막으면 보이고, 고치는 동안 사라지지 않는다', async () => {
    const { panel, find, type, input } = await show({ limit: 3, width: 999 });
    assert.strictEqual(find('limit').box.hidden, true);
    const problem = (prop, code = '') => ({ kind: 'widget', id: 'a', prop, code, message: 'only with resource' });
    panel.showErrors([problem('limit'), problem('width', 'range')]);
    assert.deepStrictEqual([find('limit').box.hidden, panel.parts[1].hidden, panel.parts[3].open], [false, false, true]);
    panel.showErrors([]);
    type('src', '/b.svg');
    assert.strictEqual(find('limit').box.hidden, false);

    // 사용자가 다시 접은 것을 상태가 바뀔 때마다 펴지 않는다
    panel.showErrors([problem('width', 'range')]);
    panel.parts[3].open = false;
    panel.showErrors([problem('width', 'range')]);
    assert.strictEqual(panel.parts[3].open, false);
    panel.focus('width');
    assert.deepStrictEqual([panel.parts[3].open, document.activeElement === input('width')], [true, true]);
});

test('그 칸의 안내가 있으면 검사기의 영어 문구 대신 보인다', async () => {
    const { panel, find } = await show();
    panel.showErrors([{ kind: 'widget', id: 'a', prop: 'alt', message: 'needs a text' }, { kind: 'widget', id: 'a', prop: 'memo', message: 'bad' }]);
    assert.strictEqual(find('alt').error.textContent, '설명을 적으세요');
    assert.strictEqual(find('memo').error.textContent, '<error_value> (bad)');
});

test('고를 값이 넷 이하면 버튼 묶음, 넘으면 선택 칸. 정의의 값 그대로 넣는다', async () => {
    const { draft, panel, find, settings } = await show();
    assert.strictEqual(find('ratio').box.querySelector('select').children.length, 5);
    const radios = find('card').box.all.filter((node) => node.type === 'radio');
    assert.deepStrictEqual(radios.map((node) => [node.value, node.checked]), [['1', false], ['2', false], ['3', true]]);
    assert.deepStrictEqual(find('card').box.all.filter((node) => node.matches('.btn')).map((node) => node.textContent), ['1장', '2', '3']);
    radios[0].focus();
    radios[0].fire('change');
    assert.strictEqual(settings().card, 1);
    // 되돌리면 값과 초점이 함께 돌아온다
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual([radios.map((node) => node.checked), document.activeElement === radios[2]], [[false, false, true], true]);
});

test('스위치를 기본값으로 돌리면 적지 않은 것으로 둔다', async () => {
    const { type, settings } = await show({ link: '/x' });
    type('new_tab', true);
    assert.strictEqual(settings().new_tab, true);
    type('new_tab', false);
    assert.strictEqual('new_tab' in settings(), false);
});

test('글 없이 등록된 자료를 잇는 블록은 구조에서 자료의 이름으로 부른다', async () => {
    const widgets = [{ resource: 'lessons' }, { resource: 'lessons', title: '이번 달' }, { resource: 'gone' }].map((settings, n) => ({ id: `r${n}`, component: 'block.record', settings }));
    const names = ({ tree }) => widgets.map(({ id }) => tree.getName({ type: 'widget', id }));
    assert.deepStrictEqual(names(await open(widgets, [], { lessons: { title: '강좌' } })), ['자료 한 건: 강좌', '자료 한 건: 이번 달', '자료 한 건: 제목 없음']);
    // 고객사 단계에는 자료의 이름이 오지 않는다
    assert.strictEqual(names(await open(widgets))[0], '자료 한 건: 제목 없음');
});

test('controls 가 없는 블록: 넣을 수 없고, 이미 있으면 이름과 값을 보인다', async () => {
    const { draft, panel, tree, adder, find } = await open([{ id: 'r', component: 'block.record', settings: { level: 'h2', bind: { title: 'x' } } }]);
    assert.deepStrictEqual(adder.children.map((node) => node.children.map((item) => item.textContent)), [['이미지', '한 장'], ['구역', '띠']]);
    assert.strictEqual(tree.getName({ type: 'widget', id: 'r' }), '자료 한 건: 제목 없음');
    panel.show({ type: 'widget', id: 'r' });
    assert.strictEqual(panel.root.children[0].textContent, '아직');
    assert.match(find('bind').box.querySelector('pre').textContent, /"title": "x"/);
    assert.deepStrictEqual(JSON.parse(JSON.stringify(draft.widget('r').settings)), { level: 'h2', bind: { title: 'x' } });
});

test('새 블록은 정의의 견본 값으로 넣는다', async () => {
    const { draft, adder } = await open([]);
    adder.children[0].fire('click');
    assert.deepStrictEqual({ ...draft.screen.widgets[0].settings }, { src: '/a.svg', alt: '예시' });
});

test('구역은 차례와 처음 나오는 글로 부르고, 고치는 동안 고르는 칸의 이름도 바뀐다', async () => {
    const { tree, panel, type, input, draft } = await open([{ ...image({ alt: '회사' }), section: 'intro' }], [{ id: 'intro' }, { id: 'q7m2kd1' }]);
    assert.deepStrictEqual(['intro', 'q7m2kd1'].map((id) => tree.getName({ type: 'section', id })), ['구역 1 · 회사', '구역 2']);
    panel.show({ type: 'widget', id: 'a' });
    type('alt', '우리');
    assert.deepStrictEqual(input('section').children.map((node) => node.textContent), ['구역 1 · 우리', '구역 2']);
    assert.strictEqual(input('section').value, 'intro');
    assert.deepStrictEqual(JSON.parse(JSON.stringify(draft.screen.sections)), [{ id: 'intro' }, { id: 'q7m2kd1' }]);
});
