/**
 * 메뉴 권한 목록의 버튼: 누른 목록의 검색 폼·주소를 쓴다. 파트너 권한 화면(block.list)도 같은 함수다 (빌더-168)
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js/app-page-menu-auth.js'), 'utf8');

function load() {
    const calls = { ajax: [], alerts: [], registered: [], reloaded: 0 };
    const context = {
        BuilderWidgets: { register: (name) => calls.registered.push(name) },
        document: { querySelector: () => { throw new Error('document 에서 찾았다'); } },
        common: { API_URI: '/api/screen', API_PARAMS: { grade_cd: 'WRONG' } },
        getLocale: (text) => text,
        Swal: { fire: () => ({ then: (next) => next({ isConfirmed: true }) }) },
        showAlert: (options) => calls.alerts.push(options),
        executeAjax: (options) => calls.ajax.push(options),
        reload: () => {},
    };
    vm.runInNewContext(code, context);
    return { context, calls };
}

const list = (calls, api, value, params = {}) => ({
    filterElement: value === null ? null : { querySelector: () => ({ value }) },
    context: { API_URI: api, API_PARAMS: params },
    reload: () => { calls.reloaded++; },
});

test('기본 권한 채우기·초기화는 누른 목록의 값으로 부르고 그 목록만 다시 읽는다', () => {
    const { context, calls } = load();
    assert.deepStrictEqual(calls.registered, ['block.menu-auth']);

    context.fillDefaultAuth(null, { field: 'grade_cd' }, list(calls, '/api/menuAuth', 'USR002'));
    context.fillDefaultAuth(null, { field: 'partner_id' }, list(calls, '/api/partnerAuth', '3'));
    context.fillDefaultAuth(null, { field: 'grade_cd' }, list(calls, '/api/menuAuth', null, { grade_cd: 'USR001' }));
    assert.deepStrictEqual(calls.ajax.map((call) => [call.url, { ...call.data }]), [
        ['/api/menuAuth/fillDefault', { grade_cd: 'USR002' }],
        ['/api/partnerAuth/fillDefault', { partner_id: '3' }],
        ['/api/menuAuth/fillDefault', { grade_cd: 'USR001' }],
    ]);
    calls.ajax[0].success({ data: [{ filled: 2 }] });
    calls.alerts[0].callback();
    assert.strictEqual(calls.reloaded, 1);

    // 고르지 않았으면 부르지 않는다
    context.fillDefaultAuth(null, { field: 'partner_id' }, list(calls, '/api/partnerAuth', ''));
    assert.strictEqual(calls.ajax.length, 3);
    assert.strictEqual(calls.alerts[1].type, 'warning');

    context.resetMenuAuthDB(null, null, list(calls, '/api/partnerAuth', null));
    assert.strictEqual(calls.ajax[3].url, '/api/partnerAuth/reset');
});
