<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * API 의 세션과 토큰은 같은 회원·같은 로그인이어야 한다 (v3.0 감사 1영역)
 */
class SessionTokenTest extends ApiTestCase
{
    public function testOtherUsersTokenDoesNotWorkWithSession(): void
    {
        if (self::devMode()) $this->markTestSkipped('개발 모드는 API 키 검사를 끈다');
        [$a] = self::makeUser('USR003');
        [$b] = self::makeUser('USR003');
        $clientA = $this->login($a);
        $clientB = $this->login($b);

        $this->assertSame(200, $clientA->request('GET', '/admin/api/users')->status);
        $clientA->token = $clientB->token;
        $this->assertSame(401, $clientA->request('GET', '/admin/api/users')->status, 'A 세션 + B 토큰');
    }

    public function testSessionPushedOutByNewLoginIsRejected(): void
    {
        [$id] = self::makeUser('USR003');
        $old = $this->login($id);
        $new = $this->login($id);

        $this->assertSame(200, $new->request('GET', '/admin/api/users')->status);
        $old->token = $new->token;
        $this->assertSame(401, $old->request('GET', '/admin/api/users')->status, '밀려난 세션');
        $this->assertSame(401, $old->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD])->status, '키 없는 엔드포인트도');
    }

    public function testLoginRenewsSessionIdAndLogoutDropsToken(): void
    {
        [$id, $userId] = self::makeUser('USR003');
        $client = new ApiClient();
        $client->request('GET', '/admin/auth');
        $before = $client->cookies;
        $this->assertNotEmpty($before);
        $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD]);
        $this->assertNotSame($before, array_intersect_key($client->cookies, $before), '로그인 뒤 세션 ID 가 같으면 안 됨');

        $client->token = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $this->assertSame(200, $client->request('POST', '/admin/api/auth/logout')->status);
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user_token WHERE user_id = $userId"));
    }
}
