<?php

/**
 * 사용자 페이지의 아이디·비밀번호 찾기와 재설정 (빌더-207, docs/builder/api-hooks.md 8-6).
 * 계정이 있는지 알려 주지 않고 결과는 가입한 이메일로만 간다. 관리자 쪽 찾기는 PasswordFindTest
 */
class MemberFindTest extends ApiTestCase
{
    private const NEW_PASSWORD = 'Nn9!resetOne';
    private const SITE = 'https://app.example.test';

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

    private static function env(array $override = []): array
    {
        return $override + ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => 'USR010', 'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => getenv('TEST_MAIL_PORT'), 'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '',
            'MAIL_ENCRYPTION' => '', 'MAIL_FROM_ADDRESS' => 'no-reply@example.test', 'MAIL_BCC' => 'bcc@example.test', 'APP_URL' => self::SITE];
    }

    private static function open(string $path, ?ApiClient $client = null, array $env = []): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], self::env($env), ['X-Requested-With: none']);
    }

    private static function post(string $method, array $data, ?ApiClient $client = null, array $env = [], string $prefix = '/api'): ApiResponse
    {
        TestDb::exec("DELETE FROM tbl_user_limits WHERE uri NOT LIKE 'mail:%'");
        return ($client ?? new ApiClient())->request('POST', "$prefix/auth/$method", $data, self::env($env), ['Origin: '.ApiClient::base()]);
    }

    /** 찾기 폼에 적을 값 */
    private static function identity(string $id): array
    {
        return TestDb::row("SELECT id, email, tel FROM tbl_user WHERE id = '".TestDb::esc($id)."'");
    }

    /** 받은 메일 [본문까지 푼 글, …] */
    private static function mails(): array
    {
        $raw = (string)@file_get_contents(getenv('TEST_MAIL_FILE'));
        return array_map('quoted_printable_decode', array_slice(explode("=====\n", $raw), 1));
    }

    private function mailedToken(string $id, string $path = '/auth/resetPassword'): string
    {
        @unlink(getenv('TEST_MAIL_FILE'));
        TestDb::exec('DELETE FROM tbl_password_reset');
        $this->assertSame(200, self::post('findPassword', self::identity($id))->status);
        $this->assertCount(1, self::mails());
        $this->assertSame(1, preg_match('~'.preg_quote(self::SITE.$path, '~').'\?token=([0-9a-f]{64})"~', self::mails()[0], $m), self::mails()[0]);
        return $m[1];
    }

    private static function newPassword(string $token): array
    {
        return ['token' => $token, 'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD];
    }

    /** 메일로 보낼 수 없으면 화면·API·링크가 모두 없다. 관리자 쪽 방식(PASSWORD_FIND_MODE)과는 상관없다 */
    public function testOpensOnlyWhenMailCanBeSent(): void
    {
        [$id] = self::makeUser('USR010');
        $closed = [[['MAIL_HOST' => ''], []], [['APP_URL' => ''], []], [['WEB_AUTH_API' => ''], []], [[], ['SIGNUP_EMAIL_YN' => 'N']]];
        foreach ($closed as $i => [$env, $cfg]) {
            foreach (['', 'reset', 'show'] as $mode) {
                $this->clearUserCfg();
                $this->setUserCfg($cfg + ['PASSWORD_FIND_MODE' => $mode]);
                foreach (['findId', 'findPassword', 'resetPassword'] as $method) {
                    $this->assertSame(404, self::open("/auth/$method", null, $env)->status, "$method $i $mode");
                    $response = self::post($method, self::identity($id) + self::newPassword('x'), null, $env);
                    $this->assertSame(404, $response->status, "api $method $i $mode");
                    $this->assertNull($response->json['data'][0]['result'] ?? null);
                }
                if (!isset($env['WEB_AUTH_API'])) $this->assertDoesNotMatchRegularExpression('~auth/find~', self::open('/auth/login', null, $env)->body, "$i $mode");
            }
        }
        foreach (['', 'reset', 'show'] as $mode) {
            $this->clearUserCfg();
            $this->setUserCfg(['PASSWORD_FIND_MODE' => $mode]);
            foreach (['findId', 'findPassword', 'resetPassword'] as $method) $this->assertSame(200, self::open("/auth/$method")->status, "$method $mode");
        }
        $login = self::open('/auth/login?return='.rawurlencode('/about'))->body;
        foreach (['findId', 'findPassword'] as $method) $this->assertStringContainsString("/auth/$method?return=%2Fabout\"", $login);

        // 전화번호를 쓰지 않아도 아이디를 찾을 수 있다
        $this->setUserCfg(['SIGNUP_TEL_YN' => 'N']);
        $this->assertStringNotContainsString('name="tel"', self::open('/auth/findId')->body);
        $this->assertSame(200, self::post('findId', ['email' => self::identity($id)['email']])->status);
        $this->assertCount(1, self::mails());
    }

    public function testLoggedInMemberGoesHome(): void
    {
        [$id] = self::makeUser('USR010');
        $client = new ApiClient();
        $this->assertSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD], $client)->status);
        foreach (['login', 'findId', 'findPassword', 'resetPassword?token=x'] as $path) {
            $location = array_values(preg_grep('/^Location:/i', self::open("/auth/$path", $client)->headers));
            $this->assertStringEndsWith('/home', $location[0] ?? '', $path);
        }
    }

    /** 관리자 쪽 찾기로 돌아가 물어도 회원이 있는지 알 수 없다. 관리자 등급은 전과 같다 */
    public function testAdminFinderIgnoresMembers(): void
    {
        [$member] = self::makeUser('USR010');
        [$admin] = self::makeUser('USR001');
        foreach (['findId', 'findPassword'] as $method) {
            $missing = self::post($method, ['id' => 'nobody', 'email' => 'nobody@example.test', 'tel' => '01000000000'], null, [], '/admin/api');
            foreach ([[], ['user_cd' => 'USR010']] as $more) {
                $this->assertSame($missing->json, self::post($method, self::identity($member) + $more, null, [], '/admin/api')->json, $method);
            }
            $this->assertNotSame($missing->json, self::post($method, self::identity($admin), null, [], '/admin/api')->json, $method);
        }
    }

    /** 어떤 계정이든, 없는 계정이든 응답이 같다. 메일은 쓸 수 있는 회원에게만 간다 */
    public function testAnswerDoesNotTellAccounts(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'Y', 'PASSWORD_FIND_MODE' => 'reset']);
        [$member] = self::makeUser('USR010');
        [$pending] = self::makeUser('USR010', ['approve_yn' => 'N']);
        [$withdrawn] = self::makeUser('USR010', ['withdraw_yn' => 'Y']);
        [$deleted] = self::makeUser('USR010', ['del_yn' => 'Y']);
        $cases = [
            'member' => [self::identity($member), 1],
            'again' => [self::identity($member), 0],
            'pending' => [self::identity($pending), 1],
            'withdrawn' => [self::identity($withdrawn), 0],
            'deleted' => [self::identity($deleted), 0],
            'nobody' => [['id' => 'nobody', 'email' => 'nobody@example.test', 'tel' => '01000000000'], 0],
            'wrong tel' => [['tel' => '01999999999'] + self::identity($pending), 0],
            'letters in tel' => [['tel' => 'abc'] + self::identity($pending), 0],
        ];
        foreach (['USR000', 'USR001', 'USR002'] as $grade) {
            $identity = self::identity(self::makeUser($grade)[0]);
            $cases[$grade] = [$identity, 0];
            $cases["$grade user_cd"] = [$identity + ['user_cd' => $grade], 0];
        }
        $cases['member user_cd'] = [['user_cd' => 'USR000'] + self::identity(self::makeUser('USR010')[0]), 1];

        $answers = [];
        foreach (['findId', 'findPassword'] as $method) {
            foreach ($cases as $name => [$data, $count]) {
                @unlink(getenv('TEST_MAIL_FILE'));
                $response = self::post($method, $data);
                $this->assertCount($count, self::mails(), "$method $name");
                $this->assertSame(200, $response->status, "$method $name");
                $headers = preg_grep('/^(Date|Set-Cookie|X-Request|Content-Security-Policy)/i', $response->headers, PREG_GREP_INVERT);
                $answers[] = $response->body.implode("\n", $headers);
            }
        }
        $this->assertCount(1, array_unique($answers));
        $this->assertArrayNotHasKey('result', (array)($response->json['data'][0] ?? []));

        // 관리자 쪽 찾기는 그대로다
        $admin = self::identity(self::makeUser('USR001')[0]);
        $this->assertNotNull(self::post('findId', $admin, null, [], '/admin/api')->json['data'][0]['result']['id'] ?? null);
        $this->assertSame(404, self::post('findId', ['email' => 'nobody@example.test', 'tel' => '1'], null, [], '/admin/api')->status);
    }

    /** 칸의 형식 오류는 계정과 상관없이 칸에 알린다 */
    public function testFieldErrors(): void
    {
        [$id] = self::makeUser('USR010');
        $data = self::identity($id);
        foreach ([[['email' => ''], ['email']], [['email' => 'x'], ['email']], [['email' => [$data['email']]], ['email']], [['tel' => ''], ['tel']]] as [$override, $fields]) {
            $response = self::post('findPassword', $override + $data);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertSame($fields, array_column($response->json['errors'], 'param'));
        }
        $this->assertSame([], self::mails());
    }

    /** 아이디는 화면이 아니라 메일로, 60초에 한 번. 줄표가 있어도 같은 전화번호다 */
    public function testLoginIdIsMailed(): void
    {
        [$id] = self::makeUser('USR010', ['id' => $raw = '<b>'.self::uniqueId('x'), 'tel' => '010-1234-5678']);
        $data = ['email' => self::identity($id)['email'], 'tel' => '010 12345678'];
        $response = self::post('findId', $data);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertStringNotContainsString(substr($raw, 3), $response->body);

        $mail = self::mails()[0];
        $this->assertStringContainsString(htmlspecialchars($raw), $mail);
        $this->assertStringNotContainsString($raw, $mail);
        $this->assertStringContainsString(self::SITE.'/auth/login"', $mail);
        $this->assertStringNotContainsString('bcc@example.test', $mail);

        self::post('findId', $data);
        $this->assertCount(1, self::mails(), '60초 안에 다시 보내지 않음');
        TestDb::exec("UPDATE tbl_user_limits SET hour_started = hour_started - 61 WHERE uri = 'mail:find_id'");
        self::post('findId', $data);
        $this->assertCount(2, self::mails());
    }

    /** 저장된 이메일이 받는 사람을 늘리거나 줄을 바꾸는 값이면 보내지 않는다 */
    public function testBadStoredAddressGetsNoMail(): void
    {
        foreach (["a@example.test,b@example.test", "a@example.test\r\nBcc: b@example.test"] as $i => $email) {
            [$id] = self::makeUser('USR010', ['email' => $email]);
            // 요청의 이메일은 형식 검사를 지나지 못하므로 규칙을 푼 설정에서 본다
            $file = APPPATH.'config/extra/web/web_form_config.php';
            $source = file_get_contents($file);
            try {
                file_put_contents($file, str_replace('trim|required|valid_email', 'required', $source, $count));
                $this->assertGreaterThan(0, $count);
                foreach (['findId', 'findPassword'] as $method) $this->assertSame(200, self::post($method, self::identity($id))->status);
            } finally {
                file_put_contents($file, $source);
            }
            $this->assertSame([], self::mails(), (string)$i);
        }
    }

    /** 링크는 부탁한 플랫폼의 화면으로. 예전처럼 문자열로 정한 프로젝트는 어디서 부탁해도 그 화면이다 */
    public function testLinkOpensThePlatformThatAsked(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id] = self::makeUser('USR010');
        $this->mailedToken($id);
        // 관리자 쪽은 관리자 화면에 들어가는 등급만 찾는다
        [$adminId] = self::makeUser('USR001');
        $ask = function (string $prefix) use ($id, $adminId): string {
            @unlink(getenv('TEST_MAIL_FILE'));
            TestDb::exec('DELETE FROM tbl_password_reset');
            self::post('findPassword', self::identity($prefix === '/api' ? $id : $adminId), null, [], $prefix);
            return self::mails()[0];
        };
        $this->assertStringContainsString(self::SITE.'/admin/auth/resetPassword?token=', $ask('/admin/api'));

        $file = APPPATH.'config/extra/api/api_method_config.php';
        $source = file_get_contents($file);
        try {
            file_put_contents($file, $source."\n\$config['password_reset_path'] = 'my/reset';\n");
            foreach (['/api', '/admin/api'] as $prefix) $this->assertStringContainsString(self::SITE.'/my/reset?token=', $ask($prefix), $prefix);
        } finally {
            file_put_contents($file, $source);
        }
    }

    /** 링크를 여는 것만으로는 토큰이 쓰이지 않고, 한 번 바꾸면 끝난다. 열린 세션·자동 로그인·API 토큰도 끝난다 */
    public function testResetOnce(): void
    {
        [$id, $userId] = self::makeUser('USR010');
        $old = new ApiClient();
        $this->assertSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1], $old)->status);
        $this->assertSame(200, self::open('/myinfo', $old)->status);
        $autologin = $old->cookies['autologin'];

        $token = $this->mailedToken($id);
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_password_reset WHERE token_hash = '$token'"), '원문은 저장하지 않는다');
        for ($i = 0; $i < 2; $i++) {
            $page = self::open("/auth/resetPassword?token=$token");
            $this->assertSame(200, $page->status);
            $this->assertStringContainsString("name=\"token\" value=\"$token\"", $page->body);
        }
        $this->assertSame(['Referrer-Policy: no-referrer'], array_values(preg_grep('/^Referrer-Policy:/i', $page->headers)));
        $this->assertNotEmpty(preg_grep('/^Cache-Control:.*no-store/i', $page->headers));
        $this->assertStringContainsString('content="noindex"', $page->body);
        $this->assertStringNotContainsString('rel="canonical"', $page->body);

        $this->assertSame(422, self::post('resetPassword', ['password_confirm' => 'Zz9!other000'] + self::newPassword($token))->status, '틀린 입력은 토큰을 쓰지 않는다');
        $done = self::post('resetPassword', self::newPassword($token));
        $this->assertSame(200, $done->status, $done->body);
        $this->assertStringEndsWith('/auth/login', $done->json['data'][0]['redirect_to']);
        $this->assertStringNotContainsString('/web/', $done->json['data'][0]['redirect_to']);
        $this->assertStringNotContainsString($token, $done->body);
        $this->assertNoPlainPassword(self::NEW_PASSWORD, $done);

        foreach (['tbl_user_token', 'tbl_user_autologin', 'tbl_password_reset'] as $table) $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM $table WHERE user_id = $userId"), $table);
        $this->assertSame(401, self::open('/myinfo', $old)->status);
        $browser = new ApiClient();
        $browser->cookies = ['autologin' => $autologin];
        $this->assertSame(401, self::open('/myinfo', $browser)->status);
        $this->assertNotSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD])->status);
        $this->assertSame(200, self::post('login', ['id' => $id, 'password' => self::NEW_PASSWORD])->status);

        // 쓴 것·만료된 것·없는 것을 구별해 알리지 않는다
        [$other] = self::makeUser('USR010');
        $expired = $this->mailedToken($other);
        TestDb::exec('UPDATE tbl_password_reset SET expires_dt = NOW() - INTERVAL 1 MINUTE');
        $pages = $answers = [];
        foreach ([$token, $expired, str_repeat('0', 64), '', '"><script>x'] as $bad) {
            $page = self::open('/auth/resetPassword?token='.rawurlencode($bad));
            $this->assertStringNotContainsString('data-auth-form', $page->body);
            $pages[] = $page->status.preg_replace('~^.*<main|</main>.*$~s', '', $page->body);
            $response = self::post('resetPassword', self::newPassword($bad));
            $answers[] = $response->status.$response->body;
        }
        $pages[] = 200 .preg_replace('~^.*<main|</main>.*$~s', '', self::open('/auth/resetPassword?token[]=x')->body);
        $answers[] = 400 .self::post('resetPassword', ['token' => ['x']] + self::newPassword('x'))->body;
        $this->assertCount(1, array_unique($pages));
        $this->assertCount(1, array_unique($answers));
        $this->assertStringStartsWith('400', $answers[0]);
    }

    /** 옛 로그인 수단을 하나라도 지우지 못하면 비밀번호도 토큰도 그대로다 */
    public function testResetRollsBack(): void
    {
        foreach (['tbl_user_autologin', 'tbl_user_token'] as $table) {
            [$id, $userId] = self::makeUser('USR010');
            $this->assertSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1])->status);
            $token = $this->mailedToken($id);
            $before = TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId");
            TestDb::exec("CREATE TRIGGER test_keep_login BEFORE DELETE ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'");
            try {
                $this->assertSame(500, self::post('resetPassword', self::newPassword($token))->status, $table);
            } finally {
                TestDb::exec('DROP TRIGGER test_keep_login');
            }
            $this->assertSame($before, TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId"), $table);
            $this->assertSame(200, self::post('resetPassword', self::newPassword($token))->status, $table);
        }
    }

    /** 계정을 찾고 메일을 보내는 것은 응답이 나간 뒤다. 메일 서버가 느려도 응답은 늦지 않는다 */
    public function testAnswerDoesNotWaitForMail(): void
    {
        [$id] = self::makeUser('USR010');
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        foreach (['findId', 'findPassword'] as $method) {
            $body = http_build_query(self::identity($id));
            $socket = stream_socket_client(str_replace('http:', 'tcp:', ApiClient::base()), $errno, $error, 5);
            stream_set_timeout($socket, 4);
            fwrite($socket, "POST /api/auth/$method HTTP/1.1\r\nHost: 127.0.0.1\r\nX-Requested-With: XMLHttpRequest\r\nX-Test-Env: ".base64_encode(json_encode(self::env(['MAIL_PORT' => (string)$port])))
                ."\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n$body");
            $head = '';
            while (($line = fgets($socket)) !== false && rtrim($line) !== '') $head .= $line;
            $this->assertStringContainsString(' 200 ', strtok($head, "\r\n"), "$method: 메일 서버가 답하기 전에 응답이 와야 한다");
            $this->assertSame(1, preg_match('/^Content-Length: (\d+)/mi', $head, $m), $head);
            $this->assertNotNull(json_decode((string)stream_get_contents($socket, (int)$m[1]), true));

            // 메일 서버는 이제야 받고 바로 끊는다. 서버는 그때까지 보내려고 기다리고 있었다
            $mail = stream_socket_accept($server, 5);
            $this->assertNotFalse($mail, $method);
            fclose($mail);
            stream_get_contents($socket);
            fclose($socket);
        }
        fclose($server);
        // 보내지 못해도 응답은 같고, 기록에 링크의 토큰이 없다
        $this->assertSame('N', TestDb::value("SELECT success_yn FROM tbl_log_email ORDER BY log_id DESC LIMIT 1"));
        $this->assertStringNotContainsString('token=', (string)TestDb::value("SELECT debug_message FROM tbl_log_email ORDER BY log_id DESC LIMIT 1"));
    }

    /** 이메일·전화번호·토큰·비밀번호가 요청 기록과 오류 로그에 없다 */
    public function testNothingPersonalIsLogged(): void
    {
        [$id] = self::makeUser('USR010', ['tel' => '01077778888']);
        $data = self::identity($id);
        self::post('findId', $data);
        $token = $this->mailedToken($id);
        self::post('resetPassword', self::newPassword(str_repeat('f', 64)));
        self::post('resetPassword', self::newPassword($token));
        $logs = implode('', array_map('file_get_contents', glob(APPPATH.'logs/log-*.php')));
        foreach ([$data['email'], $data['tel'], $token, self::NEW_PASSWORD] as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
            $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_rest_logs WHERE CONCAT(uri, COALESCE(params, '')) LIKE '%$secret%'"));
        }
    }

    /** 세 API 모두 CAPTCHA 자리와 요청 횟수 제한을 지난다. 관리자 재설정은 CAPTCHA 자리를 부르지 않는다(전과 같음) */
    public function testCheckHumanAndLimits(): void
    {
        [$id] = self::makeUser('USR010');
        $file = APPPATH.'controllers/api/Auth.php';
        $source = file_get_contents($file);
        $data = self::identity($id) + self::newPassword('x');
        try {
            $changed = preg_replace('/(protected function checkHuman\(string \$action\): void\s*\{)/', "$1\n\$this->response(['code' => BAD_REQUEST, 'msg' => \"human \$action\"]);", $source, 1, $count);
            $this->assertSame(1, $count);
            file_put_contents($file, $changed);
            foreach (['findId', 'findPassword', 'resetPassword'] as $method) $this->assertSame("human $method", self::post($method, $data)->json['msg'], $method);
            $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
            $this->assertStringNotContainsString('human', self::post('resetPassword', $data, null, [], '/admin/api')->body);
        } finally {
            file_put_contents($file, $source);
        }
        $this->assertSame([], self::mails());

        foreach (['findId' => 10, 'findPassword' => 5, 'resetPassword' => 5] as $method => $limit) {
            TestDb::exec("DELETE FROM tbl_user_limits WHERE uri NOT LIKE 'mail:%'");
            $statuses = [];
            for ($i = 0; $i <= $limit; $i++) $statuses[] = (new ApiClient())->request('POST', "/api/auth/$method", $data, self::env())->status;
            $this->assertSame(401, array_pop($statuses), $method);
            $this->assertNotContains(401, $statuses, $method);
        }
    }

    public function testFormsAreAccessible(): void
    {
        [$id] = self::makeUser('USR010');
        $token = $this->mailedToken($id);
        $forms = [
            '/auth/findId' => ['email' => 'email', 'tel' => 'tel'],
            '/auth/findPassword' => ['id' => 'username', 'email' => 'email', 'tel' => 'tel'],
            "/auth/resetPassword?token=$token" => ['password' => 'new-password', 'password_confirm' => 'new-password'],
        ];
        foreach ($forms as $path => $fields) {
            $html = self::open($path)->body;
            $document = new DOMDocument();
            @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
            $xpath = new DOMXPath($document);
            $this->assertSame(1, $xpath->query('//h1')->length, $path);
            $form = $xpath->query('//form[@data-auth-form]')->item(0);
            $this->assertSame('post', strtolower($form->getAttribute('method')));
            $this->assertStringEndsWith('/api'.strtok($path, '?'), $form->getAttribute('action'));
            $this->assertSame(array_keys($fields), array_map(function ($node) { return $node->getAttribute('name'); }, iterator_to_array($xpath->query('.//input[not(@type="hidden")]', $form))));
            foreach ($fields as $name => $autocomplete) {
                $input = $xpath->query("//input[@name='$name']")->item(0);
                $this->assertSame($autocomplete, $input->getAttribute('autocomplete'), $name);
                $label = $xpath->query("//label[@for='{$input->getAttribute('id')}']")->item(0);
                $this->assertDoesNotMatchRegularExpression('/^$|user\.|member\./', trim($label->textContent), $name);
                foreach (explode(' ', $input->getAttribute('aria-describedby')) as $ref) $this->assertSame(1, $xpath->query("//*[@id='$ref']")->length, $ref);
            }
            $this->assertStringContainsString('content="noindex"', $html);
            $this->assertStringNotContainsString('member.', strip_tags(preg_replace('~<(script|style).*?</\1>~s', '', $html)), '번역되지 않은 문구');
        }
    }
}
