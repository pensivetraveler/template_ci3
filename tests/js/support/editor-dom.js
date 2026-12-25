/**
 * 편집 화면의 입력(EditorList·EditorLink·EditorData·EditorRichText)을 브라우저 없이 시험할 때 쓰는 요소.
 * 스크립트가 쓰는 만큼만 흉내 낸다. 진짜 초점·quill·한글 입력은 브라우저에서 본다
 */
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
        const set = (name, isOn) => { this.className = [...this.className.split(' ').filter((item) => item && item !== name), ...(isOn ? [name] : [])].join(' '); };
        return { add: (name) => set(name, true), toggle: set };
    }
    /** 패널의 뿌리(openPanel)까지 이어져 있나 */
    get isConnected() { return this.isRoot ?? this.parent?.isConnected ?? false; }
    append(...nodes) {
        nodes.forEach((node) => {
            if(node instanceof Node) {
                node.remove();
                node.parent = this;
            }
            this.children.push(node);
        });
    }
    /** 요소를 떼면 브라우저처럼 그 안의 초점이 사라진다 */
    remove() {
        if(!this.parent) return;
        if(this.contains(document.activeElement)) document.activeElement = null;
        this.parent.children = this.parent.children.filter((node) => node !== this);
        this.parent = null;
    }
    replaceChildren(...nodes) {
        [...this.children].forEach((node) => { if(node instanceof Node) node.remove(); });
        this.children = [];
        this.text = '';
        this.append(...nodes);
    }
    insertBefore(node, next) {
        this.append(node);
        if(next) this.children.splice(this.children.indexOf(next), 0, this.children.pop());
    }
    before(node) { this.parent.insertBefore(node, this); }
    after(node) { this.parent.insertBefore(node, this.parent.children[this.parent.children.indexOf(this) + 1]); }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    toggleAttribute(name, isOn) { if(isOn) this.attributes[name] ??= ''; else delete this.attributes[name]; }
    addEventListener(name, run, options) {
        (this.listeners[name] ??= []).push(run);
        // base/js/common.js 가 바꾼 addEventListener 처럼 true 는 버린다
        if({ ...options }.capture) (this.captured ??= []).push(name);
    }
    fire(name, event = {}) { (this.listeners[name] ?? []).forEach((run) => run({ target: this, preventDefault() {}, stopPropagation() {}, ...event })); }
    click() { this.focus(); this.fire('click'); }
    focus() { document.activeElement = this; }
    scrollIntoView() { document.scrolledTo = this; }
    get all() { return this.children.filter((node) => node instanceof Node).flatMap((node) => [node, ...node.all]); }
    contains(node) { return node !== null && (node === this || this.all.includes(node)); }
    matches(selector) {
        if(selector === '[type="radio"]:checked') return this.type === 'radio' && this.checked === true;
        return selector.startsWith('.') ? this.className.split(' ').includes(selector.slice(1)) : this.tag === selector;
    }
    closest(selector) { return selector.split(', ').some((item) => this.matches(item)) ? this : this.parent?.closest(selector) ?? null; }
    querySelector(selector) {
        if(selector === ':scope > .editor-field:not([hidden])') return this.children.find((node) => node.matches('.editor-field') && !node.hidden) ?? null;
        return this.all.find((node) => selector.split(', ').some((item) => node.matches(item))) ?? null;
    }
}
const document = { activeElement: null, addEventListener() {}, createElement: (tag) => new Node(tag) };
const Option = function (text, value) { return Object.assign(new Node('option'), { text, value }); };

/** EditorRichText.read() 가 보는 만큼의 HTML 문서. 닫는 태그가 짝이 맞는 글만 읽는다 */
class HtmlNode {
    childNodes = [];
    constructor(tagName, attributes = {}, parentNode = null) { Object.assign(this, { nodeType: 1, tagName: tagName.toUpperCase(), attributes, parentNode }); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    getAttributeNames() { return Object.keys(this.attributes); }
    closest(name) { return this.tagName === name.toUpperCase() ? this : this.parentNode?.closest(name) ?? null; }
    get textContent() { return this.childNodes.map((node) => node.textContent).join(''); }
}
function parseHtml(html) {
    const decode = (text) => text.replace(/&(\w+);/g, (all, name) => ({ lt: '<', gt: '>', quot: '"', amp: '&', nbsp: '\u00a0' })[name]);
    const body = new HtmlNode('body');
    let node = body;
    for(const [token, close, tag, attributes] of html.matchAll(/<!--[\s\S]*?-->|<(\/?)([\w:]+)((?:\s+[\w-]+(?:="[^"]*")?)*)\s*\/?>|[^<]+/g)) {
        if(token.startsWith('<!--')) node.childNodes.push({ nodeType: 8, textContent: '' });
        else if(tag === undefined) node.childNodes.push({ nodeType: 3, nodeValue: decode(token), textContent: decode(token) });
        else if(close) node = node.parentNode;
        else {
            const child = new HtmlNode(tag, Object.fromEntries([...attributes.matchAll(/([\w-]+)(?:="([^"]*)")?/g)].map(([, name, value = '']) => [name, decode(value)])), node);
            node.childNodes.push(child);
            if(!/^(br|img|hr|meta|input)$/i.test(tag)) node = child;
        }
    }
    return body;
}

/** 값만 지니는 quill. 사람이 친 것은 type(ops) */
class Quill {
    static import() { return class {}; }
    static register() {}
    handlers = {};
    history = { clear() {}, cutoff() {} };
    selection = { getRange: () => [null], savedRange: null };
    constructor(node) {
        this.root = new Node('div');
        node.append(this.root);
        this.setContents([{ insert: '\n' }]);
        Quill.last = this;
    }
    on(name, run) { this.handlers[name] = run; }
    setContents(ops, from = 'api') {
        this.ops = ops;
        if(from === 'user') this.handlers['text-change']({}, {}, from);
    }
    getContents() { return { ops: this.ops }; }
    getLength() { return this.ops.reduce((sum, { insert }) => sum + (insert.length ?? 1), 0); }
    getSelection() { return { index: 0, length: this.getLength() - 1 }; }
    setSelection() {}
    getFormat() { return {}; }
    hasFocus() { return this.root === document.activeElement; }
    focus() { this.root.focus(); }
    type(ops) {
        this.focus();
        this.setContents(ops, 'user');
    }
}

/** 스크립트의 클래스들. 이름은 파일 이름과 같다. EditorSite 와 EditorPublish 는 그 파일이 바꿔 끼우는 { Draft, Tree, Preview, Panel } */
function load(...names) {
    const DOMParser = class { parseFromString(html) { return { body: parseHtml(html) }; } };
    const code = names.map((name) => fs.readFileSync(path.join(__dirname, `../../../public/assets/builder/js/editor/${name}.js`), 'utf8')).join('\n');
    return vm.runInNewContext(`${code}; ({ ${names.filter((name) => !['EditorSite', 'EditorPublish'].includes(name)).join(', ')}, ...common.EDITOR_PARTS })`, { common: {}, matchMedia: () => ({ matches: document.isNarrow === true }), document, Option, DOMParser, Quill, setTimeout, clearTimeout, console, URL, AbortController });
}

/** vm 안에서 만든 값은 원형이 달라 deepStrictEqual 이 다르다고 본다 */
const plain = (value) => (value === undefined ? undefined : JSON.parse(JSON.stringify(value)));

const TEXT = new Proxy({
    required: '꼭', untitled: '제목 없음', item: '항목', item_name: '{name} {n}: {text}', item_add: '{name} 추가', place_only: '{n}번째', groups: {},
    live_moved: '{name} → {place}', live_added: '{name} + {place}', live_removed: '{name} 지움', live_duplicated: '{name} 복제', live_edge: '끝', link_now: '지금 {url}',
}, { get: (target, name) => target[name] ?? `<${String(name)}>` });

/** 블록 하나를 고른 속성 패널. 바뀔 때마다 편집 화면처럼 칸을 맞춘다 */
async function openPanel({ EditorDraft, EditorImage, EditorPanel }, blocks, settings, option = {}) {
    let panel = null;
    const said = [];
    const component = Object.keys(blocks)[0];
    const draft = new EditorDraft({
        request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: { seo: {}, sections: [], widgets: [{ id: 'a', component, settings }] } }, errors: [] }),
        blocks, setTimer: () => 1, clearTimer() {}, onEvent: (name) => { if(name === 'change') panel.refresh(); },
    });
    const images = EditorImage && new EditorImage({ info: { image: { max_bytes: 100, extensions: ['png'] }, site: '' }, text: TEXT, announce: (message) => said.push(message) });
    panel = new EditorPanel({ images, root: Object.assign(new Node('div'), { isRoot: true }), title: new Node('h2'), draft, fields: { seo: {}, section: {} }, text: TEXT, getName: () => '블록', announce: (message) => said.push(message), ...option });
    await draft.open();
    document.activeElement = null;
    panel.show({ type: 'widget', id: 'a' });
    const find = (name) => panel.fields.find((field) => field.name === name);
    return { draft, panel, said, find, settings: () => plain(draft.widget('a').settings) };
}

module.exports = { Node, Quill, document, parseHtml, load, plain, openPanel };
