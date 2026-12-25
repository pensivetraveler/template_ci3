<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * v3.0 태그 전 보안 결정 (사용자 2026-12-03, 빌더-94): 로그인 계정 열거, 중복 확인 횟수 제한, 자동 로그인 키 해시 저장,
 * 다른 사이트에서 온 세션 요청(CSRF) 거부, 운영의 설치 API 차단
 */
class SecurityDecisionTest extends ApiTestCase
{
    const LOGIN_FAILED = 4048;
    const WITHDRWAN_USER = 4032;

    public function testLoginDoesNotTellMissingAccountFromWrongPassword(): void
    {
        [$id] = self::makeUser('USR003');
        $client = new ApiClient();
        $missing = $client->request('POST', '/admin/api/auth/login', ['id' => 'nobody-'.uniqid(), 'password' => 'Xx1!wrongPw']);
        $wrong = $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => 'Xx1!wrongPw']);

        $this->assertSame(self::LOGIN_FAILED, $missing->code(), $missing->body);
        $this->assertSame(self::LOGIN_FAILED, $wrong->code(), $wrong->body);
        $this->assertSame($missing->status, $wrong->status);
        $this->assertSame($missing->json['msg'] ?? null, $wrong->json['msg'] ?? null);
    }

    public function testWithdrawnNoticeOnlyAfterCorrectPassword(): void
    {
        [$id] = self::makeUser('USR003', ['withdraw_yn' => 'Y']);
        $client = new ApiClient();
        $this->assertSame(self::LOGIN_FAILED, $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => 'Xx1!wrongPw'])->code());
        $this->assertSame(self::WITHDRWAN_USER, $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD])->code());
    }

    public function testDuplicateCheckIsRateLimited(): void
    {
        $client = new ApiClient();
        $statuses = [];
        for ($i = 0; $i < 31; $i++) {
            $statuses[] = $client->request('GET', '/admin/api/auth/idCheck?id=nobody'.$i)->status;
        }
        $this->assertNotSame(401, $statuses[0], implode(',', $statuses));
        $this->assertSame(401, end($statuses), '60초 30회를 넘으면 막혀야 함: '.implode(',', $statuses));
    }

    public function testAutologinKeyIsStoredAsHash(): void
    {
        [$id, $userId] = self::makeUser('USR001');
        $client = new ApiClient();
        $client->request('GET', '/admin/auth');
        $response = $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1]);
        $this->assertSame(200, $response->status, $response->body);

        $cookie = (string)($client->cookies['autologin'] ?? '');
        $this->assertNotSame('', $cookie, '자동 로그인 쿠키');
        $stored = (string)TestDb::value("SELECT aul_key FROM tbl_user_autologin WHERE user_id = $userId ORDER BY aul_id DESC LIMIT 1");
        $this->assertNotSame($cookie, $stored, 'DB 에 쿠키 원문이 있으면 안 됨');
        $this->assertSame(hash('sha256', $cookie), $stored);

        // 쿠키만 있는 새 브라우저는 자동 로그인된다
        $fresh = new ApiClient();
        $fresh->cookies = ['autologin' => $cookie];
        $this->assertSame(200, $fresh->request('GET', '/admin/myInfo')->status, '해시로 찾은 자동 로그인');

        // DB 값(해시)을 쿠키로 보내도 로그인되지 않는다 (자동 로그인되면 startUserSession 이 토큰을 새로 발급한다)
        $tokenBefore = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $thief = new ApiClient();
        $thief->cookies = ['autologin' => $stored];
        $thief->request('GET', '/admin/myInfo');
        $this->assertSame($tokenBefore, (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId"), 'DB 값으로는 자동 로그인되면 안 됨');
    }

    public function testCrossSiteSessionRequestIsRejected(): void
    {
        [$id] = self::makeUser('USR001');
        $client = $this->login($id);

        $evil = ['Origin: http://evil.example'];
        $this->assertSame(403, $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD], [], $evil)->status, '다른 Origin');
        $this->assertSame(403, $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD], [], ['Referer: http://127.0.0.1.evil.example/x'])->status, '다른 Referer');
        $this->assertSame(403, $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD], [], ['Origin: null'])->status, 'Origin: null');
        $this->assertSame(200, $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD], [], ['Origin: '.ApiClient::base()])->status, '같은 Origin');
        $this->assertSame(200, $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD])->status, 'Origin·Referer 없음');
        $this->assertSame(200, $client->request('GET', '/admin/api/users', [], [], $evil)->status, 'GET 은 보지 않음');

        // 로그인 전 엔드포인트도 본다 (빌더-201). 인증이 필요한 엔드포인트에 세션 없이 온 요청(API 키만 쓰는 클라이언트)은 전처럼 401
        $anon = (new ApiClient())->request('POST', '/admin/api/auth/login', ['id' => 'nobody', 'password' => 'x'], [], $evil);
        $this->assertSame(403, $anon->status, $anon->body);
        $this->assertSame(401, (new ApiClient())->request('POST', '/admin/api/companies', ['x' => 1], [], $evil)->status);
    }

    /** 포트가 다르면 다른 출처다. 그 스킴의 기본 포트만 적지 않은 것과 같다 (빌더-209) */
    public function testOriginPortIsCompared(): void
    {
        [$id] = self::makeUser('USR001');
        $client = $this->login($id);
        foreach (['https://app.example.test' => 200, 'https://app.example.test:443' => 200, 'https://app.example.test:80' => 403, 'http://app.example.test:443' => 403] as $origin => $status) {
            $response = $client->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD], ['APP_URL' => 'https://app.example.test'], ['Origin: '.$origin]);
            $this->assertSame($status, $response->status, $origin.' '.$response->body);
        }
    }

    public function testMenuCodeIsNotRewrittenByGet(): void
    {
        // GET 은 Origin 검사를 받지 않으므로 DB 를 바꾸는 엔드포인트는 POST 여야 한다 (감사 medium)
        $admin = $this->systemAdmin();
        $this->assertNotSame(2000, $admin->request('GET', '/admin/api/menuList/generateMenuCode')->code(), 'GET 으로 메뉴 코드 재생성');
        $this->assertSame(403, $admin->request('POST', '/admin/api/menuList/generateMenuCode', [], [], ['Origin: http://evil.example'])->status);
    }

    public function testSetupIsClosedInProductionEvenWithoutSystemAdmin(): void
    {
        if (self::devMode()) $this->markTestSkipped('운영 모드에서만 막는다 (개발은 설치 화면을 연다)');

        $ids = array_map('intval', array_column(TestDb::conn()->query("SELECT user_id FROM tbl_user WHERE user_cd = 'USR000'")->fetch_all(MYSQLI_ASSOC), 'user_id'));
        if ($ids) TestDb::exec("UPDATE tbl_user SET user_cd = 'USR0T0' WHERE user_id IN (".implode(',', $ids).')');
        try {
            $client = new ApiClient();
            $this->assertSame(403, $client->request('POST', '/api/setup/addSystemUser', ['id' => 'setup'.uniqid()])->status, 'USR000 없는 운영 DB');
        } finally {
            TestDb::exec("DELETE FROM tbl_user WHERE user_cd = 'USR000'");
            if ($ids) TestDb::exec("UPDATE tbl_user SET user_cd = 'USR000' WHERE user_id IN (".implode(',', $ids).')');
            TestDb::exec('DELETE FROM tbl_user_limits');
        }
    }
}
