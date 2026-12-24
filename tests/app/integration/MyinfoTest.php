<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 회원의 내 정보·비밀번호 변경·탈퇴 (빌더-206, docs/builder/api-hooks.md 8-5)
 */
class MyinfoTest extends ApiTestCase
{
    private const ENV = ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => 'USR010'];
    private const NEW_PASSWORD = 'Nn2newPass';
    private const NOT_MATCHED = 4043;
    private const ENDPOINTS = ['profile', 'changePassword', 'withdraw'];

    protected function tearDown(): void
    {
        $this->clearUserCfg();
    }

    private static function open(string $path, ?ApiClient $client = null, array $env = self::ENV): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], $env, ['X-Requested-With: none']);
    }

    private static function post(string $method, array $data, ?ApiClient $client = null, array $headers = [], array $env = self::ENV): ApiResponse
    {
        return ($client ?? new ApiClient())->request('POST', "/api/auth/$method", $data, $env, $headers);
    }

    /** 화면처럼 세션 쿠키만 쓴다(토큰을 보내지 않음) */
    private function loginOnWeb(string $id, string $password = self::PASSWORD, array $data = []): ApiClient
    {
        $client = new ApiClient();
        $response = self::post('login', ['id' => $id, 'password' => $password] + $data, $client);
        $this->assertSame(200, $response->status, $response->body);
        return $client;
    }

    /** @return array [클라이언트, user_id, 로그인 id] */
    private function member(string $grade = 'USR010', array $columns = []): array
    {
        [$id, $userId] = self::makeUser($grade, $columns);
        return [$this->loginOnWeb($id), $userId, $id];
    }

    private static function row(int $userId): array
    {
        return TestDb::row("SELECT * FROM tbl_user WHERE user_id = $userId");
    }

    private static function passwordData(array $override = []): array
    {
        return array_merge(['current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD], $override);
    }

    public function testScreensAreForMembers(): void
    {
        [$client] = $this->member();
        foreach (['/myinfo', '/myinfo/password', '/myinfo/withdraw'] as $path) {
            $this->assertSame(200, self::open($path, $client)->status, $path);
            $denied = self::open($path);
            $this->assertSame(401, $denied->status, $path);
            $this->assertStringContainsString('return='.rawurlencode($path), $denied->body, $path);
            $this->assertSame(404, self::open($path, $client, ['WEB_AUTH_API' => ''])->status, $path);
        }
        // 번호를 붙여도 자기 것이고, 적지 않은 화면은 없다
        $this->assertSame(404, self::open('/myinfo/edit/1', $client)->status);
        $this->assertStringContainsString('/myinfo"', self::open('/home', $client)->body);
        $this->assertStringNotContainsString('/myinfo', self::open('/home')->body);
        $this->assertStringNotContainsString('/myinfo', self::open('/home', $client, ['WEB_AUTH_API' => ''])->body);
    }

    public function testApiIsForMembers(): void
    {
        [$client, $userId] = $this->member();
        $before = self::row($userId);
        foreach (self::ENDPOINTS as $name) {
            $data = ['name' => '바뀜', 'tel' => '01000000000'] + self::passwordData();
            $this->assertSame(401, self::post($name, $data)->status, $name);
            $this->assertSame(404, self::post($name, $data, $client, [], ['WEB_AUTH_API' => ''])->status, $name);
            $this->assertSame(403, self::post($name, $data, $client, ['Origin: http://evil.example'])->status, $name);
            $this->assertNotSame(200, $client->request('POST', "/admin/api/auth/$name", $data, self::ENV)->status, $name);
            $this->assertSame(404, $client->request('GET', "/api/auth/$name", [], self::ENV)->status, $name);
        }
        // 관리자도 관리자 주소로는 쓰지 못한다
        $admin = $this->login(self::makeUser('USR001')[0]);
        foreach (self::ENDPOINTS as $name) $this->assertSame(404, $admin->request('POST', "/admin/api/auth/$name", ['name' => 'x', 'tel' => '1'] + self::passwordData())->status, $name);
        // 회원 목록·단건은 닫혀 있다
        foreach (['/api/users', "/api/users/$userId", '/api/auth', "/api/auth/$userId", '/api/myinfo'] as $path) $this->assertSame(404, $client->request('GET', $path, [], self::ENV)->status, $path);
        $this->assertSame($before, self::row($userId));
    }

    /** 허용한 칸만, 언제나 본인 행만 */
    public function testProfileSavesOnlyAllowedColumns(): void
    {
        [$client, $userId, $id] = $this->member();
        [, $otherId] = self::makeUser('USR010');
        $before = self::row($userId);
        $other = self::row($otherId);
        $attack = ['user_id' => $otherId, 'user_cd' => 'USR000', 'id' => 'hacked', 'email' => 'hacked@example.test', 'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
            'approve_yn' => 'N', 'withdraw_yn' => 'Y', 'withdraw_dt' => '2020-01-01', 'del_yn' => 'Y', 'user_api_key' => str_repeat('a', 32), 'memo' => 'x', 'created_id' => 9];

        foreach ([[], ['Content-Type: application/json']] as $i => $headers) {
            $response = $client->request('POST', "/api/auth/profile?user_id=$otherId", ['name' => " 새이름$i ", 'tel' => "0101111222$i"] + $attack, self::ENV, $headers);
            $this->assertSame(200, $response->status, $response->body);
            $this->assertStringNotContainsString((string)$before['password'], $response->body);
            $expected = ['name' => "새이름$i", 'tel' => "0101111222$i"] + $before;
            $actual = self::row($userId);
            foreach (['updated_dt', 'updated_id'] as $key) unset($expected[$key], $actual[$key]);
            ksort($expected);
            ksort($actual);
            $this->assertSame($expected, $actual);
        }
        $this->assertSame($other, self::row($otherId));
        // 주소에 남의 번호를 붙여도 본인 것만 바뀐다
        self::post("profile/$otherId", ['name' => '셋째', 'tel' => '0103'], $client);
        $this->assertSame($other, self::row($otherId));
        $this->loginOnWeb($id);
    }

    /** 검사한 비밀번호와 저장한 비밀번호가 같다: 앞뒤 공백은 다듬지 않고 거부한다 */
    public function testNewPasswordWithSpacesIsRejected(): void
    {
        [$client, $userId] = $this->member();
        $before = self::row($userId);
        foreach ([[], ['Content-Type: application/json']] as $headers) {
            foreach ([['password' => ' '.self::NEW_PASSWORD.' '], ['password_confirm' => self::NEW_PASSWORD.' ']] as $override) {
                $this->assertSame(422, self::post('changePassword', self::passwordData($override), $client, $headers)->status);
            }
        }
        $this->assertSame($before, self::row($userId));

        $id = self::uniqueId('sp');
        $data = ['id' => $id, 'password' => ' '.self::PASSWORD, 'password_confirm' => self::PASSWORD, 'name' => '회원', 'email' => $id.'@example.test', 'tel' => '01055550000'];
        $this->assertSame(422, self::post('signup', $data)->status, '가입');
    }

    /** 옛 로그인 수단을 지우지 못하면 비밀번호도 바뀌지 않는다 */
    public function testChangePasswordRollsBackWhenOldLinksRemain(): void
    {
        [$client, $userId, $id] = $this->member();
        $before = self::row($userId);
        TestDb::exec("INSERT INTO tbl_password_reset (user_id, token_hash, expires_dt, created_dt) VALUES ($userId, '".hash('sha256', $id)."', NOW() + INTERVAL 1 HOUR, NOW())");
        TestDb::exec("CREATE TRIGGER test_keep_reset BEFORE DELETE ON tbl_password_reset FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'");
        try {
            $this->assertSame(500, self::post('changePassword', self::passwordData(), $client)->status);
        } finally {
            TestDb::exec('DROP TRIGGER test_keep_reset');
            TestDb::exec("DELETE FROM tbl_password_reset WHERE user_id = $userId");
        }
        $this->assertSame($before, self::row($userId));
        $this->assertSame(200, self::open('/myinfo', $client)->status, '실패하면 지금 로그인은 이어진다');
        $this->loginOnWeb($id);
    }

    /** 폼 설정에 잘못 적은 칸(옛 형식의 form_myinfo_config 등)도 회원이 바꾸지 못한다 */
    public function testProtectedColumnsInConfigAreIgnored(): void
    {
        // 설정에 더한 칸은 실제 서버에서 확인한다
        $file = APPPATH.'config/extra/web/web_form_config.php';
        $source = file_get_contents($file);
        $add = '';
        foreach (['user_cd', 'email', 'password', 'approve_yn', 'user_api_key'] as $field) $add .= "\$config['form_myinfo_config'][] = ['field' => '$field', 'label' => '$field', 'rules' => 'trim'];\n";
        try {
            file_put_contents($file, $source."\n".$add);
            [$client, $userId] = $this->member();
            $before = self::row($userId);
            $response = self::post('profile', ['name' => '이름', 'tel' => '010', 'user_cd' => 'USR000', 'email' => 'x@example.test', 'password' => 'plain', 'approve_yn' => 'N', 'user_api_key' => 'k'], $client);
            $this->assertSame(200, $response->status, $response->body);
            $after = self::row($userId);
            foreach (['user_cd', 'email', 'password', 'approve_yn', 'user_api_key'] as $field) $this->assertSame($before[$field], $after[$field], $field);
            $html = self::open('/myinfo', $client)->body;
            $this->assertStringNotContainsString('name="user_cd"', $html);
            $this->assertStringNotContainsString('name="password"', $html);
        } finally {
            file_put_contents($file, $source);
        }
    }

    public function testProfileValidation(): void
    {
        [$client, $userId] = $this->member();
        $before = self::row($userId);
        foreach ([['name', ['name' => '', 'tel' => '010']], ['tel', ['name' => '가']], ['name', ['name' => str_repeat('가', 31), 'tel' => '010']], ['tel', ['name' => '가', 'tel' => str_repeat('1', 21)]], ['name', ['name' => ['x'], 'tel' => '010']]] as [$field, $data]) {
            $response = self::post('profile', $data, $client);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertSame([$field], array_column($response->json['errors'], 'param'));
        }
        // JSON 본문을 폼으로 읽은 값으로 검사를 지나지 못한다
        $response = self::post('profile', ['name' => '', 'x' => '&name=a&tel=1&y='], $client, ['Content-Type: application/json']);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame($before, self::row($userId));
        // 전화번호를 쓰지 않는 프로젝트
        $this->setUserCfg(['SIGNUP_TEL_YN' => 'N']);
        $this->assertSame(200, self::post('profile', ['name' => '새이름', 'tel' => '999'], $client)->status);
        $this->assertSame($before['tel'], self::row($userId)['tel']);
        $this->assertStringNotContainsString('name="tel"', self::open('/myinfo', $client)->body);
    }

    /** 화면: 값은 이스케이프, 비밀번호·토큰·API 키·다른 칸은 HTML 에 없다 */
    public function testScreenHtml(): void
    {
        [$client, $userId, $id] = $this->member('USR010', ['name' => '"><script>x1</script>', 'user_api_key' => str_repeat('k', 32), 'memo' => 'secret-memo']);
        $row = self::row($userId);
        $token = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $this->assertNotSame('', $token);
        foreach (['/myinfo' => 'profile', '/myinfo/password' => 'changePassword', '/myinfo/withdraw' => 'withdraw'] as $path => $endpoint) {
            $response = self::open($path, $client);
            foreach (['<script>x1', $row['password'], $token, $row['user_api_key'], 'secret-memo'] as $secret) $this->assertStringNotContainsString($secret, $response->body, $path);
            $this->assertStringNotContainsString('jquery', strtolower($response->body), $path);
            $this->assertStringContainsString('content="noindex"', $response->body, $path);
            $this->assertNotEmpty(preg_grep('/^Cache-Control:.*no-store/i', $response->headers), $path);

            $document = new DOMDocument();
            @$document->loadHTML('<?xml encoding="utf-8"?>'.$response->body);
            $xpath = new DOMXPath($document);
            $form = $xpath->query('//form[@data-auth-form]')->item(0);
            $this->assertSame('post', strtolower($form->getAttribute('method')));
            $this->assertStringEndsWith("/api/auth/$endpoint", $form->getAttribute('action'));
            $this->assertSame(1, $xpath->query('//h1')->length);
            foreach ($xpath->query('.//input', $form) as $input) {
                $label = $xpath->query("//label[@for='{$input->getAttribute('id')}']")->item(0);
                $this->assertDoesNotMatchRegularExpression('/^$|user\.|member\./', trim($label->textContent));
                if ($input->getAttribute('type') === 'password') $this->assertFalse($input->hasAttribute('value'));
            }
            if ($path !== '/myinfo') continue;
            $this->assertSame($row['name'], $xpath->query("//input[@name='name']")->item(0)->getAttribute('value'));
            $this->assertSame($row['tel'], $xpath->query("//input[@name='tel']")->item(0)->getAttribute('value'));
            $this->assertStringContainsString($id, $response->body);
            $this->assertStringContainsString($row['email'], $response->body);
        }
    }

    /** 비밀번호를 바꾸면 이 세션만 남고 다른 세션·자동 로그인·재설정 링크가 끝난다 */
    public function testChangePasswordEndsOtherLogins(): void
    {
        [$id, $userId] = self::makeUser('USR010');
        $old = $this->loginOnWeb($id, self::PASSWORD, ['autologin' => 1]);
        $autologin = $old->cookies['autologin'];
        $client = $this->loginOnWeb($id, self::PASSWORD, ['autologin' => 1]);
        $stolen = clone $client;
        // 회원당 토큰이 하나라 다른 세션은 이미 끊겼다. 같은 토큰을 든 세션(쿠키를 베낀 것)과 자동 로그인이 남아 있다
        $this->assertSame(200, self::open('/myinfo', $stolen)->status);
        $token = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        TestDb::exec("INSERT INTO tbl_password_reset (user_id, token_hash, expires_dt, request_ip, created_dt) VALUES ($userId, '".hash('sha256', 'x'.$userId)."', NOW() + INTERVAL 1 DAY, '127.0.0.1', NOW())");

        $response = self::post('changePassword', self::passwordData(), $client);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertNoPlainPassword(self::NEW_PASSWORD, $response);
        $this->assertNoPlainPassword(self::PASSWORD, $response);

        $newToken = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $this->assertNotSame($token, $newToken);
        $this->assertStringNotContainsString($newToken, $response->body);
        $this->assertSame(200, self::open('/myinfo', $client)->status, '지금 세션은 이어진다');
        $this->assertSame(200, self::post('profile', ['name' => '가', 'tel' => '010'], $client)->status);
        $this->assertSame(401, self::post('profile', ['name' => '나', 'tel' => '010'], $stolen)->status);
        $this->assertSame(401, self::open('/myinfo', $stolen)->status);
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user_autologin WHERE user_id = $userId"));
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_password_reset WHERE user_id = $userId"));
        $browser = new ApiClient();
        $browser->cookies = ['autologin' => $autologin];
        $this->assertSame(401, self::open('/myinfo', $browser)->status, '자동 로그인');

        $this->assertNotSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD])->status);
        $this->loginOnWeb($id, self::NEW_PASSWORD);
    }

    /** 현재 비밀번호는 같은 요청에서 본다. passwordCheck 를 지났어도 소용없다 */
    public function testChangePasswordNeedsCurrentPassword(): void
    {
        [$client, $userId] = $this->member();
        $before = self::row($userId)['password'];
        $this->assertSame(200, self::post('passwordCheck', ['password' => self::PASSWORD], $client)->status);
        $response = self::post('changePassword', self::passwordData(['current_password' => 'wrong']), $client);
        $this->assertSame(self::NOT_MATCHED, $response->code(), $response->body);
        $this->assertSame(['current_password'], array_column($response->json['errors'], 'param'));
        $this->assertStringNotContainsString('wrong', $response->body);

        // 새 비밀번호의 규칙은 가입과 같다
        foreach ([['current_password', ['current_password' => '']], ['password', ['password' => 'a1', 'password_confirm' => 'a1']], ['password', ['password' => 'onlyletters', 'password_confirm' => 'onlyletters']],
            ['password', ['password' => 'abcdefghij123456', 'password_confirm' => 'abcdefghij123456']], ['password_confirm', ['password_confirm' => 'Other1pass']], ['password_confirm', ['password_confirm' => '']]] as [$field, $override]) {
            $response = self::post('changePassword', self::passwordData($override), $client);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertContains($field, array_column($response->json['errors'], 'param'));
            $this->assertStringNotContainsString(self::PASSWORD, $response->body);
        }
        $this->assertSame(422, self::post('changePassword', self::passwordData(['password' => ['a'], 'password_confirm' => ['a']]), $client)->status);
        $this->assertSame($before, self::row($userId)['password']);
        $this->assertSame(200, self::open('/myinfo', $client)->status);
    }

    /** 비밀번호 대입: 토큰을 붙이거나 빼거나 다시 로그인해도 회원 번호로 이어서 센다. 다른 회원에게는 영향이 없다 */
    public function testPasswordAttemptsAreLimitedPerMember(): void
    {
        [$other] = $this->member();
        foreach (['changePassword' => 10, 'withdraw' => 5] as $name => $limit) {
            [$client, $userId, $id] = $this->member();
            $token = (string)TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
            $wrong = self::passwordData(['current_password' => 'wrong']);
            for ($i = 0; $i < $limit; $i++) {
                $client->token = $i % 2 ? $token : '';
                $this->assertSame(self::NOT_MATCHED, self::post($name, $wrong, $client)->code(), "$name $i");
            }
            foreach ([$token, ''] as $value) {
                $client->token = $value;
                $response = self::post($name, self::passwordData(), $client);
                $this->assertSame(401, $response->status, $name);
                $this->assertNotEmpty(preg_grep('/^Retry-After: \d+/', $response->headers), $name);
            }
            $this->assertSame(401, self::post($name, self::passwordData(), $this->loginOnWeb($id))->status, $name.' 다시 로그인');
            $this->assertSame(self::NOT_MATCHED, self::post($name, $wrong, $other)->code(), $name.' 다른 회원');
            $this->assertSame('N', self::row($userId)['withdraw_yn']);
        }
    }

    public function testWithdraw(): void
    {
        [$id, $userId] = self::makeUser('USR010');
        $old = $this->loginOnWeb($id, self::PASSWORD, ['autologin' => 1]);
        $client = $this->loginOnWeb($id, self::PASSWORD, ['autologin' => 1]);
        $copy = clone $client;
        [, $otherId] = self::makeUser('USR010');

        $this->assertSame(422, self::post('withdraw', [], $client)->status);
        $this->assertSame(self::NOT_MATCHED, self::post('withdraw', ['current_password' => 'wrong'], $client)->code());
        $this->assertSame('N', self::row($userId)['withdraw_yn']);

        $response = self::post('withdraw', ['current_password' => self::PASSWORD, 'user_id' => $otherId], $client);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertNoPlainPassword(self::PASSWORD, $response);
        $this->assertSame(['Y', date('Y-m-d')], [self::row($userId)['withdraw_yn'], self::row($userId)['withdraw_dt']]);
        $this->assertSame('N', self::row($otherId)['withdraw_yn']);

        foreach ([$client, $copy, $old] as $browser) $this->assertSame(401, self::open('/myinfo', $browser)->status);
        foreach (['user_autologin', 'user_token'] as $table) $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_$table WHERE user_id = $userId"), $table);
        $this->assertSame(4032, self::post('login', ['id' => $id, 'password' => self::PASSWORD])->code());

        // 지금 동작: 탈퇴한 행이 남아 있어 같은 아이디·이메일로 다시 가입하지 못한다
        $data = ['id' => self::uniqueId('mb'), 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD, 'name' => '회원', 'email' => self::uniqueId('mb').'@example.test', 'tel' => '010'];
        foreach (['id' => $id, 'email' => $id.'@example.test'] as $field => $value) {
            $response = self::post('signup', [$field => $value] + $data);
            $this->assertSame([422, [$field]], [$response->status, array_column($response->json['errors'], 'param')], $response->body);
        }
    }

    /** 관리자 화면에 들어가는 등급은 사용자 화면에서 탈퇴하지 못한다. 등급은 admin_base_config 를 따른다 */
    public function testAdminGradeCannotWithdraw(): void
    {
        foreach (['USR000', 'USR001', 'USR002'] as $grade) {
            [$client, $userId] = $this->member($grade);
            $this->assertSame(404, self::open('/myinfo/withdraw', $client)->status, $grade);
            $this->assertStringNotContainsString('myinfo/withdraw', self::open('/myinfo', $client)->body, $grade);
            $this->assertSame(403, self::post('withdraw', ['current_password' => self::PASSWORD], $client)->status, $grade);
            $this->assertSame('N', self::row($userId)['withdraw_yn'], $grade);
            TestDb::exec('DELETE FROM tbl_user_limits');
        }
        [$client, $userId] = $this->member('USR003');
        $file = APPPATH.'config/extra/admin/admin_base_config.php';
        $source = file_get_contents($file);
        try {
            file_put_contents($file, $source."\n\$config['platform_config']['allowedUserCds'][] = 'USR003';\n");
            $this->assertSame(403, self::post('withdraw', ['current_password' => self::PASSWORD], $client)->status);
        } finally {
            file_put_contents($file, $source);
        }
        $this->assertSame('N', self::row($userId)['withdraw_yn']);
    }

    /** 화면을 연 뒤 다른 곳에서 로그인해 끊긴 세션은 바꾸지 못한다 */
    public function testReplacedSessionCannotChange(): void
    {
        [$client, $userId, $id] = $this->member();
        $this->loginOnWeb($id);
        $before = self::row($userId);
        foreach (self::ENDPOINTS as $name) {
            $response = self::post($name, ['name' => '가', 'tel' => '010'] + self::passwordData(), $client);
            $this->assertSame(401, $response->status, $name);
            $this->assertEmpty(preg_grep('/^Retry-After:/', $response->headers), $name);
        }
        $this->assertSame($before, self::row($userId));
    }
}
