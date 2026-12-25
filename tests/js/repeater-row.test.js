/**
 * 폼의 반복 줄 (빌더-237): 저장된 줄의 삭제가 그 줄과 지우는 함수를 받고, 줄 안의 이미지에는 따로 지우는 버튼이 없다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const read = (file) => fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js', file), 'utf8');

/** 큰 파일에서 함수 하나만 꺼내 실행한다 */
function pick(source, name) {
    const start = source.indexOf(`function ${name}(`);
    assert.notStrictEqual(start, -1, name);
    return source.slice(start, source.indexOf('\n}\n', start) + 3);
}

test('확인 뒤 deleteRepeater 는 줄과 지우는 함수를 따로 받는다', () => {
    const calls = [];
    const context = {
        console,
        isObject: (value) => typeof value === 'object' && value !== null && !Array.isArray(value),
        isArray: Array.isArray,
        customErrorHandler: (error) => { throw error; },
        BuilderWidgets: { contextOf: () => ({ IDENTIFIER: 'product_id' }) },
        deleteRepeater: (...args) => calls.push(args),
    };
    const all = read('app-page-utils.js');
    // 확인을 누른 것처럼 showSwalAlert 의 끝부분과 같게 부른다
    context.showSwalAlert = (option) => { option.params.result = {}; context.callUserFunc(option.callback, option.params); };
    vm.runInNewContext(`${pick(all, 'callUserFunc')}\n${pick(read('app-page-form.js'), 'removeManualRepeaterRow')}`, context);

    let isRemoved = false;
    const wrap = { getAttribute: () => 'variant_id', setAttribute: () => {}, querySelectorAll: () => [] };
    const row = {
        closest: (selector) => (selector === 'form' ? { product_id: { value: '1' } } : wrap),
        querySelector: () => ({ value: '7' }),
        remove: () => { isRemoved = true; },
    };
    context.removeManualRepeaterRow(row);
    assert.strictEqual(calls.length, 1);
    assert.strictEqual(calls[0][0], row);
    assert.strictEqual(isRemoved, false);
    calls[0][1]();
    assert.strictEqual(isRemoved, true);
});

test('반복 줄 안의 이미지 목록에는 파일 삭제 버튼이 없다', () => {
    const context = { escapeHtml: String, common: { CURRENT_URI: '/x' } };
    for (const name of ['getListFileType', 'setFormListItemThumbnail']) vm.runInNewContext(pick(read('app-page-form.js'), name), context);
    const field = { field: 'image', form_attributes: {} };
    const item = { orig_name: 'a.png', file_link: '/a.png' };
    assert.match(context.setFormListItemThumbnail(field, item), /data-action="delete-file"/);
    assert.doesNotMatch(context.setFormListItemThumbnail({ ...field, group_attributes: { group_repeater: true } }, item), /delete-file/);
});
