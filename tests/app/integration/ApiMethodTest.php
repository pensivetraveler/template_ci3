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

    public function testFormatSuffixAndUnknownMethodAreRejected(): void
    {
        [$me] = self::makeUser('USR003');
        [, $otherId] = self::makeUser('USR003');
        $hash = TestDb::value("SELECT password FROM tbl_user WHERE user_id = $otherId");
        $client = $this->login($me);

        foreach (["/admin/api/auth/$otherId.json", "/admin/api/auth/index.json?user_id=$otherId", "/admin/api/auth/{$otherId}e0", "/admin/api/auth/0{$otherId}x", "/admin/api/auth/index?user_id=$otherId"] as $path) {
            $this->assertSame(404, $client->request('PATCH', $path, ['password' => 'Nn9!changed1'])->status, $path);
        }
        $this->assertSame($hash, TestDb::value("SELECT password FROM tbl_user WHERE user_id = $otherId"), '남의 비밀번호가 바뀌면 안 됨');
        $this->assertSame(404, $client->request('GET', '/admin/api/users/checkDuplicate.json?field=id&value=x')->status);
        // 시험 서버(php -S)는 모르는 메서드를 앱에 넘기기 전에 501 로 막는다. Apache·nginx 에서는 앱이 405
        $this->assertContains($client->request('FOO', '/admin/api/users/'.$otherId)->status, [405, 501]);
    }

    public function testPartnerCannotUsePartnerAuthApi(): void
    {
        [$id, $userId] = self::makeUser('USR002');
        TestDb::exec("INSERT INTO tbl_partner (user_id) VALUES ($userId)");
        $partnerId = (int)TestDb::conn()->insert_id;
        $partner = $this->login($id);
        $menu = self::menuId('administrators');
        $this->assertSame(403, $partner->request('DELETE', "/admin/api/partnerAuth?partner_id=$partnerId&menu_id=$menu")->status);
        $this->assertSame(403, $partner->request('GET', '/admin/api/partnerAuth')->status);
    }

    /** 화면은 422 가 아닌 답에서 msg 만 보인다. 엔티티가 적은 글은 나가고 개발자용 글은 errors 에만 남는다 (빌더-306) */
    public function testEntityMessageIsTheResponseMessage(): void
    {
        $sys = $this->systemAdmin();
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('글이 있는 게시판', 'BRD001', 1)");
        $boardId = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, created_id) VALUES ($boardId, '글', 1)");

        $response = $sys->request('DELETE', '/admin/api/boards/'.$boardId);
        $this->assertSame(409, $response->status, $response->body);
        $this->assertSame('게시글이 있는 게시판은 지울 수 없습니다. 게시글을 먼저 지우세요.', $response->json['msg']);
        $this->assertSame($response->json['msg'], $response->json['errors'][0]['msg']);

        $response = $sys->request('DELETE', '/admin/api/boards');
        $this->assertGreaterThanOrEqual(400, $response->status, $response->body);
        $this->assertStringNotContainsString('missing', (string)$response->json['msg'], $response->body);
    }

    /** 언어 줄이 없는 메뉴 이름은 왼쪽 메뉴처럼 이름만 보인다 (빌더-306) */
    public function testMenuNameWithoutLanguageLine(): void
    {
        $menuId = self::menuId('administrators');
        $title = TestDb::value("SELECT title FROM tbl_menu WHERE menu_id = $menuId");
        TestDb::exec("UPDATE tbl_menu SET title = '수강 신청 Ver. 2' WHERE menu_id = $menuId");
        try {
            $body = $this->systemAdmin()->request('GET', '/admin/api/menuAuth?filters%5Bwhere%5D%5Bgrade_cd%5D=USR002')->body;
        } finally {
            TestDb::exec("UPDATE tbl_menu SET title = '".TestDb::esc((string)$title)."' WHERE menu_id = $menuId");
        }
        $body = json_encode(json_decode($body), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('수강 신청 Ver. 2', $body);
        $this->assertStringNotContainsString('nav.', $body);
    }

    public function testNumericIdentifierOnly(): void
    {
        [, $userId] = self::makeUser('USR003');
        $sys = $this->systemAdmin();
        $this->assertSame(200, $sys->request('GET', '/admin/api/users/'.$userId)->status);
        foreach (["{$userId}e0", "{$userId}x"] as $key) {
            $this->assertSame(404, $sys->request('GET', '/admin/api/users/'.$key)->status, $key);
        }
    }

    public function testSelfCannotChangeEmail(): void
    {
        [$id, $userId] = self::makeUser('USR003');
        $email = TestDb::value("SELECT email FROM tbl_user WHERE user_id = $userId");
        $this->login($id)->request('PATCH', '/admin/api/users/'.$userId, ['email' => 'zz'.$userId.'@changed.test']);
        $this->assertSame($email, TestDb::value("SELECT email FROM tbl_user WHERE user_id = $userId"));
    }

    public function testNoIndexControllerHidesInheritedEndpoints(): void
    {
        [$me] = self::makeUser('USR003');
        [, $otherId] = self::makeUser('USR003');
        $client = $this->login($me);
        $before = (int)TestDb::value('SELECT COUNT(*) FROM tbl_user');
        $this->assertSame(404, $client->request('POST', "/admin/api/auth/duplicate/$otherId")->status);
        $this->assertSame(404, $client->request('GET', '/admin/api/auth/options')->status);
        $this->assertSame(404, $client->request('PATCH', '/admin/api/auth/deleteExcelFile', ['class' => 'x'])->status);
        $this->assertSame($before, (int)TestDb::value('SELECT COUNT(*) FROM tbl_user'));
        // 직접 선언한 엔드포인트는 그대로
        $this->assertNotSame(404, (new ApiClient())->request('GET', '/admin/api/auth/idCheck?id=nobody')->status);
    }

    public function testGradeCodeMustMatchExactly(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'administrators');
        $client = $this->login($id);
        $uid = self::uniqueId('ad');
        $pw = 'Qq7!plainPw1';
        $response = $client->request('POST', '/admin/api/administrators', ['user_cd' => 'usr001', 'id' => $uid, 'password' => $pw, 'password_confirm' => $pw, 'name' => '관리', 'email' => $uid.'@example.test', 'tel' => '01000001111']);
        $this->assertNotSame(201, $response->status, $response->body);
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$uid'"));
    }
}
