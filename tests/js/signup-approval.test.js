/**
 * 가입 승인 버튼 (빌더-107): 확인한 뒤에만 그 행의 회원으로 승인 요청을 보낸다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const code = fs.readFileSync(path.join(__dirname, '../../public/assets/admin/js/user_approvals_preset.js'), 'utf8');

async function click(isConfirmed) {
    const requests = [];
    const context = {
        common: { LOCALE: {} },
        getLocale: (key) => key,
        Swal: { fire: () => Promise.resolve({ isConfirmed }) },
        executeAjax: (options) => requests.push(options),
    };
    vm.runInNewContext(code, context);
    context.approveSignup({ getAttribute: () => '{"user_id":"7"}' }, null, { context: { API_URI: '/admin/api/userApprovals' } });
    await new Promise((resolve) => setImmediate(resolve));
    return requests;
}

test('확인하면 그 회원의 승인 요청을 보낸다', async () => {
    const [request, ...rest] = await click(true);
    assert.strictEqual(rest.length, 0);
    assert.strictEqual(request.url, '/admin/api/userApprovals/approve/7');
    assert.strictEqual(request.method, 'patch');
});

test('취소하면 보내지 않는다', async () => {
    assert.strictEqual((await click(false)).length, 0);
});
