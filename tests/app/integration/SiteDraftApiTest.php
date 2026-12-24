<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once APPPATH.'libraries/Site_draft.php';

/**
 * 사이트 공통 모양(토큰, 위 메뉴·바닥글)의 초안 API /api/siteDrafts, 미리보기 ?site_draft=, 편집 화면 (빌더-232, docs/builder/v6-visual-builder.md 9장 V7b)
 */
class SiteDraftApiTest extends ApiTestCase
{
    private const ENV = ['PAGE_EDITOR' => 'file'];
    private const ABOUT = '?class=about&method=index';
    private const NAV = APPPATH.'config/extra/web/web_nav_config.php';
    private const THEME = APPPATH.'config/extra/web/web_theme_config.php';

    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach ([self::NAV, self::THEME] as $file) self::$files[$file] = file_get_contents($file);
    }

    protected function setUp(): void
    {
        parent::setUp();
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    protected function tearDown(): void
    {
        foreach (self::$files as $file => $code) if (file_get_contents($file) !== $code) file_put_contents($file, $code);
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    private function needsOpenEditor(): void
    {
        if (!self::devMode()) $this->markTestSkipped('운영에서는 닫혀 있다');
    }

    private static function origin(): array
    {
        return ['Origin: '.ApiClient::base(), 'Content-Type: application/json'];
    }

    private static function call(ApiClient $client, string $method, array $body = [], string $query = '', ?array $headers = null, array $env = self::ENV): ApiResponse
    {
        return $client->request($method, '/api/siteDrafts'.$query, $body, $env, $headers ?? self::origin());
    }

    private function open(ApiClient $client): array
    {
        $response = self::call($client, 'GET');
        $this->assertSame(200, $response->status, $response->body);
        return $response->json['data'][0];
    }

    private static function body(array $opened, array $screen = []): array
    {
        return ['draft_id' => $opened['draft_id'], 'row_version' => $opened['row_version'], 'base_hash' => $opened['base_hash'], 'screen' => array_replace_recursive($opened['screen'], $screen)];
    }

    private function save(ApiClient $client, array $screen = []): array
    {
        $response = self::call($client, 'PUT', self::body($this->open($client), $screen));
        $this->assertSame(200, $response->status, $response->body);
        return $response->json['data'][0];
    }

    private static function get(ApiClient $client, string $path, array $env = self::ENV): ApiResponse
    {
        return $client->request('GET', $path, [], $env, ['X-Requested-With: none']);
    }

    private static function header(ApiResponse $response, string $name): string
    {
        return implode(', ', preg_replace('/^[^:]+:\s*/', '', preg_grep('/^'.$name.':/i', $response->headers)));
    }

    private static function strip(string $body): string
    {
        return preg_replace('~nonce="[^"]*"~', '', $body);
    }

    public function testOpenSaveDiscard(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $config = [];
        include self::NAV;
        include self::THEME;
        $file = ['theme' => $config['web_theme_config'], 'nav' => $config['web_nav_config']];

        $opened = $this->open($admin);
        $this->assertSame([null, 0, $file, [], []], [$opened['draft_id'], $opened['row_version'], $opened['screen'], $opened['readonly'], $opened['warnings']]);
        $this->assertSame(Page_draft::hashValue($file), $opened['base_hash']);
        $this->assertSame(0, (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'));

        $first = $this->save($admin, ['theme' => ['color' => ['text' => '#cccccc']], 'nav' => ['footer' => ['html' => '<p onclick="x()">새 글</p><script>1</script>']]]);
        $this->assertSame([1, '#cccccc', '<p>새 글</p>'], [$first['row_version'], $first['screen']['theme']['color']['text'], $first['screen']['nav']['footer']['html']]);
        $this->assertSame('theme.color.text', $first['warnings'][0]['path']);
        $this->assertSame($first, $this->open($admin), '대비 경고는 다시 열 때도 온다');
        $row = TestDb::row('SELECT * FROM tbl_page_draft');
        $this->assertSame(['web', '_site', '_site', $opened['base_hash']], [$row['platform'], $row['class'], $row['method'], $row['base_hash']]);

        $this->assertSame(409, self::call($admin, 'PUT', self::body($opened))->status, '이미 초안이 있다');
        $second = self::call($admin, 'PUT', self::body($first, ['theme' => ['color' => ['text' => '#333333']]]))->json['data'][0];
        $this->assertSame([2, []], [$second['row_version'], $second['warnings']]);
        $this->assertSame(409, self::call($admin, 'PUT', self::body($first))->status, '앞의 row_version');

        $this->assertSame(409, self::call($admin, 'DELETE', [], "?draft_id={$first['draft_id']}&row_version=1")->status);
        $this->assertSame(200, self::call($admin, 'DELETE', [], "?draft_id={$first['draft_id']}&row_version=2")->status);
        $this->assertSame($opened, $this->open($admin));
        foreach (self::$files as $path => $code) $this->assertSame($code, file_get_contents($path));
    }

    /** 편집 권한이 없거나 편집기를 닫은 곳에서는 무엇을 부르든 화면 초안과 같은 404 */
    public function testOnlySystemAdministratorCanEdit(): void
    {
        $body = ['draft_id' => null, 'row_version' => 0, 'base_hash' => str_repeat('a', 64), 'screen' => ['theme' => [], 'nav' => []]];
        $id = 1;
        if (self::devMode()) $id = $this->save($this->systemAdmin())['draft_id'];
        $before = TestDb::row('SELECT * FROM tbl_page_draft');
        $clients = ['비로그인' => new ApiClient()];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $clients[$grade] = $this->login(self::makeUser($grade)[0]);
        foreach ($clients as $name => $client) {
            foreach (['GET', 'PUT', 'DELETE', 'POST'] as $method) foreach ([self::origin(), ['Content-Type: application/json'], ['Origin: http://evil.example']] as $headers) {
                $response = self::call($client, $method, $method === 'PUT' ? $body : [], "?draft_id=$id&row_version=1", $headers);
                $this->assertSame([404, 'API_NOT_EXIST'], [$response->status, $response->json['errors'][0]['type'] ?? ''], "$name $method");
            }
            $missing = self::get($client, '/admin/pageEditor?class=nowhere&method=index');
            $page = self::get($client, '/admin/pageEditor?class=_site');
            $this->assertSame([404, self::strip($missing->body)], [$page->status, self::strip($page->body)], $name);
            $this->assertSame(404, self::get($client, "/about?site_draft=$id")->status, $name);
        }
        $this->assertSame($before, TestDb::row('SELECT * FROM tbl_page_draft'));

        $admin = $this->systemAdmin();
        foreach (['', 'publish', '1'] as $value) {
            $env = ['PAGE_EDITOR' => $value];
            foreach (['GET', 'PUT', 'DELETE'] as $method) $this->assertSame(404, self::call($admin, $method, [], '', null, $env)->status, $value);
            foreach (['/admin/pageEditor?class=_site', "/about?site_draft=$id"] as $path) $this->assertSame(404, self::get($admin, $path, $env)->status, $value.$path);
        }
        if (!self::devMode()) $this->assertSame([404, 404, 404], [self::call($admin, 'GET')->status, self::get($admin, '/admin/pageEditor?class=_site')->status, self::get($admin, "/about?site_draft=$id")->status]);
    }

    public function testRevokedAdministratorIsDenied(): void
    {
        $this->needsOpenEditor();
        [$login, $userId] = self::makeUser('USR000');
        $admin = $this->login($login);
        $id = $this->save($admin)['draft_id'];
        TestDb::exec("UPDATE tbl_user SET user_cd = 'USR010' WHERE user_id = $userId");
        $this->assertSame([404, 404], [self::call($admin, 'GET')->status, self::get($admin, "/about?site_draft=$id")->status]);
    }

    public function testOtherSitesCannotWrite(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $body = self::body($this->open($admin));
        foreach ([[], ['Origin: http://evil.example'], ['Origin: null'], ['Referer: http://evil.example/a']] as $headers) {
            $this->assertSame(403, self::call($admin, 'PUT', $body, '', array_merge($headers, ['Content-Type: application/json']))->status, implode($headers));
            $this->assertSame(403, self::call($admin, 'DELETE', [], '?draft_id=1&row_version=1', $headers)->status, implode($headers));
        }
        $this->assertSame(0, (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'));
    }

    /** 틀린 칸을 알 수 있는 422, 큰 것은 413 */
    public function testRefusals(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $opened = $this->open($admin);
        $cases = [
            'theme.color.primary' => ['theme' => ['color' => ['primary' => '#fff;}</style>']]],
            'theme.color.mystery' => ['theme' => ['color' => ['mystery' => '#ffffff']]],
            'nav.menu.links[0].url' => ['nav' => ['menu' => ['links' => [['url' => 'javascript:alert(1)']]]]],
            'nav.menu.links[1]' => ['nav' => ['menu' => ['links' => [1 => ['access' => 'member']]]]],
            'widgets' => ['widgets' => []],
        ];
        foreach ($cases as $path => $screen) {
            $response = self::call($admin, 'PUT', self::body($opened, $screen));
            $this->assertSame([422, $path], [$response->status, $response->json['errors'][0]['param'] ?? ''], $response->body);
        }
        $this->assertSame(413, self::call($admin, 'PUT', self::body($opened, ['nav' => ['footer' => ['html' => str_repeat('a', Page_draft::MAX_BYTES)]]]))->status);
        $this->assertSame(0, (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'));
    }

    /** 계산하는 메뉴 파일: 방문자 화면은 그대로 동작하고, 편집기에서는 까닭과 함께 보기만 되고, 토큰은 고칠 수 있다 */
    public function testComputedMenuIsReadOnly(): void
    {
        $this->needsOpenEditor();
        file_put_contents(self::NAV, "<?php\n\$config['web_nav_config'] = ['menu' => ['links' => [\n  ['text' => 'V'.PHP_MAJOR_VERSION, 'url' => '/about'],\n]]];\n");
        $admin = $this->systemAdmin();
        $opened = $this->open($admin);
        $this->assertSame([['theme'], ['nav']], [array_keys($opened['screen']), array_keys($opened['readonly'])]);
        $this->assertStringContainsString('web_nav_config.php:3:', $opened['readonly']['nav']['problems'][0]);
        $this->assertSame('V7', $opened['readonly']['nav']['value']['menu']['links'][0]['text']);
        $response = self::call($admin, 'PUT', self::body($opened, ['nav' => ['menu' => ['links' => []]]]));
        $this->assertSame([422, 'nav'], [$response->status, $response->json['errors'][0]['param']]);

        $draft = $this->save($admin, ['theme' => ['color' => ['primary' => '#aa3300']]]);
        $page = self::get($admin, "/about?site_draft={$draft['draft_id']}")->body;
        $this->assertStringContainsString('--b-color-primary:#aa3300;', $page);
        foreach ([$page, self::get(new ApiClient(), '/home')->body] as $body) $this->assertStringContainsString('>V7</a>', $body);
    }

    /** 초안은 번호를 준 그 화면에만 나온다. 방문자의 화면·404·편집자가 번호 없이 연 화면은 글자까지 그대로다 */
    public function testPreviewDoesNotLeak(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $visitor = new ApiClient();
        $paths = ['/home', '/about', '/no-such-page'];
        $read = function (ApiClient $client) use ($paths): array { return array_map(function ($path) use ($client) { return self::strip(self::get($client, $path)->body); }, $paths); };
        $before = [$read($visitor), $read($admin)];

        $opened = $this->open($admin);
        $links = array_merge([['text' => '초안 링크', 'url' => 'https://example.com', 'new_tab' => true]], $opened['screen']['nav']['menu']['links']);
        $draft = $this->save($admin, ['theme' => ['color' => ['primary' => '#aa3300', 'text' => '#cccccc'], 'space' => ['gutter' => '9px']], 'nav' => ['menu' => ['links' => $links, 'align' => 'center', 'logo' => '/logo-draft.png'], 'footer' => ['html' => '<p>초안 바닥글</p>']]]);
        foreach (['/about', '/home', '/about/index'] as $path) {
            $page = self::get($admin, "$path?site_draft={$draft['draft_id']}");
            $this->assertSame(200, $page->status, $path);
            foreach (['--b-color-primary:#aa3300;', '--b-space-gutter:9px;', '초안 링크', '초안 바닥글', '/logo-draft.png', 'justify-content-center', 'data-block-id='] as $word) $this->assertStringContainsString($word, $page->body, $path);
            // 편집자가 아니라 방문자가 볼 메뉴
            $this->assertStringNotContainsString('/myinfo', $page->body);
            $this->assertStringNotContainsString('rel="canonical"', $page->body);
            $this->assertStringContainsString('no-store', self::header($page, 'Cache-Control'));
            $this->assertSame('noindex, nofollow', self::header($page, 'X-Robots-Tag'));
            $this->assertStringNotContainsString('data-config-issues', $page->body);
        }
        $this->assertSame($before, [$read($visitor), $read($admin)]);
    }

    /** 화면 초안과 사이트 초안은 번호를 바꿔 열 수 없다 */
    public function testDraftNumbersDoNotCross(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $site = $this->save($admin)['draft_id'];
        $opened = $admin->request('GET', '/api/pageDrafts'.self::ABOUT, [], self::ENV, self::origin())->json['data'][0];
        $response = $admin->request('PUT', '/api/pageDrafts'.self::ABOUT, ['draft_id' => null, 'row_version' => 0, 'base_hash' => $opened['base_hash'], 'screen' => $opened['screen']], self::ENV, self::origin());
        $page = $response->json['data'][0]['draft_id'];

        $this->assertSame([200, 200], [self::get($admin, "/about?site_draft=$site")->status, self::get($admin, "/about?draft=$page")->status]);
        foreach (["/about?site_draft=$page", "/about?draft=$site", "/about?draft=$page&site_draft=$site", '/about?site_draft=0', '/about?site_draft=', '/about?site_draft[]='.$site, '/about?site_draft=999999', "/auth/login?site_draft=$site", "/_site?draft=$site"] as $path) {
            $denied = self::get($admin, $path);
            $this->assertSame(404, $denied->status, $path);
        }
        foreach (['GET', 'DELETE'] as $method) {
            $this->assertSame(404, $admin->request($method, "/api/pageDrafts?class=_site&method=_site&draft_id=$site&row_version=1", [], self::ENV, self::origin())->status, $method);
        }
        $this->assertSame(409, self::call($admin, 'DELETE', [], "?draft_id=$page&row_version=1")->status);
        $this->assertSame(2, (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'));
    }

    /** 저장된 초안도 믿지 않는다: 표에 바로 들어간 나쁜 값은 그릴 때 걸러진다 */
    public function testStoredDraftIsCheckedAgain(): void
    {
        $this->needsOpenEditor();
        $doc = ['theme' => ['color' => ['primary' => '#fff;}</style><script>x</script>', 'text' => ['a']], 'evil' => 1], 'nav' => ['menu' => ['logo' => 'javascript:1', 'align' => '"><script>', 'links' => [['text' => 'bad', 'url' => 'javascript:1'], 'x', ['text' => '<b>ok</b>', 'url' => '/about']]], 'footer' => 'x']];
        $insert = function (string $doc): int {
            TestDb::exec("REPLACE INTO tbl_page_draft (platform, class, method, doc, base_hash, created_dt, created_id) VALUES ('web', '_site', '_site', '".TestDb::esc($doc)."', '".str_repeat('a', 64)."', NOW(), 1)");
            return (int)TestDb::conn()->insert_id;
        };
        $page = self::get($this->systemAdmin(), '/about?site_draft='.$insert(json_encode($doc)));
        $this->assertSame(200, $page->status);
        foreach (['<script>x', 'javascript:1', 'A PHP Error', '"><script>', '>bad<', '<b>ok'] as $word) $this->assertStringNotContainsString($word, preg_replace('~<div class="alert.*?</div>~s', '', $page->body), $word);
        $this->assertStringContainsString('--b-color-primary:#5055d8;', $page->body);
        $this->assertStringContainsString('&lt;b&gt;ok', $page->body);
        $this->assertSame(404, self::get($this->systemAdmin(), '/about?site_draft='.$insert('{'))->status);
    }

    /** 편집 화면: 목록에서 가는 길, 토큰의 기준값, 메뉴·바닥글의 칸. 두 블록은 화면에 넣는 블록이 되지 않는다 */
    public function testEditorScreen(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $this->assertStringContainsString('pageEditor?class=_site', self::get($admin, '/admin/pageEditor')->body);
        $page = self::get($admin, '/admin/pageEditor'.self::ABOUT);
        $this->assertStringContainsString('pageEditor?class=_site', $page->body);
        $this->assertStringNotContainsString('EditorSite.js', $page->body);

        $page = self::get($admin, '/admin/pageEditor?class=_site');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('EditorSite.js', $page->body);
        foreach (['"pages":[{"class":"home","method":"index"', '"primary":"#5055d8"', '"rich_text"', '"url_ref":"link"', 'siteDrafts'] as $word) $this->assertStringContainsString($word, str_replace('\/', '/', $page->body), $word);
        $this->assertSame(404, self::get($admin, '/admin/pageEditor?class=_site&method=index')->status);
        foreach (['block.site-menu', 'block.footer'] as $name) $this->assertArrayNotHasKey('controls', include APPPATH."config/extra/web/components/$name.php");
    }

    /** 메뉴에 없는 페이지의 제목도 언어 파일을 읽은 뒤에 정한다. 앞에서 정하면 PHP 경고가 화면에 나온다 */
    public function testPagesOutsideTheMenu(): void
    {
        $this->needsOpenEditor();
        file_put_contents(self::NAV, "<?php\n\$config['web_nav_config'] = ['menu' => ['links' => []], 'footer' => ['html' => '']];\n");
        $admin = $this->systemAdmin();
        foreach (['/admin/pageEditor', '/admin/pageEditor?class=_site'] as $path) {
            $page = self::get($admin, $path);
            $this->assertSame(200, $page->status, $path);
            $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($page->body), $path);
            $this->assertStringNotContainsString('A PHP Error was encountered', $page->body, $path);
        }
    }

    /** 이름이 빠진 토큰·칸이 없다 */
    public function testNamesMatchDefinitions(): void
    {
        foreach (['korean', 'english'] as $language) {
            $lang = [];
            include APPPATH."language/$language/builder/editor_lang.php";
            include APPPATH."language/$language/builder/component_lang.php";
            $site = $lang['editor']['site'];
            foreach (THEME_TOKENS as $group => $tokens) {
                $this->assertSame(array_keys($tokens), array_keys($site['tokens'][$group]), "$language $group");
                $this->assertArrayHasKey($group, $site['parts']);
            }
            foreach (SITE_BLOCKS as $id => $name) {
                $this->assertArrayHasKey($id, $site['parts']);
                $this->assertSame(array_keys((include APPPATH."config/extra/web/components/$name.php")['props']), array_keys($lang['component'][$name]['props']), "$language $name");
            }
        }
    }
}
