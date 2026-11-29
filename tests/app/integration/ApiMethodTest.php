<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 권한·범위 검사와 실제 실행이 같은 메서드를 보는지 (v3.0 감사 1영역)
 */
class ApiMethodTest extends ApiTestCase
{
    public function testMethodOverrideHeaderIsIgnored(): void
    {
        [, $userId] = self::makeUser('USR003');
        $sys = $this->systemAdmin();

        $response = $sys->request('GET', '/admin/api/users/'.$userId, [], [], ['X-HTTP-Method-Override: DELETE']);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame('N', TestDb::value("SELECT del_yn FROM tbl_user WHERE user_id = $userId"), '조회로 들어온 요청이 삭제를 실행하면 안 됨');

        $sys->request('POST', '/admin/api/users/'.$userId, ['_method' => 'delete']);
        $this->assertSame('N', TestDb::value("SELECT del_yn FROM tbl_user WHERE user_id = $userId"), '_method 로 삭제하면 안 됨');
    }

    public function testMethodNameCaseMustMatch(): void
    {
        $sys = $this->systemAdmin();
        $this->assertNotSame(404, $sys->request('GET', '/admin/api/users/checkDuplicate?field=id&value=nobody')->status);
        $this->assertSame(404, $sys->request('GET', '/admin/api/users/CHECKDUPLICATE?field=id&value=nobody')->status);
        $this->assertSame(404, $sys->request('GET', '/admin/api/users/checkduplicate?field=id&value=nobody')->status);
    }
}
