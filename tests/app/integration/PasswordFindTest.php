<?php
/**
 * 환경값 SYS_USER 카테고리와 아이디·비밀번호 찾기
 */
class PasswordFindTest extends ApiTestCase
{
    const FIND_PASSWORD = '/admin/api/auth/findPassword';
    const FIND_ID = '/admin/api/auth/findId';
    const RESET = '/admin/api/auth/resetPassword';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearUserCfg();
        TestDb::exec('DELETE FROM tbl_password_reset');
        @unlink(getenv('TEST_MAIL_FILE'));
    }

    protected function tearDown(): void
    {
        $this->clearUserCfg();
    }

    private function mailEnv(): array
    {
        return ['MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => getenv('TEST_MAIL_PORT'), 'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '', 'MAIL_ENCRYPTION' => '', 'MAIL_FROM_ADDRESS' => 'no-reply@example.test', 'MAIL_BCC' => 'bcc@example.test', 'APP_URL' => 'https://app.example.test'];
    }

    private function identity(string $id): array
    {
        $row = TestDb::row("SELECT email, tel FROM tbl_user WHERE id = '$id'");
        return ['id' => $id, 'email' => $row['email'], 'tel' => $row['tel']];
    }

    private function token(ApiResponse $response): string
    {
        $this->assertSame(1, preg_match('/token=([0-9a-f]{64})/', $response->body, $m), $response->body);
        return $m[1];
    }

    public function testDefaultAnswerWithHashedPasswordAsksAdministrator(): void
    {
        [$id] = self::makeUser('USR003');
        $response = (new ApiClient())->request('POST', self::FIND_PASSWORD, $this->identity($id));
        $this->assertSame(400, $response->status);
        $this->assertStringContainsString('관리자', (string)$response->json['msg']);
    }

    public function testFieldSettingsDisableFinders(): void
    {
        [$id] = self::makeUser('USR003', ['name' => '이름찾기']);
        $identity = $this->identity($id);

        $this->setUserCfg(['SIGNUP_TEL_YN' => 'N']);
        $this->assertSame(4044, (new ApiClient())->request('POST', self::FIND_ID, $identity)->code());
        $this->assertSame(404, (new ApiClient())->request('GET', '/admin/auth/findId')->status);

        $this->clearUserCfg();
        $this->setUserCfg(['SIGNUP_EMAIL_YN' => 'N']);
        $this->assertSame(4044, (new ApiClient())->request('POST', self::FIND_PASSWORD, $identity)->code());
        $this->assertSame(404, (new ApiClient())->request('GET', '/admin/auth/findPassword')->status);

        // 이메일을 쓰지 않으면 아이디는 이름과 전화번호로 찾는다
        $found = (new ApiClient())->request('POST', self::FIND_ID, ['name' => '이름찾기', 'tel' => $identity['tel']]);
        $this->assertSame(200, $found->status, $found->body);
    }

    public function testFindIdAcceptsExistingEmail(): void
    {
        [$id] = self::makeUser('USR003');
        $identity = $this->identity($id);
        $response = (new ApiClient())->request('POST', self::FIND_ID, ['email' => $identity['email'], 'tel' => $identity['tel']]);
        $this->assertSame(200, $response->status, $response->body);
    }

    public function testResetWithoutMailNeverReturnsToken(): void
    {
        // 메일 설정이 없으면 재설정 토큰을 응답으로 주지 않고 비밀번호 표시로 넘어간다 (2026-11-29 사용자 결정).
        // 해시로 저장한 비밀번호는 보여 줄 수 없어 관리자 문의
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id] = self::makeUser('USR001');

        $response = (new ApiClient())->request('POST', self::FIND_PASSWORD, $this->identity($id));
        $this->assertSame(400, $response->status, $response->body);
        $this->assertStringNotContainsString('token=', $response->body);
        $this->assertSame(0, (int)TestDb::value('SELECT COUNT(*) FROM tbl_password_reset'));
        $this->assertSame(404, (new ApiClient())->request('POST', self::FIND_PASSWORD, ['id' => 'nobody', 'email' => 'a@b.test', 'tel' => '0'])->status);
    }

    private function mailedToken(string $id): string
    {
        @unlink(getenv('TEST_MAIL_FILE'));
        (new ApiClient())->request('POST', self::FIND_PASSWORD, $this->identity($id), $this->mailEnv());
        return $this->token(new ApiResponse([], quoted_printable_decode((string)@file_get_contents(getenv('TEST_MAIL_FILE')))));
    }

    public function testResetChangesPasswordOnceAndClosesOldSession(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id, $userId] = self::makeUser('USR001');
        $old = $this->login($id);
        $token = $this->mailedToken($id);
        $new = 'Nn9!resetOne';

        $this->assertSame(400, (new ApiClient())->request('POST', self::RESET, ['token' => 'bad', 'password' => $new, 'password_confirm' => $new])->status);
        $this->assertSame(422, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => 'Zz9!other000'])->status);

        $done = (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new]);
        $this->assertSame(200, $done->status, $done->body);
        $this->assertNoPlainPassword($new, $done);
        $this->assertSame(400, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new])->status, '재사용');

        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user_token WHERE user_id = $userId"));
        $this->assertNotSame(200, $old->request('GET', '/admin/api/administrators')->status, '이전 토큰');
        $this->assertNotSame(200, (new ApiClient())->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD])->status);
        $this->login($id, $new);
    }

    /** 검사한 비밀번호와 저장한 비밀번호가 같다: 앞뒤 공백은 다듬지 않고 거부한다 (빌더-209) */
    public function testResetRejectsPasswordWithSpaces(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id] = self::makeUser('USR001');
        $token = $this->mailedToken($id);
        $new = 'Nn9!resetOne';
        foreach ([[" $new ", " $new "], [" $new", $new], [$new, "$new "]] as [$password, $confirm]) {
            $response = (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $password, 'password_confirm' => $confirm]);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertNoPlainPassword($new, $response);
            TestDb::exec('DELETE FROM tbl_user_limits');
        }
        $this->login($id);
        $this->assertSame(200, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new])->status);
    }

    /** 옛 로그인 수단을 지우지 못하면 비밀번호도 바뀌지 않고 링크도 남는다 (빌더-209) */
    public function testResetRollsBackWhenOldLoginRemains(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        foreach (['tbl_user_token', 'tbl_user_autologin'] as $table) {
            [$id, $userId] = self::makeUser('USR001');
            $this->login($id);
            TestDb::exec("INSERT INTO tbl_user_autologin (user_id, aul_key, aul_ip, aul_datetime) VALUES ($userId, '".hash('sha256', $id)."', '127.0.0.1', NOW())");
            $token = $this->mailedToken($id);
            $before = TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId");
            $new = 'Nn9!resetOne';
            TestDb::exec("CREATE TRIGGER test_keep_login BEFORE DELETE ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'");
            try {
                $this->assertSame(500, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new])->status, $table);
            } finally {
                TestDb::exec('DROP TRIGGER test_keep_login');
            }
            $this->assertSame($before, TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId"), $table);
            $this->assertSame(200, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new])->status, $table);
        }
    }

    /** 탈퇴 중 토큰을 지우지 못하면 탈퇴도 되돌린다 (빌더-234 감사) */
    public function testWithdrawRollsBackWhenTokenRemains(): void
    {
        // 탈퇴는 사용자 주소로만 받는다
        $env = ['WEB_AUTH_API' => 'TRUE'];
        foreach (['tbl_user_token', 'tbl_user_autologin'] as $table) {
            [$id, $userId] = self::makeUser('USR010');
            $client = new ApiClient();
            $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], $env)->status);
            TestDb::exec("INSERT INTO tbl_user_autologin (user_id, aul_key, aul_ip, aul_datetime) VALUES ($userId, '".hash('sha256', $id)."', '127.0.0.1', NOW())");
            TestDb::exec("CREATE TRIGGER test_keep_login BEFORE DELETE ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'");
            try {
                $this->assertSame(500, $client->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], $env)->status, $table);
            } finally {
                TestDb::exec('DROP TRIGGER test_keep_login');
            }
            $this->assertSame('N', TestDb::value("SELECT withdraw_yn FROM tbl_user WHERE user_id = $userId"), $table);
            $this->assertSame(200, $client->request('POST', '/api/auth/passwordCheck', ['password' => self::PASSWORD], $env)->status, $table.' 로그인 유지');
        }
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id] = self::makeUser('USR001');
        $token = $this->mailedToken($id);
        TestDb::exec('UPDATE tbl_password_reset SET expires_dt = NOW() - INTERVAL 1 MINUTE');
        $new = 'Nn9!resetOne';
        $this->assertSame(400, (new ApiClient())->request('POST', self::RESET, ['token' => $token, 'password' => $new, 'password_confirm' => $new])->status);
    }

    public function testMailFlow(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id] = self::makeUser('USR000');
        $env = $this->mailEnv();

        $unknown = (new ApiClient())->request('POST', self::FIND_PASSWORD, ['id' => 'nobody', 'email' => 'a@b.test', 'tel' => '0'], $env);
        $this->assertFileDoesNotExist(getenv('TEST_MAIL_FILE'));

        $known = (new ApiClient())->request('POST', self::FIND_PASSWORD, $this->identity($id), $env);
        $this->assertSame($unknown->status, $known->status);
        $this->assertSame($unknown->json['msg'], $known->json['msg'], '계정 유무로 응답이 달라지면 안 됨');

        $mail = quoted_printable_decode((string)file_get_contents(getenv('TEST_MAIL_FILE')));
        $this->assertStringContainsString('https://app.example.test/admin/auth/resetPassword?token=', $mail);
        $this->assertStringNotContainsString('bcc@example.test', $mail);

        (new ApiClient())->request('POST', self::FIND_PASSWORD, $this->identity($id), $env);
        $this->assertSame(1, substr_count((string)file_get_contents(getenv('TEST_MAIL_FILE')), '====='), '60초 안에 다시 보내지 않음');
    }

    private function saveCfg(ApiClient $client, string $sml, string $value): ApiResponse
    {
        $this->setUserCfg([$sml => '']);
        return $client->request('PUT', '/admin/api/sysCfg/SYS_USER_'.$sml, [
            'cmb_cfg' => 'SYS_USER_'.$sml, 'big_cfg' => 'SYS_USER', 'sml_cfg' => $sml, 'cfg_name' => $sml, 'cfg_type' => 'text', 'cfg_val' => $value,
        ]);
    }

    public function testShowModeRejectedWhileNotDecryptable(): void
    {
        $this->assertSame(400, $this->saveCfg($this->systemAdmin(), 'PASSWORD_FIND_MODE', 'show')->status);
    }

    public function testSettingsRequireSystemAdmin(): void
    {
        [$id] = self::makeUser('USR001');
        $this->assertSame(403, $this->saveCfg($this->login($id), 'SIGNUP_TEL_YN', 'N')->status);
        $this->assertSame(401, $this->saveCfg(new ApiClient(), 'SIGNUP_TEL_YN', 'N')->status);
        $response = $this->saveCfg($this->systemAdmin(), 'SIGNUP_TEL_YN', 'N');
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame('N', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_SIGNUP_TEL_YN'"));
    }

    public function testUserSettingValuesAreValidated(): void
    {
        $sys = $this->systemAdmin();
        $this->assertSame(400, $this->saveCfg($sys, 'LOG_KEEP_DAYS', 'abc')->status);
        $this->assertSame(400, $this->saveCfg($sys, 'LOG_KEEP_DAYS', '36501')->status);
        $this->assertSame(400, $this->saveCfg($sys, 'SIGNUP_EMAIL_YN', 'yes')->status);
        $this->assertSame(400, $this->saveCfg($sys, 'PASSWORD_FIND_MODE', 'mail')->status);
        $this->assertSame(200, $this->saveCfg($sys, 'PASSWORD_FIND_MODE', 'reset')->status);
        $this->assertSame(200, $this->saveCfg($sys, 'LOG_KEEP_DAYS', '')->status);
    }

    public function testUserCategoryAndMenuMoved(): void
    {
        $sys = $this->systemAdmin();
        $this->setUserCfg(['LOG_KEEP_DAYS' => '']);
        $page = $sys->request('GET', '/admin/system/sysCfg');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('SYS_USER_LOG_KEEP_DAYS', $page->body);
        $this->assertSame(404, $sys->request('POST', '/admin/api/userCfg/save', [])->status);
    }

    public function testDropdownTypeRequiresOptions(): void
    {
        $sys = $this->systemAdmin();
        $sys->request('POST', '/admin/api/sysCfg', ['cmb_cfg' => 'TEST_DD_000', 'big_cfg' => 'TEST_DD', 'sml_cfg' => '000', 'cfg_name' => '시험', 'cfg_type' => 'text', 'cfg_val' => '', 'cfg_desc' => '']);
        $value = ['cmb_cfg' => 'TEST_DD_ONE', 'big_cfg' => 'TEST_DD', 'sml_cfg' => 'ONE', 'cfg_name' => '값', 'cfg_val' => 'Y'];

        $this->assertSame(400, $sys->request('POST', '/admin/api/sysCfg', $value + ['cfg_type' => 'dropdown', 'cfg_options' => ''])->status, '선택지 없음');
        $this->assertSame(422, $sys->request('POST', '/admin/api/sysCfg', $value + ['cfg_type' => 'nope'])->status, '없는 유형');

        $options = "Y|사용\r\nN|사용 안 함";
        $added = $sys->request('POST', '/admin/api/sysCfg', $value + ['cfg_type' => 'dropdown', 'cfg_options' => $options]);
        $this->assertSame(201, $added->status, $added->body);
        $this->assertSame("Y|사용\nN|사용 안 함", TestDb::value("SELECT cfg_options FROM tbl_sys_cfg WHERE cmb_cfg = 'TEST_DD_ONE'"), '줄바꿈 유지');

        // 수정 화면은 바뀐 칸만 보낸다
        $edited = $sys->request('POST', '/admin/api/sysCfg?cmb_cfg=TEST_DD_ONE', ['cmb_cfg' => 'TEST_DD_ONE', 'big_cfg' => 'TEST_DD', 'sml_cfg' => 'ONE', 'cfg_name' => '값', 'cfg_type' => 'dropdown', 'cfg_val' => 'N']);
        $this->assertSame(200, $edited->status, $edited->body);
        $this->assertSame('N', TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'TEST_DD_ONE'"));

        // 값은 선택지 중 하나만. 보내지 않은 칸은 저장된 값으로 본다
        $url = '/admin/api/sysCfg?cmb_cfg=TEST_DD_ONE';
        $base = ['cmb_cfg' => 'TEST_DD_ONE', 'big_cfg' => 'TEST_DD', 'sml_cfg' => 'ONE', 'cfg_name' => '값', 'cfg_type' => 'dropdown'];
        $this->assertSame(400, $sys->request('POST', $url, $base + ['cfg_val' => 'X'])->status, '없는 값');
        $this->assertSame(400, $sys->request('POST', $url, $base + ['cfg_val' => ''])->status, '비움 선택지 없음');
        $this->assertSame(400, $sys->request('POST', $url, $base + ['cfg_options' => 'Y|사용'])->status, '저장된 값 N 이 선택지에서 빠짐');
        $this->assertSame(200, $sys->request('POST', $url, $base + ['cfg_options' => "|비움\nY|사용", 'cfg_val' => ''])->status, '비움 선택지');

        $page = $sys->request('GET', '/admin/system/sysCfg');
        $this->assertStringContainsString('value="비움"', $page->body, '탭에는 표시명');

        $this->assertSame(200, $sys->request('DELETE', '/admin/api/sysCfg/TEST_DD_ONE')->status);
        $this->assertSame(200, $sys->request('DELETE', '/admin/api/sysCfg/TEST_DD_000')->status);
    }

    /** 비밀번호 유형의 환경값은 화면과 응답에 나오지 않고, 비워 보내면 저장된 값이 남는다 (179) */
    public function testSecretValueIsNotSent(): void
    {
        $sys = $this->systemAdmin();
        $secret = 'sEcret'.self::uniqueId();
        $stored = function () { return TestDb::value("SELECT CONCAT(cfg_type, '|', cfg_val) FROM tbl_sys_cfg WHERE cmb_cfg = 'TEST_PW_KEY'"); };
        $sys->request('POST', '/admin/api/sysCfg', ['cmb_cfg' => 'TEST_PW_000', 'big_cfg' => 'TEST_PW', 'sml_cfg' => '000', 'cfg_name' => '시험', 'cfg_type' => 'text', 'cfg_val' => '', 'cfg_desc' => '']);
        $base = ['cmb_cfg' => 'TEST_PW_KEY', 'big_cfg' => 'TEST_PW', 'sml_cfg' => 'KEY', 'cfg_name' => '비밀', 'cfg_type' => 'password'];
        $url = '/admin/api/sysCfg/TEST_PW_KEY';
        $screen = '/admin/api/sysCfg?cmb_cfg=TEST_PW_KEY'; // 화면이 쓰는 주소
        try {
            $added = $sys->request('POST', '/admin/api/sysCfg', $base + ['cfg_val' => $secret]);
            $this->assertSame(201, $added->status, $added->body);

            foreach (['/admin/system/sysCfg', $url, $screen, $screen.'&_mode=form', '/admin/api/sysCfg?big_cfg=TEST_PW', '/admin/api/sysCfg?big_cfg=TEST_PW&select[]=cfg_val', '/admin/api/sysCfg?_mode=option&big_cfg=TEST_PW&render[id]=cmb_cfg&render[text]=cfg_val'] as $path) {
                $response = $sys->request('GET', $path);
                $this->assertSame(200, $response->status, $path);
                $this->assertStringNotContainsString($secret, $response->body, $path);
            }
            $this->assertStringContainsString('value="설정됨"', $sys->request('GET', '/admin/system/sysCfg')->body);
            $view = $sys->request('GET', $screen)->json['data'][0];
            $this->assertSame(['', 'Y'], [$view['cfg_val'], $view['cfg_val_set']]);
            $guess = $sys->request('GET', '/admin/api/sysCfg?'.http_build_query(['cfg_val' => 'no-such-value', 'big_cfg' => 'TEST_PW']))->json['data'];
            $this->assertCount(2, $guess, '값은 조회 조건으로 쓰지 못한다');

            $this->assertSame(200, $sys->request('PUT', $url, $base + ['cfg_val' => ''])->status);
            $this->assertSame(200, $sys->request('PATCH', $url, ['cfg_name' => '이름만'] + $base)->status);
            $this->assertSame(200, $sys->request('POST', $screen, $base + ['cfg_val' => ''])->status);
            $this->assertSame('password|'.$secret, $stored(), '비워 보내면 그대로');

            foreach (['text', 'dropdown'] as $type) {
                $changed = $sys->request('PUT', $url, ['cfg_type' => $type, 'cfg_val' => '', 'cfg_options' => 'Y|사용'] + $base);
                $this->assertSame(400, $changed->status, "$type 로 바꾸면 값이 드러난다");
                $this->assertStringNotContainsString($secret, $changed->body);
            }
            $this->assertSame('password|'.$secret, $stored());

            $this->assertSame(200, $sys->request('PUT', $url, $base + ['cfg_val' => 'changed1'])->status);
            $this->assertSame('password|changed1', $stored());
            $this->assertSame(200, $sys->request('PATCH', $url, ['cfg_val' => 'changed2'] + array_diff_key($base, ['cfg_type' => 1]), [], ['Content-Type: application/json'])->status);
            $this->assertSame('password|changed2', $stored(), '유형 없이 값만 보내도 저장한다');
            foreach ([$secret, 'changed1', 'changed2'] as $value) {
                $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_rest_logs WHERE params LIKE '%$value%' OR uri LIKE '%$value%'"), '요청 로그에 남지 않는다');
            }
            $this->assertSame(200, $sys->request('PUT', $url, ['cfg_type' => 'text', 'cfg_val' => 'open'] + $base)->status);
            $this->assertSame('open', $sys->request('GET', $screen)->json['data'][0]['cfg_val'], '다른 유형은 값을 보인다');
            $rows = $sys->request('GET', '/admin/api/sysCfg?sml_cfg=KEY&big_cfg=TEST_PW&select[]=cmb_cfg&select[]=cfg_val')->json['data'];
            $this->assertSame('open', $rows[0]['cfg_val'], '유형을 고르지 않아도 다른 유형의 값은 나온다');
            foreach (['select=CFG_VAL', 'select=Cfg_Val,cfg_type', 'select[]=CFG_VAL&select[]=sml_cfg'] as $query) {
                foreach (['/admin/api/sysCfg?big_cfg=TEST_PW&', '/admin/api/sysCfg/options?big_cfg=TEST_PW&'] as $path) {
                    $this->assertStringNotContainsString('changed2', $sys->request('GET', $path.$query)->body, $path.$query);
                }
            }
        } finally {
            TestDb::exec("DELETE FROM tbl_sys_cfg WHERE big_cfg = 'TEST_PW'");
        }
    }

    public function testCategoryRules(): void
    {
        $sys = $this->systemAdmin();
        $category = ['cmb_cfg' => 'TEST_CAT_000', 'big_cfg' => 'TEST_CAT', 'sml_cfg' => '000', 'cfg_name' => '시험', 'cfg_type' => 'text', 'cfg_val' => '', 'cfg_desc' => ''];
        $this->assertSame(422, $sys->request('POST', '/admin/api/sysCfg', ['big_cfg' => 'bad key', 'cmb_cfg' => 'bad key_000'] + $category)->status, '키 형식');
        $added = $sys->request('POST', '/admin/api/sysCfg', $category);
        $this->assertSame(201, $added->status, $added->body);

        $value = ['big_cfg' => 'TEST_CAT', 'sml_cfg' => 'ONE', 'cmb_cfg' => 'TEST_CAT_ONE', 'cfg_name' => '값', 'cfg_type' => 'text', 'cfg_val' => '1'];
        $this->assertSame(201, $sys->request('POST', '/admin/api/sysCfg', $value)->status);
        $this->assertSame(422, $sys->request('PUT', '/admin/api/sysCfg/TEST_CAT_ONE', ['sml_cfg' => '000', 'cmb_cfg' => 'TEST_CAT_ONE'] + $value)->status, '자기 키로 값 행을 카테고리로');
        $this->assertSame(400, $sys->request('PUT', '/admin/api/sysCfg/TEST_CAT_ONE', ['sml_cfg' => '000', 'cmb_cfg' => 'TEST_CAT_000'] + $value)->status, '값 행을 카테고리로');
        $this->assertSame(400, $sys->request('POST', '/admin/api/sysCfg/TEST_CAT_ONE', ['sml_cfg' => '000', 'cmb_cfg' => 'TEST_CAT_000'] + $value)->status, 'POST 로 값 행을 카테고리로');
        $this->assertSame(200, $sys->request('PATCH', '/admin/api/sysCfg/TEST_CAT_ONE', ['cfg_val' => '2'] + $value)->status);
        $this->assertSame(400, $sys->request('PATCH', '/admin/api/sysCfg/SYS_USER_TOKEN_LIFETIME', ['cmb_cfg' => 'SYS_USER_TOKEN_LIFETIME', 'big_cfg' => 'SYS_USER', 'sml_cfg' => 'TOKEN_LIFETIME', 'cfg_name' => '토큰', 'cfg_type' => 'text', 'cfg_val' => 'abc'])->status, 'PATCH 값 검사');
        $this->assertSame('ONE', TestDb::value("SELECT sml_cfg FROM tbl_sys_cfg WHERE cmb_cfg = 'TEST_CAT_ONE'"));

        $sys->request('DELETE', '/admin/api/sysCfg/TEST_CAT_000');
        $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_sys_cfg WHERE cmb_cfg = 'TEST_CAT_000'"), '값이 남으면 삭제 안 됨');
        $this->assertSame(200, $sys->request('DELETE', '/admin/api/sysCfg/TEST_CAT_ONE')->status);
        $this->assertSame(200, $sys->request('DELETE', '/admin/api/sysCfg/TEST_CAT_000')->status);
    }
}
