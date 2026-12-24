<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 사용자 페이지의 로그인·가입·로그아웃과 회원 등급 USR010 (빌더-201, docs/builder/api-hooks.md 8-4)
 */
class MemberAuthTest extends ApiTestCase
{
    use DemoResource;

    private const ENV = ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => 'USR010'];
    private const LOGIN_FAILED = 4048;
    private const CLASS_NAME = 'memberdemo';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $screen = ['category' => 'blank'];
        self::makeDemo(self::CLASS_NAME, [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
                'index' => $screen + ['access' => 'public'],
                'mine' => $screen + ['access' => 'member'],
                'grade' => $screen + ['access' => ['USR000']],
            ]],
        ], '    public function index() { echo "screen:index"; }
    public function mine($id = 0) { echo "screen:mine"; }
    public function grade() { echo "screen:grade"; }', 'web');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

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

    private function loginOnWeb(string $id): ApiClient
    {
        $client = new ApiClient();
        self::open('/auth/login', $client);
        $response = self::post('login', ['id' => $id, 'password' => self::PASSWORD], $client, ['Origin: '.ApiClient::base()]);
        $this->assertSame(200, $response->status, $response->body);
        return $client;
    }

    private static function signupData(array $override = []): array
    {
        $id = self::uniqueId('mb');
        return array_merge(['id' => $id, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD, 'name' => '회원', 'email' => $id.'@example.test', 'tel' => '01055550000'], $override);
    }

    private static function location(ApiResponse $response): string
    {
        $lines = array_values(preg_grep('/^Location:/i', $response->headers));
        return $lines ? trim(substr($lines[0], 9)) : '';
    }

    private static function redirectOf(ApiResponse $response): string
    {
        return preg_match('/data-redirect="([^"]*)"/', $response->body, $m) ? html_entity_decode($m[1], ENT_QUOTES) : '';
    }

    /** 가입 → 로그인 → 회원 화면 → 로그아웃 */
    public function testSignupLoginLogout(): void
    {
        $data = self::signupData();
        $this->assertSame(200, self::open('/auth/signup')->status);
        $response = self::post('signup', $data, null, ['Origin: '.ApiClient::base()]);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertNoPlainPassword(self::PASSWORD, $response);
        $this->assertSame('회원', TestDb::value("SELECT c.cd_name FROM tbl_user u JOIN tbl_sys_code c ON c.cmb_cd = u.user_cd WHERE u.id = '{$data['id']}' AND u.user_cd = 'USR010'"));

        $client = new ApiClient();
        self::open('/auth/login', $client);
        $before = $client->cookies;
        $this->assertNotEmpty($before);
        $response = self::post('login', ['id' => $data['id'], 'password' => self::PASSWORD], $client);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertNotSame($before, array_intersect_key($client->cookies, $before), '로그인 뒤 세션 ID 가 같으면 안 됨');
        $this->assertStringContainsString('screen:mine', self::open('/'.self::CLASS_NAME.'/mine', $client)->body);

        // 로그인한 회원은 로그인·가입 화면 대신 첫 화면으로
        foreach (['/auth', '/auth/login', '/auth/signup'] as $path) $this->assertStringEndsWith('/home', self::location(self::open($path, $client)), $path);

        // 화면을 여는 것(GET)만으로는 로그아웃되지 않는다
        $page = self::open('/auth/logout', $client);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('data-auth-form="logout"', $page->body);
        self::open('/api/auth/logout', $client);
        $this->assertSame(200, self::open('/'.self::CLASS_NAME.'/mine', $client)->status);
        $this->assertSame(403, self::post('logout', [], $client, ['Origin: http://evil.example'])->status);
        $this->assertSame(200, self::open('/'.self::CLASS_NAME.'/mine', $client)->status);

        $this->assertSame(200, self::post('logout', [], $client, ['Origin: '.ApiClient::base()])->status);
        $this->assertSame(401, self::open('/'.self::CLASS_NAME.'/mine', $client)->status);
    }

    /** 자동 로그인을 쓰던 브라우저도 로그아웃하면 다시 로그인되지 않는다 */
    public function testLogoutEndsAutologin(): void
    {
        [$id, $userId] = self::makeUser('USR010');
        $client = new ApiClient();
        $this->assertSame(200, self::post('login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1], $client)->status);
        $this->assertNotEmpty($client->cookies['autologin'] ?? '');
        $key = $client->cookies['autologin'];
        $this->assertSame(200, self::post('logout', [], $client)->status);
        $this->assertSame(401, self::open('/'.self::CLASS_NAME.'/mine', $client)->status);
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user_autologin WHERE user_id = $userId"));
        $client->cookies = ['autologin' => $key];
        $this->assertSame(401, self::open('/'.self::CLASS_NAME.'/mine', $client)->status, '지운 키를 다시 보내도');
    }

    /** 가입 등급에 관리자 등급을 적은 설정은 가입을 닫는다 */
    public function testAdminGradeClosesSignup(): void
    {
        foreach (['USR000', 'USR001', 'USR002', ' USR000'] as $grade) {
            $env = ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => $grade];
            $data = self::signupData();
            $this->assertSame(404, self::post('signup', $data, null, [], $env)->status, $grade);
            $this->assertSame(404, self::open('/auth/signup', null, $env)->status, $grade);
            $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '{$data['id']}'"), $grade);
        }
    }

    /** 등급·승인·탈퇴·번호 같은 칸은 요청으로 정하지 못한다 */
    public function testSignupColumnsAreServerSide(): void
    {
        $this->setUserCfg(['APPROVE_YN' => 'Y']);
        $data = self::signupData(['user_cd' => 'USR000', 'approve_yn' => 'Y', 'withdraw_yn' => 'Y', 'del_yn' => 'Y', 'user_id' => 1, 'user_api_key' => str_repeat('a', 32), 'created_id' => 1, 'memo' => 'x', 'is_admin' => 1, 'is_sys_admin' => 1]);
        $response = self::post('signup', $data);
        $this->assertSame(201, $response->status, $response->body);
        $row = TestDb::row("SELECT user_cd, approve_yn, withdraw_yn, del_yn, user_api_key, memo, user_id > 1 AS is_new FROM tbl_user WHERE id = '{$data['id']}'");
        $this->assertSame(['user_cd' => 'USR010', 'approve_yn' => 'N', 'withdraw_yn' => 'N', 'del_yn' => 'N', 'user_api_key' => null, 'memo' => null, 'is_new' => '1'], $row);
        $this->assertArrayHasKey('notice', $response->json['data'][0]);
        $this->assertSame(4033, self::post('login', ['id' => $data['id'], 'password' => self::PASSWORD])->code(), '승인 전에는 로그인하지 못한다 (기존 동작)');
    }

    /** 검사를 돌아가지 못한다: JSON 본문을 폼으로 읽은 값으로 지나기, 남의 user_id 를 붙여 중복 검사 지나기 */
    public function testSignupChecksWhatItSaves(): void
    {
        $good = self::signupData();
        $data = ['password' => 'weak', 'password_confirm' => 'weak'] + self::signupData() + ['x' => '&'.http_build_query($good).'&y='];
        $response = self::post('signup', $data, null, ['Content-Type: application/json']);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id IN ('{$good['id']}', '{$data['id']}')"));

        [$existing, $userId] = self::makeUser('USR010');
        $response = self::post('signup', self::signupData(['id' => $existing, 'user_id' => $userId]));
        $this->assertContains($response->status, [409, 422], $response->body);
        $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$existing'"));
    }

    /** 표의 칸보다 긴 값은 500 이 아니라 칸 오류 */
    public function testSignupRejectsTooLongValues(): void
    {
        foreach (['id' => str_repeat('a', 21), 'name' => str_repeat('가', 31), 'email' => str_repeat('a', 95).'@a.test', 'tel' => str_repeat('1', 21)] as $field => $value) {
            $response = self::post('signup', self::signupData([$field => $value]));
            $this->assertSame(422, $response->status, $field.substr($response->body, 0, 300));
            $this->assertSame([$field], array_column($response->json['errors'], 'param'), $field);
        }
    }

    /** 회원은 관리자 화면·API 를 쓰지 못한다 */
    public function testMemberCannotEnterAdmin(): void
    {
        [$id] = self::makeUser('USR010');
        foreach (['/admin', '/admin/dashboard', '/admin/administrators', '/admin/myInfo', '/admin/userApprovals', '/admin/system/sysCfg'] as $path) {
            $client = $this->loginOnWeb($id);
            $response = self::open($path, $client);
            $this->assertNotSame(200, $response->status, $path);
            TestDb::exec('DELETE FROM tbl_user_limits');
        }
        $client = $this->loginOnWeb($id);
        $client->token = (string)TestDb::value("SELECT t.token FROM tbl_user_token t JOIN tbl_user u ON u.user_id = t.user_id WHERE u.id = '$id'");
        foreach (['true', 'false'] as $caching) {
            foreach (['administrators', 'partners', 'articles', 'companies', 'sysCfg', 'userApprovals', 'menuAuth'] as $api) {
                $this->assertSame(403, $client->request('GET', "/admin/api/$api", [], self::ENV + ['CACHING_MENU' => $caching])->status, "$api $caching");
            }
        }
        // 관리자 로그인 화면으로 로그인해도 같다
        $client = $this->login($id);
        $response = self::open('/admin/dashboard', $client);
        $this->assertStringEndsWith('/', self::location($response));
        $this->assertStringNotContainsString('/admin', self::location($response));
        // 주소를 여는 것만으로 사용자 페이지에서 로그아웃되지 않는다
        $this->assertSame(200, self::open('/myinfo', $client)->status);

        // 첫 주소가 관리자 화면이면 서로 되돌려 보내지 않고 로그인 화면에서 끝난다
        $file = APPPATH.'config/extra/custom_routes.php';
        $source = file_get_contents($file);
        try {
            file_put_contents($file, str_replace("\$route['default_platform'] = 'web';", "\$route['default_platform'] = 'admin';", $source, $count));
            $this->assertSame(1, $count);
            $path = '/dashboard';
            for ($i = 0; $i < 5 && $path !== ''; $i++) {
                $response = self::open($path, $client);
                $path = (string)parse_url(self::location($response), PHP_URL_PATH);
            }
            $this->assertSame(['', 200], [$path, $response->status]);
            $this->assertStringContainsString('name="password"', $response->body);
        } finally {
            file_put_contents($file, $source);
        }
    }

    /** 메뉴 권한 행을 회원 등급에 주어도 관리자 API 는 열리지 않는다 */
    public function testMenuAuthRowDoesNotOpenAdminApi(): void
    {
        [$id] = self::makeUser('USR010');
        $client = $this->login($id);
        try {
            foreach (['administrators', 'articles'] as $api) {
                self::grant('USR010', $api, '111111');
                $response = $client->request('GET', "/admin/api/$api", [], self::ENV + ['CACHING_MENU' => 'true']);
                $this->assertSame(403, $response->status, $api);
            }
        } finally {
            TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR010'");
        }
    }

    public function testScreensFollowSettings(): void
    {
        // 로그인을 쓰지 않는 프로젝트: 화면이 없고, 회원 화면의 거부는 첫 화면으로
        foreach (['/auth', '/auth/login', '/auth/signup', '/auth/logout'] as $path) {
            $this->assertSame(404, self::open($path, null, ['WEB_AUTH_API' => '', 'SIGNUP_USER_CD' => 'USR010'])->status, $path);
        }
        $this->assertMatchesRegularExpression('~location\.href="[^"]*home"~', self::open('/'.self::CLASS_NAME.'/mine', null, ['WEB_AUTH_API' => ''])->body);

        // 가입을 받지 않는 프로젝트
        $env = ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => ''];
        $this->assertSame(404, self::open('/auth/signup', null, $env)->status);
        $this->assertStringNotContainsString('auth/signup', self::open('/auth/login', null, $env)->body);
        $this->assertStringContainsString('auth/signup', self::open('/auth/login')->body);
        // 찾기·재설정은 메일을 보낼 수 있어야 열린다 (MemberFindTest)
        foreach (['findId', 'findPassword', 'resetPassword'] as $method) $this->assertSame(404, self::open("/auth/$method")->status, $method);
    }

    /** 위 메뉴의 링크: 쓰지 않는 화면은 없고, 비로그인에게는 로그인·가입, 회원에게는 로그아웃 */
    public function testMenuLinks(): void
    {
        [$id] = self::makeUser('USR010');
        $signupOff = ['WEB_AUTH_API' => 'TRUE', 'SIGNUP_USER_CD' => ''];
        foreach ([[null, self::ENV, ['login', 'signup']], [null, $signupOff, ['login']], [null, ['WEB_AUTH_API' => ''], []], [$this->loginOnWeb($id), self::ENV, ['logout']]] as [$client, $env, $expected]) {
            preg_match_all('~href="[^"]*/auth/(\w+)"~', self::open('/home', $client, $env)->body, $m);
            sort($m[1]);
            $this->assertSame($expected, array_values(array_unique($m[1])));
        }
        // 라우터에서 난 404 는 공개 화면의 링크만
        $response = self::open('/no-such-page');
        $this->assertSame(404, $response->status);
        $this->assertMatchesRegularExpression('~href="[^"]*/home"~', $response->body, '메뉴가 그려져 있다');
        $this->assertStringNotContainsString('/auth/', $response->body);
    }

    public function testFormsAreAccessible(): void
    {
        $login = self::open('/auth/login')->body;
        $signup = self::open('/auth/signup')->body;
        foreach ([[$login, ['id' => 'username', 'password' => 'current-password']],
            [$signup, ['id' => 'username', 'password' => 'new-password', 'password_confirm' => 'new-password', 'name' => 'name', 'email' => 'email', 'tel' => 'tel']]] as [$html, $fields]) {
            $document = new DOMDocument();
            @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
            $xpath = new DOMXPath($document);
            $this->assertSame(1, $xpath->query('//h1')->length);
            $form = $xpath->query('//form[@data-auth-form]')->item(0);
            $this->assertSame('post', strtolower($form->getAttribute('method')), '스크립트가 없어도 비밀번호가 주소에 붙지 않게');
            $this->assertSame(array_keys($fields), array_map(function ($node) { return $node->getAttribute('name'); }, iterator_to_array($xpath->query('.//input', $form))));
            foreach ($fields as $name => $autocomplete) {
                $input = $xpath->query("//input[@name='$name']")->item(0);
                $this->assertSame($autocomplete, $input->getAttribute('autocomplete'), $name);
                $this->assertTrue($input->hasAttribute('required'), $name);
                $label = $xpath->query("//label[@for='{$input->getAttribute('id')}']")->item(0);
                $this->assertDoesNotMatchRegularExpression('/^$|user\./', trim($label->textContent), $name);
                foreach (explode(' ', $input->getAttribute('aria-describedby')) as $id) $this->assertSame(1, $xpath->query("//*[@id='$id']")->length, $id);
            }
            $this->assertStringContainsString('content="noindex"', $html);
            $this->assertStringNotContainsString('jquery', strtolower($html), '빌더 스크립트를 쓰지 않는다');
        }
        // 가입 필드 설정(환경값)을 따른다
        $this->setUserCfg(['SIGNUP_EMAIL_YN' => 'N', 'SIGNUP_TEL_YN' => 'N']);
        $html = self::open('/auth/signup')->body;
        $this->assertStringNotContainsString('name="email"', $html);
        $this->assertStringNotContainsString('name="tel"', $html);
    }

    /** 거부한 화면의 주소를 로그인 화면에 넘기고, 로그인 뒤 사이트 안 경로로만 돌아간다 */
    public function testReturnPath(): void
    {
        $path = '/'.self::CLASS_NAME.'/mine/7?a=1&b=%2F';
        $response = self::open($path);
        $this->assertSame(401, $response->status);
        $this->assertSame(1, preg_match('~location\.href=(".*?");~', $response->body, $m), $response->body);
        $url = json_decode($m[1]);
        $this->assertStringEndsWith('/auth?return='.rawurlencode($path), $url);

        $login = self::open(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY));
        $this->assertStringEndsWith($path, self::redirectOf($login));
        // 가입하러 갔다 와도 이어진다
        $this->assertStringContainsString('auth/signup?return='.rawurlencode($path), $login->body);
        $this->assertStringContainsString('auth/login?return='.rawurlencode($path), self::open('/auth/signup?return='.rawurlencode($path))->body);

        foreach (['//evil.test', '/\\evil.test', 'https://evil.test', "/\t/evil.test", '/%2Fevil.test', '/%5Cevil.test', '/auth/logout', '/x/../auth/login', '/admin', '/"><script>x</script>'] as $bad) {
            $html = self::open('/auth/login?return='.rawurlencode($bad));
            $this->assertSame(200, $html->status);
            $this->assertStringNotContainsString('<script>x', $html->body);
            if (strpos($bad, '"') === false) $this->assertStringEndsWith('/home', self::redirectOf($html), $bad);
        }
        $this->assertStringEndsWith('/home', self::redirectOf(self::open('/auth/login?return[]=/x')));

        // 등급이 달라 거부한 화면(403)은 로그인으로 보내지 않으므로 넘기지 않는다. 되풀이도 없다
        [$id] = self::makeUser('USR010');
        $response = self::open('/'.self::CLASS_NAME.'/grade', $this->loginOnWeb($id));
        $this->assertSame(403, $response->status);
        $this->assertStringNotContainsString('return=', $response->body);
        $this->assertStringNotContainsString('return=', self::open('/auth/logout')->body);
    }

    /** 로그인 전 요청도 다른 사이트에서 보낸 것은 받지 않는다. Origin 이 없는 호출(앱·서버)과 관리자 로그인은 그대로 */
    public function testOriginOfRequestsBeforeLogin(): void
    {
        [$id] = self::makeUser('USR010');
        $credentials = ['id' => $id, 'password' => self::PASSWORD];
        foreach (['login', 'signup', 'findId', 'findPassword', 'resetPassword'] as $method) {
            foreach (['Origin: http://evil.example', 'Origin: null', 'Referer: http://evil.example/x', 'Origin: http://127.0.0.1.evil.example'] as $header) {
                $this->assertSame(403, self::post($method, $method === 'signup' ? self::signupData() : $credentials, null, [$header])->status, "$method $header");
            }
        }
        $this->assertSame(200, self::post('login', $credentials)->status, 'Origin 없음');
        $this->assertSame(200, self::post('login', $credentials, null, ['Origin: '.ApiClient::base()])->status, '같은 사이트');
        $site = self::ENV + ['APP_URL' => 'https://site.example.test'];
        foreach (['https://site.example.test', 'https://site.example.test:443'] as $origin) $this->assertSame(200, self::post('login', $credentials, null, ["Origin: $origin"], $site)->status, $origin);
        // 같은 호스트라도 다른 포트의 서비스는 다른 출처다
        foreach (['https://site.example.test:80', 'http://site.example.test:443', 'https://site.example.test:8443'] as $origin) $this->assertSame(403, self::post('login', $credentials, null, ["Origin: $origin"], $site)->status, $origin);

        [$admin] = self::makeUser('USR001');
        $credentials['id'] = $admin;
        $this->assertSame(200, (new ApiClient())->request('POST', '/admin/api/auth/login', $credentials, [], ['Origin: '.ApiClient::base()])->status);
        $this->assertSame(200, (new ApiClient())->request('POST', '/admin/api/auth/login', $credentials)->status);
        $this->assertSame(403, (new ApiClient())->request('POST', '/admin/api/auth/login', $credentials, [], ['Origin: http://evil.example'])->status);
    }

    /** 회원 토큰을 붙이거나 토큰을 바꿔 가며 보내도 IP 별 한도를 피하지 못한다 */
    public function testMemberTokenDoesNotSkipLimits(): void
    {
        $clients = [$this->login(self::makeUser('USR010')[0]), $this->login(self::makeUser('USR010')[0])];
        [$victim] = self::makeUser('USR010');
        foreach (['login' => 10, 'signup' => 10, 'findId' => 10, 'findPassword' => 5] as $method => $limit) {
            TestDb::exec('DELETE FROM tbl_user_limits');
            for ($i = 0; $i < $limit; $i++) {
                $this->assertNotSame(401, self::post($method, ['id' => $victim, 'password' => 'wrong'], $clients[$i % 2])->status, "$method $i");
            }
            foreach ($clients as $client) $this->assertSame(401, self::post($method, ['id' => $victim, 'password' => 'wrong'], $client)->status, $method);
        }
    }

    /** 없는 아이디와 틀린 비밀번호를 구별할 수 없다 */
    public function testLoginDoesNotTellAccounts(): void
    {
        [$id] = self::makeUser('USR010');
        [$withdrawn] = self::makeUser('USR010', ['withdraw_yn' => 'Y']);
        $bodies = [];
        foreach ([$id, $withdrawn, 'nobody'.uniqid()] as $name) {
            $response = self::post('login', ['id' => $name, 'password' => 'wrong1']);
            $this->assertSame(self::LOGIN_FAILED, $response->code());
            $bodies[] = $response->body;
        }
        $this->assertCount(1, array_unique($bodies));
    }
}
