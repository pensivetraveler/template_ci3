/**
 * 드롭존 칸(field.dropzone): 폼 안의 드롭존만 읽고, 초기화하면 고른 파일·기존 파일이 남지 않는다 (빌더-154)
 * 실행: npm run test:js (node 내장 시험 도구, 브라우저 없이 필요한 것만 흉내 낸다)
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

function load() {
    const source = fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js/app-page-field-types.js'), 'utf8');
    const context = { common: { FIELD_JS: { 'custom.dropzone': 'field.dropzone' } }, Dropzone: { instances: [] }, console };
    context.window = context;
    vm.runInNewContext(source + '\nthis.BuilderFieldTypes = BuilderFieldTypes;', context);
    return context;
}

function makeForm(...elements) {
    return { contains: (node) => elements.includes(node), querySelectorAll: () => elements };
}

function makeDropzone(field, ...files) {
    return {
        element: { getAttribute: () => field },
        files,
        existingFile: null,
        events: [],
        removeAllFiles() { this.files = []; },
        emit(name) { this.events.push(name); },
    };
}

function readForm(context, form) {
    const sent = [];
    context.BuilderFieldTypes.read(form, { append: (name, file) => sent.push([name, file]) });
    return sent;
}

test('저장 요청에는 그 폼의 드롭존 파일만 들어간다', () => {
    const context = load();
    const mine = makeDropzone('thumbnail', 'a.png');
    const many = makeDropzone('files', 'b.png', 'c.png');
    const other = makeDropzone('thumbnail', 'other.png');
    context.Dropzone.instances = [other, mine, many];

    assert.deepStrictEqual(readForm(context, makeForm(mine.element, many.element)), [
        ['thumbnail', 'a.png'], ['files[0]', 'b.png'], ['files[1]', 'c.png'],
    ]);
    assert.deepStrictEqual(readForm(context, makeForm()), []);
});

test('폼을 초기화하면 고른 파일과 기존 파일 미리보기가 사라지고 다른 폼은 그대로다', () => {
    const context = load();
    const mine = makeDropzone('thumbnail', 'a.png');
    const other = makeDropzone('thumbnail', 'other.png');
    let removed = 0;
    mine.existingFile = { previewElement: { remove: () => { removed++; } } };
    context.Dropzone.instances = [other, mine];
    const form = makeForm(mine.element);

    context.BuilderFieldTypes.run('reset', form);

    assert.deepStrictEqual(readForm(context, form), []);
    assert.strictEqual(removed, 1);
    assert.strictEqual(mine.existingFile, null);
    assert.deepStrictEqual(mine.events, ['reset']);
    assert.deepStrictEqual(other.files, ['other.png']);
});
