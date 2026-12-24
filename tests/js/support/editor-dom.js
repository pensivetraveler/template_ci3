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
    after(node) { this.parent.insertBefore(node, this.parent.children[this.parent.children.indexOf(this) + 1]); }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    toggleAttribute(name, isOn) { if(isOn) this.attributes[name] ??= ''; else delete this.attributes[name]; }
    addEventListener(name, run) { (this.listeners[name] ??= []).push(run); }
    fire(name, event = {}) { (this.listeners[name] ?? []).forEach((run) => run({ target: this, preventDefault() {}, stopPropagation() {}, ...event })); }
    click() { this.focus(); this.fire('click'); }
    focus() { document.activeElement = this; }
    get all() { return this.children.filter((node) => node instanceof Node).flatMap((node) => [node, ...node.all]); }
    contains(node) { return node !== null && (node === this || this.all.includes(node)); }
    matches(selector) {
        if(selector === '[type="radio"]:checked') return this.type === 'radio' && this.checked === true;
        return selector.startsWith('.') ? this.className.split(' ').includes(selector.slice(1)) : this.tag === selector;
    }
    closest(selector) { return this.matches(selector) ? this : this.parent?.closest(selector) ?? null; }
    querySelector(selector) {
        if(selector === ':scope > .editor-field:not([hidden])') return this.children.find((node) => node.matches('.editor-field') && !node.hidden) ?? null;
        return this.all.find((node) => selector.split(', ').some((item) => node.matches(item))) ?? null;
    }
}
const document = { activeElement: null, addEventListener() {}, createElement: (tag) => new Node(tag) };
const Option = function (text, value) { return Object.assign(new Node('option'), { text, value }); };

/** 스크립트의 클래스들. 이름은 파일 이름과 같다 */
function load(...names) {
    const code = names.map((name) => fs.readFileSync(path.join(__dirname, `../../../public/assets/builder/js/editor/${name}.js`), 'utf8')).join('\n');
    return vm.runInNewContext(`${code}; ({ ${names.join(', ')} })`, { document, Option, setTimeout, clearTimeout, console, URL });
}

/** vm 안에서 만든 값은 원형이 달라 deepStrictEqual 이 다르다고 본다 */
const plain = (value) => (value === undefined ? undefined : JSON.parse(JSON.stringify(value)));

const TEXT = new Proxy({
    required: '꼭', untitled: '제목 없음', item: '항목', item_name: '{name} {n}: {text}', item_add: '{name} 추가', place_only: '{n}번째', groups: {},
    live_moved: '{name} → {place}', live_added: '{name} + {place}', live_removed: '{name} 지움', live_duplicated: '{name} 복제', live_edge: '끝',
}, { get: (target, name) => target[name] ?? `<${String(name)}>` });

/** 블록 하나를 고른 속성 패널. 바뀔 때마다 편집 화면처럼 칸을 맞춘다 */
async function openPanel({ EditorDraft, EditorPanel }, blocks, settings, option = {}) {
    let panel = null;
    const said = [];
    const component = Object.keys(blocks)[0];
    const draft = new EditorDraft({
        request: async () => ({ status: 200, data: { draft_id: null, row_version: 0, screen: { seo: {}, sections: [], widgets: [{ id: 'a', component, settings }] } }, errors: [] }),
        blocks, setTimer: () => 1, clearTimer() {}, onEvent: (name) => { if(name === 'change') panel.refresh(); },
    });
    panel = new EditorPanel({ root: new Node('div'), title: new Node('h2'), draft, fields: { seo: {}, section: {} }, text: TEXT, getName: () => '블록', announce: (message) => said.push(message), ...option });
    await draft.open();
    document.activeElement = null;
    panel.show({ type: 'widget', id: 'a' });
    const find = (name) => panel.fields.find((field) => field.name === name);
    return { draft, panel, said, find, settings: () => plain(draft.widget('a').settings) };
}

module.exports = { Node, document, load, plain, openPanel };
