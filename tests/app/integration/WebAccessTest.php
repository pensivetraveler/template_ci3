<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 사용자 페이지(web)를 여는 기준: route methods 의 access, methods 에 없는 주소 404, 관리자 메뉴와 섞이지 않음
 * (빌더-190, docs/builder/v5-web-pages.md 2-4)
 */
class WebAccessTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'webdemo';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $fields = [
            ['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'],
            ['field' => 'name', 'label' => 'lang:company.company_name'],
        ];
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'];
        $screen = ['category' => 'blank'];
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'methods' => [
                    // 함수 없이 widgets 만 적은 기준 화면. 회원 화면의 블록은 회원에게만 보인다
                    'index' => $screen + ['access' => 'public', 'widgets' => [
                        ['id' => 'openlist', 'component' => 'block.list', 'settings' => ['resource' => self::CLASS_NAME, 'method' => 'openItems']],
                        ['id' => 'memberlist', 'component' => 'block.list', 'settings' => ['resource' => self::CLASS_NAME, 'method' => 'memberItems']],
                        ['id' => 'newform', 'component' => 'block.form', 'settings' => ['resource' => self::CLASS_NAME]],
                    ]],
                    'openItems' => $list + ['access' => 'public', 'widgets' => [['id' => 'l1', 'component' => 'block.list']]],
                    'memberItems' => $list + ['access' => 'member', 'widgets' => [['id' => 'l1', 'component' => 'block.list']]],
                    'open' => $screen + ['access' => 'public'],
                    'guest' => $screen + ['access' => 'guest'],
                    'member' => $screen + ['access' => 'member'],
                    'grade' => $screen + ['access' => ['USR010']],
                    'missing' => $screen,
                    'typo' => $screen + ['access' => 'publik'],
                    // 화면이 아닌 물려받은 함수, 아직 만들지 않은 화면
                    'getClassList' => $screen + ['access' => 'public'],
                    'downloader' => ['category' => 'action', 'access' => 'public'],
                    'planned' => $screen + ['access' => 'public'],
                    // 빌더의 화면 함수
                    'list' => $list + ['access' => 'public'],
                    'add' => ['category' => 'form', 'type' => 'base', 'mode' => 'create', 'access' => 'member'],
                ],
            ],
            'list' => $fields,
            'form' => $fields,
        ], implode("\n", array_map(function ($name) {
            return "    public function {$name}() { echo 'screen:{$name}'; }";
        }, ['open', 'guest', 'member', 'grade', 'missing', 'typo', 'unlisted'])), 'web');

        // 기준 메서드 index: 뷰 파일만 있는 화면과 아무것도 없는(아직 만들지 않은) 화면
        foreach (['webview', 'webempty'] as $class) {
            self::makeDemo($class, ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $screen + ['access' => 'public']]]], '', 'web');
        }
        self::writeDemo('views/web/webview/index.php', 'view:webview');

        // 기준 메서드 index 를 redirectUri 로만 정한 화면
        self::makeDemo('webmove', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $screen + ['access' => 'public', 'properties' => ['redirectUri' => 'home']]]]], '', 'web');

        // 목록은 회원에게 열고 딸린 폼·상세는 등급을 좁힌 화면. downloader 는 methods 에 적지 않았다
        $secret = [['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'secret', 'label' => 'secret-label']];
        $child = $list + ['access' => 'member', 'properties' => ['formExist' => true, 'formConfig' => 'webside', 'viewConfig' => 'webside']];
        self::makeDemo('webside', [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'list'],
                'methods' => [
                    'list' => $child,
                    'board' => $screen + ['access' => 'member', 'widgets' => [['id' => 'side', 'component' => 'block.list', 'settings' => ['resource' => 'webside']]]],
                    'dates' => $screen + ['access' => 'member', 'layout' => ['allowed' => ['page', 'fragment', 'modal']], 'widgets' => [['id' => 'cal', 'component' => 'block.calendar', 'settings' => ['resource' => 'webside', 'start' => 'created_dt', 'title_field' => 'name']]]],
                    'add' => ['category' => 'form', 'type' => 'base', 'mode' => 'create', 'access' => ['USR000']],
                    'edit' => ['category' => 'form', 'type' => 'base', 'mode' => 'update', 'access' => ['USR000']],
                    'view' => ['category' => 'view', 'type' => 'base', 'access' => ['USR000']],
                ],
            ],
            'list' => $fields, 'form' => $secret, 'view' => $secret,
        ], '    public function downloader($key = 0) { echo "own-downloader"; }', 'web');

        // list 설정이 없어 다른 이름의 폼 설정에서 열을 읽는 목록
        $sideForm = ['category' => 'form', 'type' => 'base', 'access' => ['USR000']];
        self::makeDemo('webcols', [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'list'],
                'methods' => [
                    'list' => $list + ['access' => 'member', 'properties' => ['formExist' => true, 'formConfig' => 'webmore']],
                    'board' => $screen + ['access' => 'member', 'widgets' => [['id' => 'few', 'component' => 'block.list', 'settings' => ['resource' => 'webcols', 'fields' => ['more']]]]],
                    'add' => $sideForm + ['mode' => 'create'],
                    'edit' => $sideForm + ['mode' => 'update'],
                ],
            ],
            'form' => [$fields[0], $fields[1] + ['list' => true]],
        ], '', 'web');
        self::makeDemo('webmore', [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $screen]],
            'form' => [$fields[0], ['field' => 'more', 'label' => 'more-label', 'list' => true], ['field' => 'rest', 'label' => 'rest-label', 'list' => true]],
        ], '', 'web');

        // 옮길 곳이 자기 자신인 화면
        self::makeDemo('weblegacy', [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'main', 'allowNoLogin' => true],
                'methods' => ['main' => $screen, 'closed' => $screen + ['access' => 'member'], 'login' => $screen + ['access' => 'guest'], 'downloader' => ['category' => 'action', 'access' => 'member']],
            ],
        ], '    public function main() { echo "screen:main"; }
    public function closed() { $this->fail(); }
    public function login() { echo "screen:login"; }
    public function downloader($key = 0) { parent::downloader($key); }
    protected function checkLoggedIn() { $this->noLoginRedirect = "weblegacy/closed"; $this->loggedInRedirect = "weblegacy/login"; parent::checkLoggedIn(); }', 'web');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private static function location(ApiResponse $response): string
    {
        $lines = array_values(preg_grep('/^Location:/i', $response->headers));
        return $lines ? trim(substr($lines[0], 9)) : '';
    }

    public function testAccessByLogin(): void
    {
        [$member] = self::makeUser('USR010');
        [$other] = self::makeUser('USR011');
        $clients = ['비로그인' => new ApiClient(), '회원' => $this->login($member), '다른 등급' => $this->login($other), '관리자' => $this->systemAdmin()];
        $expected = [
            'open' => [200, 200, 200, 200],
            'guest' => [200, 302, 302, 302],
            'member' => [401, 200, 200, 200],
            'grade' => [401, 200, 403, 403],
            'missing' => [401, 200, 200, 200],
            'typo' => [401, 403, 403, 403],
        ];
        foreach ($expected as $method => $statuses) {
            foreach (array_combine(array_keys($clients), $statuses) as $who => $status) {
                $response = $clients[$who]->request('GET', '/'.self::CLASS_NAME.'/'.$method);
                $this->assertSame($status, $response->status, "$method $who");
                $assert = $status === 200 ? 'assertStringContainsString' : 'assertStringNotContainsString';
                $this->$assert("screen:$method", $response->body, "$method $who");
                if ($status === 302) $this->assertStringEndsWith('/home', self::location($response), "$method $who");
                if (in_array($status, [401, 403], true)) $this->assertMatchesRegularExpression('~location\.href=.*home~', $response->body, "$method $who");
            }
        }
    }

    /** 주소로 열리는 것은 methods 에 적은 화면뿐이다. 누가 불러도 같다 */
    public function testOnlyRouteMethodsAreOpen(): void
    {
        [$member] = self::makeUser('USR010');
        foreach (['비로그인' => new ApiClient(), '회원' => $this->login($member), '관리자' => $this->systemAdmin()] as $who => $client) {
            $this->assertSame(200, $client->request('GET', '/home')->status, $who);
            foreach (['downloader/1', 'logging/x', 'getAttachCd/a.png', 'switchLang', 'web_sendmail/a/b/c', 'response', 'list', 'blank', 'add', 'excel', 'fragment', 'fragment/list',
                'addSystemUser', 'getSystemUserColumn', 'getClassList', 'getMethodList/home', 'getMenuBaseAuth/a/b', 'reorderList/a/b/c', 'addFormAssets/a', '_remap/index', '__construct', 'Index', 'none'] as $path) {
                $this->assertSame(404, $client->request('GET', "/home/$path")->status, "/home/$path $who");
            }
            // methods 에 적어도 물려받은 도우미는 화면이 아니고, methods 에 없으면 컨트롤러에 적은 함수도 열리지 않는다
            foreach (['getClassList', 'downloader', 'downloader/1', 'planned', 'unlisted'] as $path) {
                $this->assertSame(404, $client->request('GET', '/'.self::CLASS_NAME."/$path")->status, "$path $who");
            }
            $this->assertSame(404, $client->request('GET', '/common/list')->status, $who);
            $this->assertSame(404, $client->request('GET', '/webempty')->status, $who);
            $this->assertStringContainsString('view:webview', $client->request('GET', '/webview')->body, $who);
        }

        $this->assertStringEndsWith('/home?a=1', self::location((new ApiClient())->request('GET', '/?a=1')));
    }

    public function testBlocksFollowTheirScreenAccess(): void
    {
        [$member] = self::makeUser('USR010');
        $guest = (new ApiClient())->request('GET', '/'.self::CLASS_NAME);
        $this->assertSame(200, $guest->status, substr($guest->body, 0, 300));
        $this->assertStringContainsString('data-widget="openlist"', $guest->body);
        $this->assertStringNotContainsString('data-widget="memberlist"', $guest->body);
        $this->assertStringNotContainsString('data-widget="newform"', $guest->body, '등록 화면은 회원만');

        $client = $this->login($member);
        $this->assertStringContainsString('data-widget="list-table"', (new ApiClient())->request('GET', '/'.self::CLASS_NAME.'/list')->body);
        $response = $client->request('GET', '/'.self::CLASS_NAME.'/add');
        $this->assertSame(200, $response->status, substr($response->body, -300));
        $this->assertStringContainsString('data-widget="add-form"', $response->body);

        $body = $client->request('GET', '/'.self::CLASS_NAME)->body;
        foreach (['openlist', 'memberlist', 'newform'] as $id) $this->assertStringContainsString("data-widget=\"$id\"", $body);
    }

    /** 목록에 저절로 붙는 옆 폼·모달 상세도 그 화면(add·edit·view)의 access 를 따른다 */
    public function testListChildrenFollowAccess(): void
    {
        [$member] = self::makeUser('USR010');
        $clients = [[$this->login($member), false], [$this->systemAdmin(), true]];
        foreach ($clients as [$client, $isOpen]) {
            foreach (['list', 'board', 'fragment/list/list-table?layout=fragment', 'fragment/board/side?layout=fragment'] as $path) {
                $response = $client->request('GET', "/webside/$path");
                $this->assertSame(200, $response->status, $path.substr($response->body, -300));
                $this->assertSame($isOpen, strpos($response->body, 'secret') !== false, $path);
            }
            $this->assertSame($isOpen ? 200 : 403, $client->request('GET', '/webside/add')->status);
            // 모달로 쌓는 목록·달력이 상세와 폼을 여는 주소
            foreach (['fragment/list/list-table?layout=modal&mode=manage' => 'webside/list/list-', 'fragment/dates/cal?layout=fragment' => 'webside/dates/cal-modal'] as $path => $source) {
                $response = $client->request('GET', "/webside/$path");
                $this->assertSame(200, $response->status, $path.substr($response->body, -300));
                $this->assertSame($isOpen, strpos(str_replace('\\/', '/', $response->body), $source) !== false, $path);
            }
        }
    }

    /** 등록·수정 화면을 열 수 없어 옆 폼이 빠져도 목록의 열은 같다 */
    public function testListColumnsDoNotDependOnTheSideForm(): void
    {
        [$member] = self::makeUser('USR010');
        foreach ([$this->login($member), $this->systemAdmin()] as $client) {
            foreach (['list' => ['more', 'rest'], 'board' => ['more']] as $path => $expected) {
                $response = $client->request('GET', "/webcols/$path");
                $this->assertSame(200, $response->status, $path.substr($response->body, -300));
                preg_match_all('/"LIST_COLUMNS":(\[.*?\}\])/s', $response->body, $found);
                preg_match_all('/"field":"(name|more|rest)"/', (string)end($found[1]), $names);
                $this->assertSame($expected, array_values(array_unique($names[1])), $path);
            }
        }
    }

    /** 컨트롤러가 재정의한 첨부 받기도 methods 에 없으면 열리지 않는다. 기준 화면 index 는 redirectUri 만으로도 된다 */
    public function testCommonMethodAndConfigIndex(): void
    {
        $response = $this->systemAdmin()->request('GET', '/webside/downloader/1');
        $this->assertSame(404, $response->status);
        $this->assertStringNotContainsString('own-downloader', $response->body);
        foreach (['/webmove', '/webmove/index'] as $path) $this->assertStringEndsWith('/home', self::location((new ApiClient())->request('GET', $path)), $path);
    }

    public function testFragmentFollowsAccess(): void
    {
        [$member] = self::makeUser('USR010');
        $guest = new ApiClient();
        $base = '/'.self::CLASS_NAME.'/fragment/';
        $this->assertSame('l1', $guest->request('GET', $base.'openItems/l1')->json['main'] ?? null);
        foreach (['memberItems/l1' => 401, 'none' => 404, 'guest' => 404, 'grade' => 401] as $path => $status) {
            $response = $guest->request('GET', $base.$path);
            $this->assertSame($status, $response->status, $path);
            $this->assertSame(['msg'], array_keys($response->json), $path);
        }
        $client = $this->login($member);
        $this->assertSame('l1', $client->request('GET', $base.'memberItems/l1')->json['main'] ?? null);
        $this->assertSame(403, $client->request('GET', $base.'guest')->status);
    }

    /** 예전 allowNoLogin 은 access 가 없는 화면만 연다. 옮길 곳이 지금 화면이면 옮기지 않는다(끝없이 되풀이됨) */
    public function testLegacyAndNoRedirectLoop(): void
    {
        $guest = new ApiClient();
        $this->assertStringContainsString('screen:main', $guest->request('GET', '/weblegacy')->body);
        $response = $guest->request('GET', '/weblegacy/closed');
        $this->assertSame(401, $response->status);
        $this->assertStringNotContainsString('location.href', $response->body);

        $this->assertStringContainsString('screen:login', $guest->request('GET', '/weblegacy/login')->body);
        $response = $this->systemAdmin()->request('GET', '/weblegacy/login');
        $this->assertSame(403, $response->status);
        $this->assertStringNotContainsString('location.href', $response->body);
    }

    /** 다른 곳에서 로그인해 끊긴 회원: 공개 화면은 비로그인으로 보이고, 회원 화면은 이유를 알린다 */
    public function testReplacedLogin(): void
    {
        foreach (['open' => 200, 'guest' => 200, 'member' => 401] as $method => $status) {
            [$id, $userId] = self::makeUser('USR010');
            $client = $this->login($id);
            TestDb::exec("UPDATE tbl_user_token SET token = 'other$userId' WHERE user_id = $userId");
            $response = $client->request('GET', '/'.self::CLASS_NAME."/$method");
            $this->assertSame($status, $response->status, $method);
            if ($status === 401) $this->assertStringContainsString('다른 곳에서', json_decode('"'.preg_replace('~^.*alert\("(.*?)"\).*$~s', '$1', $response->body).'"') ?? $response->body);
        }
    }

    /** 화면이 첨부 받기를 열어도 비공개 파일은 번호만으로 받을 수 없다 */
    public function testPrivateFileStaysClosed(): void
    {
        [$member] = self::makeUser('USR010');
        $client = $this->login($member);
        foreach (['application/uploads' => false, 'public/uploads' => true] as $root => $isOpen) {
            $dir = "$root/weblegacy/";
            $name = uniqid('w').'.txt';
            if (!is_dir(FCPATH.$dir)) mkdir(FCPATH.$dir, 0777, true);
            file_put_contents(FCPATH.$dir.$name, 'file-body');
            TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('$name', 'text/plain', '$dir$name', '$dir', '$dir$name', 'w', '$name', '$name', '.txt', 1, 0, 1)");
            $id = (int)TestDb::conn()->insert_id;
            try {
                $this->assertSame($isOpen, strpos($client->request('GET', "/weblegacy/downloader/$id")->body, 'file-body') !== false, $root);
            } finally {
                @unlink(FCPATH.$dir.$name);
                @rmdir(FCPATH.$dir);
            }
        }
    }

    /** 메뉴 표와 메뉴 캐시가 빈 상태에서 사용자 화면을 먼저 열어도 만들지 않는다 (관리자 메뉴와 같은 자리를 쓴다) */
    public function testMenuIsNotTouched(): void
    {
        $cacheFile = APPPATH.'cache/menu_done';
        $cache = file_get_contents($cacheFile);
        $clients = [new ApiClient(), $this->systemAdmin()];
        TestDb::exec('SET FOREIGN_KEY_CHECKS = 0');
        TestDb::exec('CREATE TABLE test_menu_copy AS SELECT * FROM tbl_menu');
        $count = (int)TestDb::value('SELECT COUNT(*) FROM test_menu_copy');
        try {
            foreach ([true, false] as $isEmpty) {
                if ($isEmpty) TestDb::exec('DELETE FROM tbl_menu');
                else TestDb::exec('INSERT INTO tbl_menu SELECT * FROM test_menu_copy');
                @unlink($cacheFile);
                foreach ($clients as $client) {
                    foreach (['/home', '/'.self::CLASS_NAME, '/'.self::CLASS_NAME.'/member', '/'.self::CLASS_NAME.'/fragment/openItems/l1'] as $path) {
                        $client->request('GET', $path, [], ['CACHING_MENU' => 'true']);
                        clearstatcache();
                        $this->assertFileDoesNotExist($cacheFile, $path);
                        $this->assertSame($isEmpty ? 0 : $count, (int)TestDb::value('SELECT COUNT(*) FROM tbl_menu'), $path);
                    }
                }
            }
            // 그 뒤 처음 연 관리자 화면이 자기 메뉴로 캐시를 만든다
            $this->assertSame(200, $clients[1]->request('GET', '/admin/dashboard')->status);
            $this->assertStringContainsString('administrators', (string)file_get_contents($cacheFile));
        } finally {
            TestDb::exec('DELETE FROM tbl_menu');
            TestDb::exec('INSERT INTO tbl_menu SELECT * FROM test_menu_copy');
            TestDb::exec('DROP TABLE test_menu_copy');
            TestDb::exec('SET FOREIGN_KEY_CHECKS = 1');
            file_put_contents($cacheFile, $cache);
            @chmod($cacheFile, 0666);
        }
    }
}
