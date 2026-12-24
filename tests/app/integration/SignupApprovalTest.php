<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 가입 승인 (빌더-107): 환경값 SYS_USER_APPROVE_YN 이 Y 면 가입한 회원은 승인 전까지 로그인할 수 없다
 */
class SignupApprovalTest extends ApiTestCase
{
    const LOGIN_FAILED = 4048;
    const USER_NOT_APPROVED = 4033;
    const SIGNUP_ENV = ['SIGNUP_USER_CD' => 'USR003'];

    protected function tearDown(): void
    {
        $this->clearUserCfg();
    }

    private function signup(array $override = []): array
    {
        $id = self::uniqueId('ap');
        $data = array_merge([
            'id' => $id,
            'password' => self::PASSWORD,
            'password_confirm' => self::PASSWORD,
            'name' => '가입',
            'email' => $id.'@example.test',
            'tel' => '01055550000',
        ], $override);
        $response = (new ApiClient())->request('POST', '/api/auth/signup', $data, self::SIGNUP_ENV);
        $this->assertSame(201, $response->status, $response->body);
        return [$id, (int)TestDb::value("SELECT user_id FROM tbl_user WHERE id = '$id'"), $response];
    }

    private function tryLogin(string $id, string $password = self::PASSWORD): ApiResponse
    {
        return (new ApiClient())->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => $password]);
    }

    private static function approveYn(int $userId): string
    {
        return (string)TestDb::value("SELECT approve_yn FROM tbl_user WHERE user_id = $userId");
    }

    private static function tokenCount(int $userId): int
    {
        return (int)TestDb::value("SELECT COUNT(*) FROM tbl_user_token WHERE user_id = $userId");
    }

    public function testOffKeepsSignupLogin(): void
    {
        [$id, $userId, $response] = $this->signup(['approve_yn' => 'N']);
        $this->assertSame('Y', self::approveYn($userId));
        $this->assertArrayNotHasKey('notice', $response->json['data'][0]);
        $this->assertSame(200, $this->tryLogin($id)->status);

        // 꺼져 있을 때 가입한 회원은 나중에 켜도 막히지 않는다
        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        $this->assertSame(200, $this->tryLogin($id)->status);

        // 끄면 대기 중이던 회원도 전과 같이 로그인한다
        [$pending] = self::makeUser('USR003', ['approve_yn' => 'N']);
        $this->assertSame(self::USER_NOT_APPROVED, $this->tryLogin($pending)->code());
        $this->setUserCfg(['APPROVE_YN' => 'N']);
        $this->assertSame(200, $this->tryLogin($pending)->status);
    }

    public function testPendingMemberCannotLoginUntilApproved(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        // 요청 값으로 승인·등급을 정할 수 없다
        [$id, $userId, $response] = $this->signup(['approve_yn' => 'Y', 'user_cd' => 'USR000']);
        $this->assertSame('N', self::approveYn($userId));
        $this->assertSame('USR003', TestDb::value("SELECT user_cd FROM tbl_user WHERE user_id = $userId"));
        $this->assertStringContainsString('승인', $response->json['data'][0]['notice'] ?? '');

        // 승인 안내는 비밀번호가 맞은 뒤에만
        $this->assertSame(self::LOGIN_FAILED, $this->tryLogin($id, 'Xx1!wrongPw')->code());
        $denied = $this->tryLogin($id);
        $this->assertSame(self::USER_NOT_APPROVED, $denied->code(), $denied->body);
        $this->assertSame(403, $denied->status);
        $this->assertSame(0, self::tokenCount($userId));

        $approved = $this->systemAdmin()->request('PATCH', '/admin/api/userApprovals/approve/'.$userId);
        $this->assertSame(200, $approved->status, $approved->body);
        $this->assertSame('Y', self::approveYn($userId));
        $this->assertSame(200, $this->tryLogin($id)->status);

        // 이미 승인한 회원·없는 회원
        $this->assertSame(404, $this->systemAdmin()->request('PATCH', '/admin/api/userApprovals/approve/'.$userId)->status);
        $this->assertSame(404, $this->systemAdmin()->request('PATCH', '/admin/api/userApprovals/approve/99999999')->status);
    }

    /** 목록 API 에 회원 번호를 주어도 회원 하나를 주지 않는다 (v4.0 감사: 대기와 상관없는 회원의 행이 나왔다) */
    public function testListDoesNotGiveOneMember(): void
    {
        [$admin] = self::makeUser('USR001');
        [$member, $userId] = self::makeUser('USR003');
        [$pending, $pendingId] = self::makeUser('USR003', ['approve_yn' => 'N']);
        foreach ([$this->login($admin), $this->systemAdmin()] as $client) {
            foreach (["user_id=$userId", 'user_id=1', "user_id=$pendingId", "user_id[]=$userId", 'user_id='] as $query) {
                $response = $client->request('GET', "/admin/api/userApprovals?$query");
                $this->assertSame(403, $response->status, $query);
                $this->assertStringNotContainsString($member, $response->body, $query);
            }
            $list = $client->request('GET', '/admin/api/userApprovals');
            $this->assertSame(200, $list->status);
            $this->assertStringContainsString($pending, $list->body);
            $this->assertStringNotContainsString($member, $list->body);
        }
    }

    public function testExistingAndAdminMadeAccountsAreNotBlocked(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        [$old] = self::makeUser('USR003'); // approve_yn 을 적지 않은 행 (칸 기본값)
        $this->assertSame(200, $this->tryLogin($old)->status);

        $id = self::uniqueId('ad');
        $response = $this->systemAdmin()->request('POST', '/admin/api/administrators', [
            '_mode' => 'create', 'id' => $id, 'id_unique' => 1, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD,
            'name' => '관리자', 'email' => $id.'@example.test', 'email_unique' => 1, 'tel' => '01055550000', 'approve_yn' => 'N',
        ]);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertSame(200, $this->tryLogin($id)->status);
    }

    /** 칸이 없던 DB 에 마이그레이션을 실행해도(다시 실행해도) 이미 있던 회원은 막히지 않는다 */
    public function testMigrationKeepsExistingMembers(): void
    {
        [$id, $userId] = self::makeUser('USR003');
        TestDb::exec('ALTER TABLE tbl_user DROP COLUMN approve_yn');
        TestDb::exec("DELETE FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'");
        $this->runMigration();
        $this->assertSame('Y', self::approveYn($userId));
        $this->assertSame('N', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'"));

        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        $this->assertSame(200, $this->tryLogin($id)->status);

        // 다시 실행해도 켜 둔 값과 대기 회원은 그대로
        [, $pending] = self::makeUser('USR003', ['approve_yn' => 'N']);
        $this->runMigration();
        $this->assertSame('Y', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'"));
        $this->assertSame('N', self::approveYn($pending));

        $this->assertStringContainsString("`approve_yn` enum('Y','N') NOT NULL DEFAULT 'Y'", TestDb::row('SHOW CREATE TABLE tbl_user')['Create Table'], 'schema.sql 과 같은 정의');
    }

    private function runMigration(): void
    {
        $db = TestDb::conn();
        $this->assertTrue($db->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-24-user-approve.sql')), $db->error);
        do {
            if ($result = $db->store_result()) $result->free();
        } while ($db->more_results() && $db->next_result());
        $this->assertSame('', $db->error);
    }

    public function testOpenSessionAndAutologinStopWhenNotApproved(): void
    {
        [$id, $userId] = self::makeUser('USR001');
        $client = new ApiClient();
        $client->request('GET', '/admin/auth');
        $this->assertSame(200, $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1])->status);
        $client->token = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $cookie = $client->cookies['autologin'];

        // 승인을 쓰지 않으면 approve_yn 이 N 이어도 그대로
        TestDb::exec("UPDATE tbl_user SET approve_yn = 'N' WHERE user_id = $userId");
        $this->assertSame(200, $client->request('GET', '/admin/api/users')->status);
        $this->assertSame(200, $client->request('GET', '/admin/myInfo')->status);

        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        $this->assertSame(401, $client->request('GET', '/admin/api/users')->status, '열린 세션·토큰의 API');

        // 자동 로그인 쿠키만 있는 브라우저: 새 토큰을 받지 못하고 키 행도 지워진다
        $token = $client->token;
        $fresh = new ApiClient();
        $fresh->cookies = ['autologin' => $cookie];
        $fresh->request('GET', '/admin/myInfo');
        $this->assertSame($token, (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId"));
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user_autologin WHERE user_id = $userId"));

        // 열린 화면도 끊긴다 (세션 토큰 행이 지워짐)
        $page = $client->request('GET', '/admin/myInfo');
        $this->assertStringContainsString('승인', $page->body);
        $this->assertSame(0, self::tokenCount($userId));
    }

    public function testOnlyAdministratorsSeeAndApprove(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        [$pendingId, $pending] = self::makeUser('USR003', ['approve_yn' => 'N']);
        [$approvedId, $approved] = self::makeUser('USR003');
        [, $higher] = self::makeUser('USR000', ['approve_yn' => 'N']);

        foreach (['USR002', 'USR003'] as $grade) {
            [$id] = self::makeUser($grade);
            $client = $this->login($id);
            $this->assertSame(403, $client->request('GET', '/admin/api/userApprovals')->status, $grade);
            $this->assertSame(403, $client->request('PATCH', '/admin/api/userApprovals/approve/'.$pending)->status, $grade);
            if ($grade === 'USR002') $this->assertStringNotContainsString('list-table', $client->request('GET', '/admin/userApprovals')->body);
            // 블록만 부르는 주소도 같은 등급 검사로, HTML 없이 JSON 오류
            if ($grade === 'USR002') {
                $fragment = $client->request('GET', '/admin/userApprovals/fragment/list');
                $this->assertSame([403, ['msg' => 'Not Authorized']], [$fragment->status, $fragment->json]);
            }
        }
        $this->assertSame(401, (new ApiClient())->request('PATCH', '/admin/api/userApprovals/approve/'.$pending)->status);
        $this->assertSame('N', self::approveYn($pending));

        [$adminId] = self::makeUser('USR001');
        $admin = $this->login($adminId);
        $list = $admin->request('GET', '/admin/api/userApprovals?format=datatable&draw=1&limit=100&approve_yn=Y');
        $this->assertSame(200, $list->status, $list->body);
        $ids = array_column($list->json['data'], 'id');
        $this->assertContains($pendingId, $ids);
        $this->assertNotContains($approvedId, $ids, '승인된 회원은 목록에 없음');
        $this->assertArrayNotHasKey('password', $list->json['data'][0]);

        $this->assertSame(403, $admin->request('PATCH', '/admin/api/userApprovals/approve/'.$higher)->status, '자기보다 높은 등급');
        $this->assertSame(200, $admin->request('PATCH', '/admin/api/userApprovals/approve/'.$pending)->status);
        $this->assertSame('Y', self::approveYn($pending));
        TestDb::exec("DELETE FROM tbl_user WHERE user_id = $higher");
    }

    public function testOtherBuilderEndpointsAreClosed(): void
    {
        [, $userId] = self::makeUser('USR003', ['approve_yn' => 'N']);
        $sys = $this->systemAdmin();
        foreach ([['DELETE', '/'.$userId], ['PATCH', '/'.$userId], ['PUT', '/'.$userId], ['POST', ''], ['POST', '/'.$userId], ['GET', '/'.$userId], ['GET', '/duplicate/'.$userId]] as [$method, $path]) {
            $status = $sys->request($method, '/admin/api/userApprovals'.$path, ['name' => '바꿈'])->status;
            $this->assertContains($status, [403, 404, 405], $method.' '.$path);
        }
        $this->assertSame('시험', TestDb::value("SELECT name FROM tbl_user WHERE user_id = $userId AND del_yn = 'N'"));
        $this->assertSame(404, $sys->request('PATCH', '/api/userApprovals/approve/'.$userId)->status, '공개 경로');
        $this->assertSame('N', self::approveYn($userId));
    }

    public function testMembersCannotChangeOwnApproval(): void
    {
        [$id, $userId] = self::makeUser('USR003', ['approve_yn' => 'N']);
        $client = $this->login($id);
        $client->request('PATCH', '/admin/api/users/'.$userId, ['name' => '바꿈', 'approve_yn' => 'Y']);
        $this->assertSame('N', self::approveYn($userId));
    }

    public function testHeaderShowsPendingCountOnlyWhenOn(): void
    {
        [, $userId] = self::makeUser('USR003', ['approve_yn' => 'N']);
        [$adminId] = self::makeUser('USR001');
        $admin = $this->login($adminId);
        self::grant('USR002', 'administrators');
        [$partnerId] = self::makeUser('USR002');
        $partner = $this->login($partnerId);

        $this->assertStringNotContainsString('nav-user-approvals', $admin->request('GET', '/admin/myInfo')->body, '꺼져 있으면 표시하지 않음');

        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        $count = (int)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE approve_yn = 'N' AND withdraw_yn = 'N' AND del_yn = 'N'");
        $page = $admin->request('GET', '/admin/myInfo')->body;
        $this->assertStringContainsString('nav-user-approvals', $page);
        $this->assertStringContainsString('가입 승인 대기 '.$count, $page);
        $this->assertStringNotContainsString('nav-user-approvals', $partner->request('GET', '/admin/myInfo')->body);

        // 메뉴에 없어도 USR001 이 승인 화면을 연다
        $screen = $admin->request('GET', '/admin/userApprovals');
        $this->assertSame(200, $screen->status);
        $this->assertStringContainsString('list-table', $screen->body);
        $this->assertStringContainsString('approveSignup', $screen->body);
        TestDb::exec("DELETE FROM tbl_user WHERE user_id = $userId");
    }

    public function testSettingAcceptsOnlyYesOrNo(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'N']);
        $sys = $this->systemAdmin();
        $path = '/admin/api/sysCfg?cmb_cfg=SYS_USER_APPROVE_YN';
        $this->assertSame(400, $sys->request('PATCH', $path, ['cfg_val' => 'yes'])->status);
        $this->assertSame('N', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'"));
        $response = $sys->request('PATCH', $path, ['cfg_val' => 'Y']);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame('Y', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_APPROVE_YN'"));
    }
}
