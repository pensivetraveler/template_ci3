/**
 * 엑셀 가져오기 블록 (빌더-173): 파일의 내용은 글자로만 들어가고, 블록마다 자기 표·자기 API 만 쓰고, 지우면 이벤트·요청이 남지 않는다
 * 실행: npm run test:js (브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');
const escapeHtml = read('app-page-utils.js').match(/function escapeHtml[\s\S]*?\n\}/)[0];
const tick = () => new Promise((resolve) => setImmediate(resolve));

/** 표를 만들고 찾는 데 필요한 만큼의 요소. HTML 로 넣으려 하면 실패한다 */
class Node {
    constructor(tag, attributes = {}, children = []) {
        Object.assign(this, { tag, attributes: { ...attributes }, children: [], parent: null, text: '', style: {}, value: '', disabled: false });
        this.append(...children);
        this.classList = {
            values: () => this.className.split(' ').filter(Boolean),
            contains: (name) => this.classList.values().includes(name),
            add: (name) => { if(!this.classList.contains(name)) this.className = [...this.classList.values(), name].join(' '); },
            replace: (from, to) => { this.className = this.classList.values().map((name) => name === from ? to : name).join(' '); },
            toggle: (name, on) => { this.className = this.classList.values().filter((item) => item !== name).concat(on ? name : []).join(' '); },
        };
    }
    set innerHTML(html) { throw new Error(`HTML 로 넣음: ${html}`); }
    insertAdjacentHTML(position, html) { this.innerHTML = html; }
    get className() { return this.attributes.class ?? ''; }
    set className(value) { this.attributes.class = value; }
    get dataset() { return { widget: this.attributes['data-widget'] }; }
    get textContent() { return this.text + this.children.map((child) => child.textContent).join(''); }
    set textContent(value) { this.children = []; this.text = String(value); }
    get cellIndex() { return this.parent.children.indexOf(this); }
    get nextElementSibling() { return this.parent.children[this.cellIndex + 1] ?? null; }
    getAttribute(name) { return this.attributes[name] ?? null; }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    toggleAttribute(name, on) { if(on) this.attributes[name] = ''; else delete this.attributes[name]; }
    append(...nodes) { nodes.forEach((node) => { node.parent = this; this.children.push(node); }); }
    replaceChildren(...nodes) { this.children = []; this.append(...nodes); }
    remove() { this.parent.children = this.parent.children.filter((node) => node !== this); this.parent = null; }
    contains(node) { return node === this || (!!node?.parent && this.contains(node.parent)); }
    focus() {}
    blur() {}
    matches(selectors) {
        return selectors.split(', ').some((selector) => {
            const not = selector.match(/:not\(\.([\w-]+)\)/)?.[1];
            if(not && this.classList.contains(not)) return false;
            const rest = selector.replace(/:not\(.*?\)/, '');
            const tag = rest.match(/^\w+/)?.[0];
            return (!tag || tag === this.tag)
                && [...rest.matchAll(/\.([\w-]+)/g)].every(([, name]) => this.classList.contains(name))
                && [...rest.matchAll(/\[([\w-]+)(?:="((?:\\.|[^"\\])*)")?\]/g)].every(([, name, value]) => (name === 'value' ? this.value : this.attributes[name]) !== undefined && (value === undefined || (name === 'value' ? this.value : this.attributes[name]) === value));
        });
    }
    closest(selector) { return this.matches(selector) ? this : this.parent?.closest(selector) ?? null; }
    querySelectorAll(selector) { return this.children.flatMap((child) => [...(child.matches(selector) ? [child] : []), ...child.querySelectorAll(selector)]); }
    querySelector(selector) { return this.querySelectorAll(selector)[0] ?? null; }
}

const HEADERS = [{ field: 'name', label: '이름', required: true }, { field: 'memo', label: '메모', required: false }];

function load(widgets) {
    const state = { requests: [], alerts: [], readers: [] };
    const elements = {};
    const handlers = [];
    const part = (tag, name, children) => new Node(tag, { 'data-excel': name }, children);
    Object.keys(widgets).forEach((id) => {
        elements[id] = new Node('div', { 'data-widget': id }, [
            ...['row-count', 'error-count'].map((name) => part('span', name)),
            ...['find-error', 'submit', 'reset'].map((name) => part('button', name)),
            part('a', 'reset-sample'), part('input', 'file'),
            part('table', 'table', [new Node('tbody', {}, [new Node('tr', { class: 'no-result' })])]),
        ]);
    });
    const document = {
        createElement: (tag) => new Node(tag),
        querySelector: (selector) => Object.values(elements).find((element) => element.matches(selector)) ?? null,
    };
    const $ = (target) => {
        if(typeof target === 'function') return null;
        const chain = {
            on(name, selector, handler) {
                const [type, ...spaces] = name.split('.');
                handlers.push({ target, type, spaces, ...(handler ? { selector, handler } : { handler: selector }) });
                return chain;
            },
            off(name) {
                const spaces = name.split('.').filter(Boolean);
                for(let i = handlers.length - 1; i >= 0; i--) if(handlers[i].target === target && spaces.every((space) => handlers[i].spaces.includes(space))) handlers.splice(i, 1);
                return chain;
            },
        };
        return chain;
    };
    $.ajax = (option) => {
        const request = new Promise((resolve, reject) => Object.assign(option, { resolve, reject }));
        request.abort = () => { option.aborted = true; option.reject({ status: 0 }); };
        state.requests.push(option);
        return request;
    };
    const context = {
        console: { ...console, error() {} }, $, document, setTimeout,
        CSS: { escape: (value) => value.replace(/["\\\]]/g, '\\$&') },
        FileReader: class {
            constructor() { state.readers.push(this); }
            readAsArrayBuffer(file) { this.file = file; }
            abort() { this.aborted = true; }
        },
        // 파일의 바이트 대신 행 배열을 그대로 돌려준다
        XLSX: { read: () => ({ SheetNames: ['a'], Sheets: { a: state.readers.at(-1).file.lines } }), utils: { sheet_to_json: (sheet) => sheet } },
        showAlert: (option) => state.alerts.push(option),
        getAjaxErrorMessage: (xhr) => xhr.responseJSON.msg,
        executeAjax: (option) => { const request = $.ajax(option); request.catch(() => option.error({ status: 0 })); return request; },
        reload() {},
        common: { WIDGETS: widgets, API_URI: '/api/screen' },
    };
    vm.runInNewContext([escapeHtml, ...['class/BuilderWidgets.js', 'class/BuilderExcelImport.js'].map(read)].join('\n') + '\nObject.assign(this, { BuilderWidgets });', context);

    /** 요소에서 문서로 올라가는 이벤트 */
    const fire = (type, target, more = {}) => {
        const event = { target, preventDefault() {}, ...more };
        [...handlers].filter((item) => item.type === type).sort((a, b) => (a.target === document) - (b.target === document)).forEach((item) => {
            if(item.target === document) return item.handler(event);
            const found = item.target.contains(target) ? target.closest(item.selector) : null;
            if(found) item.handler({ ...event, currentTarget: found });
        });
    };
    const open = (id, lines) => {
        const instance = BuilderWidgets.mountElement(elements[id]);
        const input = instance.part('file');
        input.files = [{ name: 'a.xlsx', lines }];
        fire('change', input);
        state.readers.at(-1).onload();
        return instance;
    };
    const { BuilderWidgets } = context;
    return { ...context, ...state, elements, handlers, fire, open };
}

const config = (more) => ({ component: 'block.excel-import', EXCEL_HEADERS: HEADERS, ...more });
const cell = (instance, row, column) => instance.body.children[row].children[column];
const texts = (instance) => instance.body.children.map((tr) => tr.children.map((td) => td.textContent));
const counts = (instance) => ['row-count', 'error-count'].map((name) => instance.part(name).textContent);
const isDisabled = (instance, name) => instance.part(name).getAttribute('disabled') !== null;
const ATTACK = '<img src=x onerror=alert(1)>"\'';

test('파일의 내용은 표에 글자로만 들어간다', () => {
    const { open } = load({ a: config() });
    const instance = open('a', [['메모', '이름'], [ATTACK, '<script>'], [], [null, 0]]);
    assert.deepStrictEqual(texts(instance), [['2', '<script>', ATTACK, '삭제'], ['4', '0', '', '삭제']], '헤더 이름으로 열을 찾고 빈 행은 뺀다');
    assert.strictEqual(cell(instance, 0, 2).querySelector('input').value, ATTACK);
    assert.deepStrictEqual([counts(instance), isDisabled(instance, 'submit')], [['2', '0'], false]);
});

test('오류 알림의 파일·서버 글자는 이스케이프한다', async () => {
    const { open, alerts, requests, fire } = load({ a: config() });
    open('a', [['이름', ATTACK]]);
    assert.strictEqual(alerts[0].html, '<p class="">허용되지 않는 컬럼이 포함되어있습니다: &lt;img src=x onerror=alert(1)&gt;&quot;&#39;</p>');
    open('a', [['메모']]);
    assert.match(alerts[1].html, /필수 컬럼이 없습니다: 이름/);

    const instance = open('a', [['이름'], ['가'], ['나']]);
    fire('click', instance.part('submit'));
    const error = (more) => ({ param: 'name', value: 3, msg: ATTACK, ...more });
    requests[0].reject({ status: 422, responseJSON: { errors: [error(), error({ param: ATTACK, value: ATTACK }), ...Array(5).fill(error())] } });
    await tick();
    assert.doesNotMatch(alerts[2].html, /<(?!\/?p\b)|<p class="[^"]*"[^>]/);
    assert.match(alerts[2].html, /3행 이름 : &lt;img/);
    assert.match(alerts[2].html, /외 2건/);
    assert.deepStrictEqual([cell(instance, 0, 1), cell(instance, 1, 1)].map((td) => td.classList.contains('edit-required')), [false, true]);
    assert.deepStrictEqual([counts(instance), isDisabled(instance, 'submit'), isDisabled(instance, 'find-error')], [['2', '1'], true, false]);
});

test('칸은 Enter·Tab 으로 확정하고 Esc·바깥 누르기로 되돌린다', () => {
    const { open, fire, requests } = load({ a: config() });
    const instance = open('a', [['이름', '메모'], ['', '']]);
    const [name, memo] = [cell(instance, 0, 1), cell(instance, 0, 2)];
    const type = (td, value) => { td.querySelector('input').value = value; fire('change', td.querySelector('input')); };
    assert.deepStrictEqual([counts(instance), isDisabled(instance, 'submit')], [['1', '1'], true]);

    fire('click', name);
    assert.deepStrictEqual([instance.editingCell === name, name.querySelector('input').disabled], [true, false]);
    type(name, ` ${ATTACK} `);
    fire('keyup', name, { key: 'Tab' });
    assert.deepStrictEqual([name.textContent, instance.editingCell === memo, isDisabled(instance, 'submit')], [ATTACK, true, false]);
    // 마지막 칸 다음은 삭제 버튼이라 고칠 칸이 없다
    fire('keyup', memo, { key: 'Tab' });
    assert.strictEqual(instance.editingCell, null);

    fire('click', name);
    name.querySelector('input').value = '버림';
    fire('keyup', name, { key: 'Escape' });
    fire('click', memo);
    memo.querySelector('input').value = '버림';
    fire('click', instance.part('row-count'));
    assert.deepStrictEqual([name.textContent, memo.textContent, instance.editingCell], [ATTACK, '', null]);
    assert.strictEqual(requests.length, 0, '칸을 고칠 때는 아무것도 보내지 않는다');

    fire('click', cell(instance, 0, 3).children[0]);
    assert.deepStrictEqual([counts(instance), isDisabled(instance, 'submit')], [['0', '0'], true]);
});

test('바깥을 눌러 값을 되돌리면 오류 표시도 함께 되돌린다', async () => {
    const { open, fire, requests } = load({ a: config() });
    const instance = open('a', [['이름'], [''], ['가']]);
    const [empty, filled] = [cell(instance, 0, 1), cell(instance, 1, 1)];
    const flags = () => [empty, filled].map((td) => td.classList.contains('edit-required'));
    // 브라우저는 바깥을 누르면 change 를 먼저, click 을 나중에 낸다
    const typeAndLeave = (td, value) => {
        fire('click', td);
        td.querySelector('input').value = value;
        fire('change', td.querySelector('input'));
        fire('click', instance.part('row-count'));
    };
    typeAndLeave(empty, '나');
    assert.deepStrictEqual([empty.textContent, flags(), counts(instance)[1], isDisabled(instance, 'submit')], ['', [true, false], '1', true]);
    typeAndLeave(filled, '');
    assert.deepStrictEqual([filled.textContent, flags(), counts(instance)[1]], ['가', [true, false], '1']);

    // 저장 응답을 기다리는 동안 고치던 칸
    const again = open('a', [['이름'], ['가']]);
    fire('click', again.part('submit'));
    fire('click', cell(again, 0, 1));
    requests[0].reject({ status: 422, responseJSON: { errors: [{ param: 'name', value: 2, msg: '틀림' }] } });
    await tick();
    fire('click', again.part('row-count'));
    assert.strictEqual(counts(again)[1], '1');
});

test('헤더에 없는 필드의 오류는 그 행의 칸을 고치면 지워진다', async () => {
    const { open, fire, requests } = load({ a: config() });
    const instance = open('a', [['이름'], ['가']]);
    fire('click', instance.part('submit'));
    requests[0].reject({ status: 422, responseJSON: { errors: [{ param: 'company_id', value: 2, msg: '틀림' }] } });
    await tick();
    const [row] = instance.body.children;
    assert.deepStrictEqual([row.classList.contains('edit-required'), isDisabled(instance, 'submit')], [true, true]);

    const name = cell(instance, 0, 1);
    fire('click', name);
    name.querySelector('input').value = '나';
    fire('change', name.querySelector('input'));
    fire('keyup', name, { key: 'Enter' });
    assert.deepStrictEqual([row.classList.contains('edit-required'), counts(instance)[1], isDisabled(instance, 'submit')], [false, '0', false]);
});

test('50행씩 모두 검증한 뒤 저장하고, 실패한 뒤에는 저장된 행을 다시 보내지 않는다', async () => {
    const { open, fire, requests, alerts, reload } = load({ a: config() });
    const instance = open('a', [['이름'], ...Array.from({ length: 60 }, (_, index) => [`n${index}`])]);
    const sent = () => { const { url, type, contentType, data } = requests.at(-1); return [url, type, contentType, JSON.parse(data).length]; };
    const answer = async (error) => { if(error) requests.at(-1).reject(error); else requests.at(-1).resolve({}); await tick(); };

    fire('click', instance.part('submit'));
    fire('click', instance.part('submit'));
    assert.deepStrictEqual([requests.length, isDisabled(instance, 'submit')], [1, true], '응답 전에 다시 눌러도 한 번');
    assert.deepStrictEqual(JSON.parse(requests[0].data)[0], { _row: 2, name: 'n0', memo: '' });
    assert.deepStrictEqual(sent(), ['/api/screen/validateExcel', 'POST', 'application/json', 50]);
    await answer();
    assert.deepStrictEqual(sent(), ['/api/screen/validateExcel', 'POST', 'application/json', 10]);
    await answer();
    assert.deepStrictEqual(sent(), ['/api/screen/uploadExcel', 'POST', 'application/json', 50]);
    await answer();
    await answer({ status: 500, responseJSON: { msg: '실패' } });
    assert.deepStrictEqual([alerts[0].text, isDisabled(instance, 'submit')], ['실패', false]);

    fire('click', instance.part('submit'));
    assert.deepStrictEqual(JSON.parse(requests.at(-1).data).map((row) => row._row), Array.from({ length: 10 }, (_, index) => index + 52));
    await answer();
    await answer();
    assert.deepStrictEqual([alerts[1].type, alerts[1].callback === reload, requests.length], ['success', true, 6]);
});

test('블록마다 자기 표와 자기 리소스의 API 만 쓴다', () => {
    const { open, fire, requests, BuilderWidgets, elements } = load({ a: config(), b: config({ CONTEXT: { API_URI: '/api/other' } }) });
    const a = BuilderWidgets.mountElement(elements.a);
    const b = open('b', [['이름'], ['가']]);
    assert.deepStrictEqual([counts(a), a.body.children[0].className], [['', ''], 'no-result']);
    fire('click', cell(b, 0, 1));
    fire('click', b.part('submit'));
    fire('click', a.part('reset-sample'));
    assert.deepStrictEqual(requests.map(({ url }) => url), ['/api/other/validateExcel', '/api/screen/deleteExcelFile']);
    fire('click', b.part('reset'));
    assert.deepStrictEqual([texts(b), counts(b), isDisabled(b, 'submit')], [[['파일을 업로드하세요']], ['0', '0'], true]);
});

test('지우면 이벤트·요청·읽던 파일이 남지 않고, 늦게 온 응답이 알리거나 이어서 저장하지 않는다', async () => {
    const { open, fire, requests, alerts, handlers, readers, BuilderWidgets, elements } = load({ a: config(), b: config() });
    BuilderWidgets.mountElement(elements.b);
    const count = handlers.length;
    const instance = open('a', [['이름'], ['가']]);
    // 파일을 다시 골라도 이벤트가 쌓이지 않는다
    open('a', [['이름'], ['나']]);
    assert.strictEqual(handlers.length, count * 2);

    fire('click', instance.part('submit'));
    fire('change', instance.part('file'));
    BuilderWidgets.unmount(elements.a);
    assert.deepStrictEqual([handlers.length, requests[0].aborted, readers.at(-1).aborted], [count, true, true], '다른 블록의 이벤트는 남는다');
    readers.at(-1).onload();
    await tick();
    assert.deepStrictEqual([alerts.length, requests.length, BuilderWidgets.get('a'), texts(instance)[0][1]], [0, 1, null, '나']);

    // 검증 응답이 이미 와 있던 경우에도 저장으로 넘어가지 않는다
    const again = open('a', [['이름'], ['다']]);
    fire('click', again.part('submit'));
    requests[1].resolve({});
    BuilderWidgets.unmount(elements.a);
    await tick();
    assert.deepStrictEqual([requests.length, alerts.length], [2, 0]);
});
