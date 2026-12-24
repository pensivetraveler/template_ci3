<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * /sitemap.xml 과 /robots.txt (빌더-212, docs/builder/v5-web-pages.md 2-6):
 * 비로그인으로 열어 200 이고 canonical 이 같은 주소만 나온다. Apache 의 /robots.txt 처리(.htaccess)는 php -S 로 볼 수 없다
 */
class CrawlerFilesTest extends ApiTestCase
{
    use DemoResource;

    private const BOARD = 7501;
    private const ENV = ['APP_URL' => 'https://site.example.test'];

    /** @var array [이름 => article_id] */
    private static array $ids = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $page = function (array $more = [], array $widgets = []): array {
            return $more + ['category' => 'blank', 'access' => 'public', 'widgets' => $widgets ?: [['id' => 't', 'component' => 'block.text', 'settings' => ['title' => 'x']]]];
        };
        $record = function (string $resource, array $bind = ['title' => 'subject'], string $id = 'r'): array { return ['id' => $id, 'component' => 'block.record', 'settings' => ['resource' => $resource, 'bind' => $bind]]; };
        $route = function (array $methods, array $properties = []): array { return ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => $properties, 'methods' => $methods]; };
        $public = ['model' => 'Model_Article', 'where' => ['open_yn' => 'Y', 'board_id' => self::BOARD], 'fields' => ['article_id', 'subject'], 'limit' => 2];

        self::makeDemo('mapdemo', ['public' => $public, 'route' => $route([
            'index' => $page(),
            'item' => $page([], [$record('mapdemo'), $record('mapdemo', ['text' => 'subject'], 'p')]),
            'code' => $page([], [$record('mapcode', ['title' => 'cd_name'])]),
            'own' => $page(),
            'optional' => $page(),
            'guest' => $page(['access' => 'guest']),
            'member' => $page(['access' => 'member']),
            'grade' => $page(['access' => ['USR010']]),
            'wrong' => $page(['access' => 'everyone']),
            'unset' => array_diff_key($page(), ['access' => 1]),
            'hidden' => $page(['seo' => ['noindex' => true]]),
            'hiddenitem' => $page(['seo' => ['noindex' => true]], [$record('mapdemo')]),
            'memberitem' => $page(['access' => 'member'], [$record('mapdemo')]),
            // 주소의 값으로 거르기만 하는 목록: 값이 없으면 404
            'filtered' => $page([], [['id' => 'l', 'component' => 'block.repeat', 'settings' => ['resource' => 'mapdemo', 'bind' => ['title' => 'subject'], 'filter' => 'article_id']]]),
            // 함수도 widgets 도 없는 화면, 다른 곳으로 옮기는 화면, 값이 있어야 하는 화면
            'missing' => ['category' => 'blank', 'access' => 'public'],
            'moved' => ['category' => 'blank', 'access' => 'public', 'properties' => ['redirectUri' => 'home']],
            'downloader' => ['category' => 'blank', 'access' => 'public'],
            'view' => $page(['category' => 'view']),
            // 어느 키로 열어도 404
            'closed' => $page([], [$record('companies')]),
            'badbind' => $page([], [$record('mapdemo', ['title' => 'content'])]),
            'mixed' => $page([], [$record('mapdemo'), $record('mapcode', ['title' => 'cd_name'], 'p')]),
            'nokey' => $page([], [$record('mapnokey')]),
        ])], '    public function own() { $this->viewWidgets(); }
    public function optional($key = 0) { if(!$key) show_404(); $this->viewWidgets(); }', 'web');
        // 기준 메서드가 레코드를 그리는 화면: 숫자 키는 /class/12
        self::makeDemo('mapbase', ['route' => $route(['index' => $page([], [$record('mapdemo')])])], '', 'web');
        // 클래스 주소가 기준 메서드로 옮겨지는 화면
        self::makeDemo('mapmoved', ['route' => $route(['main' => $page(), 'index' => $page()], ['noIndex' => true, 'baseMethod' => 'main'])], '', 'web');
        self::makeDemo('mapoff', ['route' => $route(['index' => $page()])], '    public static function isEnabled(): bool { return web_auth_enabled(); }', 'web');
        // 컨트롤러가 없는 설정
        self::writeDemo('config/extra/web/resources/mapplanned.php', "<?php\nreturn ".var_export(['route' => $route(['index' => $page()])], true).";\n");
        self::writeDemo('config/extra/web/web_public_config.php', "<?php\n"
            .'$config["public_mapcode_config"] = '.var_export(['model' => 'Model_Sys_Code', 'where' => ['big_cd' => 'MAP'], 'fields' => ['cmb_cd', 'cd_name']], true).";\n"
            .'$config["public_mapnokey_config"] = '.var_export(['fields' => ['subject']] + $public, true).";\n");

        foreach (['open' => ['Y', 'N'], 'open2' => ['Y', 'N'], 'open3' => ['Y', 'N'], 'closed' => ['N', 'N'], 'deleted' => ['Y', 'Y']] as $name => [$open, $deleted]) {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_id) VALUES ('.self::BOARD.", '글', '글', '$open', '$deleted', 1)");
            self::$ids[$name] = (int)TestDb::conn()->insert_id;
        }
        foreach (['MAP001' => 'Y', 'MAP가 &' => 'Y', 'MAPa/b' => 'Y', 'MAP%41' => 'Y', 'MAPoff' => 'N'] as $code => $use) {
            TestDb::exec("INSERT INTO tbl_sys_code (cmb_cd, big_cd, sml_cd, cd_name, use_yn) VALUES ('$code', 'MAP', '".mb_substr($code, 3)."', '이름', '$use')");
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        self::clearCache();
        TestDb::exec('DELETE FROM tbl_article WHERE board_id = '.self::BOARD);
        TestDb::exec("DELETE FROM tbl_sys_code WHERE big_cd = 'MAP'");
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::clearCache();
    }

    private static function clearCache(): void
    {
        @unlink(APPPATH.'cache/sitemap_xml');
    }

    private static function open(string $path, array $env = [], ?ApiClient $client = null, array $headers = []): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], $env + self::ENV, array_merge(['X-Requested-With: none'], $headers));
    }

    /** @return string[] 사이트 주소를 뺀 경로 */
    private function paths(ApiResponse $response): array
    {
        $this->assertSame(200, $response->status, substr($response->body, 0, 500));
        $xml = new DOMDocument();
        $this->assertTrue($xml->loadXML($response->body));
        $this->assertSame(['urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9'], [$xml->documentElement->localName, $xml->documentElement->namespaceURI]);
        $paths = [];
        foreach (simplexml_import_dom($xml)->url as $url) {
            if (strpos((string)$url->loc, self::ENV['APP_URL'].'/') !== 0) $this->fail("다른 사이트: $url->loc");
            $paths[] = substr((string)$url->loc, strlen(self::ENV['APP_URL']));
        }
        return $paths;
    }

    public function testOnlyOpenAddresses(): void
    {
        $response = self::open('/sitemap.xml', [], null, ['Host: evil.example']);
        $this->assertContains('Content-Type: application/xml; charset=utf-8', $response->headers);
        $this->assertStringNotContainsString('evil.example', $response->body);
        $paths = $this->paths($response);

        $expected = ['/home', '/about', '/shop', '/mapdemo', '/mapdemo/own', '/mapmoved/main', '/mapdemo/code/MAP001', '/mapdemo/code/MAP%EA%B0%80%20%26', '/mapdemo/code/MAP%2541'];
        foreach (['open', 'open2', 'open3'] as $name) array_push($expected, '/mapdemo/item/'.self::$ids[$name], '/mapbase/'.self::$ids[$name]);
        $this->assertEqualsCanonicalizing($expected, $paths);

        // 나온 주소는 모두 열리고, 화면이 말하는 대표 주소와 글자까지 같다
        foreach ($paths as $path) {
            $page = self::open($path);
            $this->assertSame(200, $page->status, $path);
            $this->assertStringContainsString('<link rel="canonical" href="'.self::ENV['APP_URL'].$path.'">', $page->body, $path);
        }
        // 뺀 것 가운데 404·이동이라서 뺀 것은 정말 그렇다
        foreach (['mapdemo/item', 'mapdemo/missing', 'mapdemo/moved', 'mapdemo/downloader', 'mapdemo/view', 'mapdemo/optional', 'mapdemo/filtered', 'mapoff', 'mapplanned', 'mapdemo/closed/'.self::$ids['open'], 'mapdemo/badbind/'.self::$ids['open'], 'mapdemo/item/'.self::$ids['closed'], 'mapdemo/item/'.self::$ids['deleted'], 'mapdemo/code/MAPoff'] as $path) {
            $this->assertNotSame(200, self::open("/$path")->status, $path);
        }
    }

    /** .env 로 켜는 컨트롤러는 켰을 때만 나온다. 로그인·회원 화면은 켜도 나오지 않는다 */
    public function testSwitchedOffController(): void
    {
        $paths = $this->paths(self::open('/sitemap.xml', ['WEB_AUTH_API' => 'true']));
        $this->assertContains('/mapoff', $paths);
        $this->assertSame([], preg_grep('~^/(auth|myinfo)~', $paths));
    }

    /** canonical 과 같이 APP_URL 이 없거나 주소 모양이 아니면 낼 주소가 없다 */
    public function testNoSiteUrl(): void
    {
        $this->paths(self::open('/sitemap.xml'));
        foreach (['', 'site.example.test'] as $url) {
            $response = self::open('/sitemap.xml', ['APP_URL' => $url]);
            $this->assertSame(404, $response->status, $url);
            $this->assertStringNotContainsString('<urlset', $response->body);
            $this->assertStringNotContainsString('Sitemap:', self::open('/robots.txt', ['APP_URL' => $url])->body);
        }
    }

    /** 만든 것을 잠깐 다시 쓴다. 그동안은 닫은 글의 주소가 남고, 그 주소는 404 다 */
    public function testCache(): void
    {
        $path = '/mapdemo/item/'.self::$ids['open3'];
        $this->assertContains($path, $this->paths(self::open('/sitemap.xml')));
        $cache = unserialize(file_get_contents(APPPATH.'cache/sitemap_xml'));
        $this->assertSame(600, $cache['ttl']);
        TestDb::exec("UPDATE tbl_article SET open_yn = 'N' WHERE article_id = ".self::$ids['open3']);
        try {
            $this->assertContains($path, $this->paths(self::open('/sitemap.xml')));
            $this->assertSame(404, self::open($path)->status);
            $cache['time'] -= 601;
            file_put_contents(APPPATH.'cache/sitemap_xml', serialize($cache));
            $this->assertNotContains($path, $this->paths(self::open('/sitemap.xml')));
        } finally {
            TestDb::exec("UPDATE tbl_article SET open_yn = 'Y' WHERE article_id = ".self::$ids['open3']);
        }
    }

    /** 규격은 파일 하나에 5만 개까지. 화면과 앞 리소스의 새 레코드가 남는다 */
    public function testLimit(): void
    {
        TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_id) SELECT '.self::BOARD.", 'x', 'x', 'Y', 'N', 1 FROM seq_1_to_50001");
        try {
            $paths = $this->paths(self::open('/sitemap.xml'));
            $last = TestDb::value('SELECT MAX(article_id) FROM tbl_article WHERE board_id = '.self::BOARD);
            $this->assertCount(50000, $paths);
            foreach (['/home', '/about', '/mapdemo', '/mapmoved/main', "/mapbase/$last"] as $path) $this->assertContains($path, $paths);
            $this->assertNotContains('/mapbase/'.self::$ids['open'], $paths);
        } finally {
            TestDb::exec("DELETE FROM tbl_article WHERE subject = 'x' AND board_id = ".self::BOARD);
        }
    }

    /** 세션 행도 쿠키도 만들지 않고, 이미 로그인한 사람의 세션은 건드리지 않는다 */
    public function testNoSession(): void
    {
        $member = $this->systemAdmin();
        $session = function (): array { return TestDb::conn()->query('SELECT id, data FROM tbl_user_session ORDER BY id')->fetch_all(); };
        $before = $session();
        $cookies = $member->cookies;
        foreach (['/sitemap.xml', '/robots.txt'] as $path) {
            foreach ([new ApiClient(), $member] as $client) {
                $response = self::open($path, [], $client);
                $this->assertSame(200, $response->status);
                $this->assertSame([], preg_grep('/^Set-Cookie:/i', $response->headers), $path);
            }
        }
        $this->assertSame($before, $session());
        $this->assertSame($cookies, $member->cookies);
    }

    public function testRobots(): void
    {
        $response = self::open('/robots.txt', [], null, ['Host: evil.example']);
        $this->assertSame(200, $response->status);
        $this->assertContains('Content-Type: text/plain; charset=utf-8', $response->headers);
        $this->assertSame(self::devMode()
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nDisallow: /admin$\nDisallow: /admin/\nDisallow: /api/\n\nSitemap: https://site.example.test/sitemap.xml\n", $response->body);
    }

    /** 컨트롤러는 두 파일 이름으로만 열린다 */
    public function testNoOtherAddress(): void
    {
        foreach (['crawler_files', 'crawler_files/sitemap', 'Crawler_files/robots', 'web/crawler_files/robots', 'sitemapxxml', 'sitemap'] as $path) $this->assertSame(404, self::open("/$path")->status, $path);
    }
}
