<?php
require_once __DIR__.'/../support/DemoResource.php';
require_once APPPATH.'helpers/builder/builder_theme_helper.php';

/**
 * 사용자 페이지의 바깥 틀: 제목·검색 정보, 익명에게 나가는 값, 404 (빌더-192, docs/builder/v5-web-pages.md 2-6)
 */
class WebPageTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'webpage';
    /** 이름의 앞부분이 폴더(app·adm·admin·module·api)와 같은 화면 */
    private const PREFIXED = ['apply', 'admission', 'administrator', 'modules', 'apiguide'];
    private const ENV = ['APP_URL' => 'https://site.example.test', 'APP_NAME' => 'Site', 'APP_NAME_KR' => '사이트'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $screen = ['category' => 'blank'];
        $fields = [['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'name', 'label' => 'lang:company.company_name']];
        $seo = ['title' => '소개 "글" <b>', 'description' => '설명 & 내용', 'image' => 'public/a.png'];
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'methods' => [
                    'index' => $screen + ['access' => 'public', 'seo' => $seo],
                    'item' => $screen + ['access' => 'public', 'seo' => ['title' => '목록 제목']],
                    'hidden' => $screen + ['access' => 'public', 'seo' => ['title' => '숨김', 'noindex' => true]],
                    'member' => $screen + ['access' => 'member', 'seo' => $seo],
                    'guest' => $screen + ['access' => 'guest', 'seo' => $seo],
                    'plain' => $screen + ['access' => 'public'],
                    'items' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'access' => 'public'],
                    'blocks' => $screen + ['access' => 'public', 'widgets' => [
                        ['id' => 'list1', 'component' => 'block.list', 'settings' => ['resource' => self::CLASS_NAME, 'method' => 'items']],
                    ]],
                    'broken' => $screen + ['access' => 'public', 'unknown_key' => 1],
                ],
            ],
            'list' => $fields,
            'form' => $fields,
        ], implode("\n", array_map(function ($name) {
            return "    public function {$name}() { \$this->viewApp(['subPage' => 'web/webpage/body']); }";
        }, ['index', 'hidden', 'member', 'guest', 'plain', 'broken']))."\n    public function item(\$id = 0) { \$this->setSeo(['title' => '글 '.(int)\$id]); \$this->viewApp(['subPage' => 'web/webpage/body']); }", 'web');
        self::writeDemo('views/web/webpage/body.php', '<p>page-body</p>');
        foreach (self::PREFIXED as $class) {
            self::makeDemo($class, ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $screen + ['access' => 'public'], 'item' => $screen + ['access' => 'public']]]],
                "    public function index(\$id = 0) { \$this->setSeo(['title' => 'index '.(int)\$id]); \$this->viewApp(['subPage' => 'web/webpage/body']); }\n"
                ."    public function item(\$id = 0) { \$this->setSeo(['title' => 'item '.(int)\$id]); \$this->viewApp(['subPage' => 'web/webpage/body']); }", 'web');
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    /** ApiClient 는 AJAX 요청으로 보낸다. 여기서는 주소창으로 연 것처럼 */
    private static function open(string $path, ?ApiClient $client = null, array $env = [], array $headers = []): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], $env + self::ENV, array_merge(['X-Requested-With: none'], $headers));
    }

    /** @return string[] [title, description, robots, canonical] */
    private static function meta(string $html): array
    {
        $found = [];
        foreach (['~<title>(.*?)</title>~s', '~<meta name="description" content="([^"]*)"~', '~<meta name="robots" content="([^"]*)"~', '~<link rel="canonical" href="([^"]*)"~'] as $pattern) {
            $found[] = preg_match($pattern, $html, $m) ? $m[1] : '';
        }
        return $found;
    }

    private static function vars(string $html): array
    {
        preg_match('~<script[^>]*>(window\.common = .*?)</script>~s', $html, $m);
        return [$m[1] ?? '', preg_match('~common\.LOCALE = (\{.*?\});common\.~s', $m[1] ?? '', $l) ? json_decode($l[1], true) : null];
    }

    public function testHead(): void
    {
        // 요청의 Host 가 달라도 검색 엔진에 알리는 주소는 설정 값이다
        $page = self::open('/webpage?utm=1', null, [], ['Host: evil.example.test']);
        $this->assertSame(200, $page->status, substr($page->body, 0, 300));
        $this->assertSame(['소개 &quot;글&quot; &lt;b&gt; - 사이트', '설명 &amp; 내용', '', 'https://site.example.test/webpage'], self::meta($page->body));
        $this->assertStringContainsString('<meta property="og:url" content="https://site.example.test/webpage">', $page->body);
        $this->assertStringContainsString('<meta property="og:image" content="https://site.example.test/public/a.png">', $page->body);
        $this->assertStringContainsString('page-body', $page->body);
        $this->assertSame(1, preg_match_all('~<!DOCTYPE~i', $page->body));
        $this->assertSame(1, preg_match_all('~<title>~', $page->body));
        foreach (['user-scalable', 'maximum-scale', 'oncontextmenu', 'fonts.googleapis', '<script', 'menu-vertical'] as $word) $this->assertStringNotContainsString($word, $page->body, $word);

        $home = self::open('/home');
        $this->assertSame(1, preg_match_all('~<!DOCTYPE~i', $home->body));
        $this->assertSame(['홈 - 사이트', 'https://site.example.test/home'], [self::meta($home->body)[0], self::meta($home->body)[3]]);

        // 사이트 주소를 정하지 않았으면 요청 주소로 대신하지 않는다
        $page = self::open('/webpage', null, ['APP_URL' => '']);
        $this->assertSame('', self::meta($page->body)[3]);
        $this->assertStringNotContainsString('og:url', $page->body);
    }

    public function testCanonicalIsOnePerScreen(): void
    {
        $expected = [
            '/webpage' => '/webpage', '/webpage/index' => '/webpage', '/webpage/index/junk' => '/webpage', '/webpage/plain/junk' => '/webpage/plain',
            '/webpage/item/7' => '/webpage/item/7', '/webpage/item/7?page=2' => '/webpage/item/7', '/webpage/item' => '/webpage/item', '/webpage/hidden' => '',
        ];
        foreach ($expected as $path => $canonical) {
            $this->assertSame($canonical === '' ? '' : 'https://site.example.test'.$canonical, self::meta(self::open($path)->body)[3], $path);
        }
        $this->assertSame('글 7 - 사이트', self::meta(self::open('/webpage/item/7')->body)[0], '화면이 정한 제목이 설정을 덮는다');
        $this->assertSame('사이트', self::meta(self::open('/webpage/plain')->body)[0]);
    }

    /** 폴더 이름으로 시작하는 화면도 번호 주소가 열리고, 폴더 자신의 주소는 web 으로 가지 않는다 (빌더-194) */
    public function testNamesThatStartLikeFolders(): void
    {
        foreach (self::PREFIXED as $class) {
            foreach (["/$class" => 'index 0', "/$class/12" => 'index 12', "/$class/item" => 'item 0', "/$class/item/7" => 'item 7'] as $path => $title) {
                $page = self::open($path);
                $this->assertSame([200, "$title - 사이트"], [$page->status, self::meta($page->body)[0]], $path);
            }
        }
        foreach (['/app', '/app/12', '/adm', '/adm/webpage', '/admin/webpage', '/module/webpage', '/api/webpage', '/api/webpage/12'] as $path) {
            $page = self::open($path);
            // /app 은 예시 컨트롤러가 받는다. 상태 코드는 그 코드의 일이라 여기서 보지 않는다
            if ($path !== '/app') $this->assertSame(404, $page->status, $path);
            $this->assertStringNotContainsString('page-body', $page->body, $path);
        }
    }

    public function testClosedScreensAreNotIndexed(): void
    {
        [$member] = self::makeUser('USR010');
        foreach (['/webpage/hidden' => null, '/webpage/guest' => null, '/webpage/member' => $this->login($member)] as $path => $client) {
            $page = self::open($path, $client);
            $this->assertSame(200, $page->status, $path);
            $this->assertSame(['noindex', ''], array_slice(self::meta($page->body), 2), $path);
            if ($path !== '/webpage/hidden') $this->assertStringNotContainsString('og:', $page->body, $path);
        }
    }

    public function testAnonymousGetsOnlyPageValues(): void
    {
        $page = self::open('/webpage/blocks');
        $this->assertStringContainsString('data-widget="list1"', $page->body, substr($page->body, 0, 300));
        [$script, $locale] = self::vars($page->body);
        $this->assertStringContainsString("common.HOOK_PHPTOJS_VAR_TOKEN = '';", $script);
        $this->assertStringNotContainsString('MODULE_URI', $page->body);
        $this->assertSame('취소', $locale['Cancel'] ?? null);
        // 목록 머리글은 관리자와 같은 칸 이름, 이 화면이 쓰는 것만
        $this->assertSame(['회사명', '순번'], [$locale['company']['company_name'] ?? null, $locale['common']['row_num'] ?? null]);
        $this->assertCount(1, $locale['company']);
        $this->assertArrayNotHasKey('user', $locale);
        foreach (['Import Menus From Config', 'Add New Menu', 'Verify Admin Account', 'nav'] as $key) $this->assertArrayNotHasKey($key, $locale);
        foreach (['/admin', 'errorModal', 'profilerModal', 'layout-menu'] as $word) $this->assertStringNotContainsString($word, $page->body, $word);

        [$member] = self::makeUser('USR010');
        $client = $this->login($member);
        $this->assertStringContainsString($client->token, self::vars(self::open('/webpage/blocks', $client)->body)[0]);
    }

    /** 붙은 화면 스크립트가 찾는 문구는 모두 나간다. 빠지면 번역되지 않은 키가 보인다 → PAGE_SCRIPT_LOCALE 에 더한다 */
    public function testScriptLocaleIsComplete(): void
    {
        $page = self::open('/webpage/blocks');
        $locale = self::vars($page->body)[1];
        $lang = [];
        foreach (['common_lang', 'builder/base_lang'] as $file) include APPPATH."language/korean/{$file}.php";

        preg_match_all('~src="[^"]*(public/assets/(?:base|builder)/js/[^"?]+)~', $page->body, $scripts);
        $this->assertGreaterThan(15, count($scripts[1]));
        // 다른 블록이 붙이는 것
        $files = array_merge($scripts[1], array_map(function ($name) { return "public/assets/builder/js/class/{$name}.js"; }, ['BuilderCalendar', 'BuilderChart', 'BuilderComments', 'CommonLogList']));
        $missing = [];
        foreach (array_unique($files) as $file) {
            $this->assertFileExists(FCPATH.$file);
            $source = str_replace("\\'", "'", file_get_contents(FCPATH.$file));
            foreach (array_keys($lang) as $key) {
                // 문구가 아니라 칸·속성 이름으로 쓰는 말
                if (in_array($key, ['id', 'password', 'name'], true) || isset($locale[$key])) continue;
                foreach (["'", '"', '`'] as $quote) if (strpos($source, $quote.$key.$quote) !== false) $missing[] = "$file : $key";
            }
        }
        $this->assertSame([], $missing);
    }

    /** 스타일 토큰(빌더-196): 화면과 라우터의 404 에 한 번, 토큰 설정이 틀려도 검사한 값만 나간다 */
    public function testThemeStyle(): void
    {
        $file = APPPATH.'config/extra/web/web_theme_config.php';
        $original = file_get_contents($file);
        try {
            file_put_contents($file, "<?php\n\$config['web_theme_config'] = ['color' => ['primary' => '#0a5', 'dark' => '#fff;}body{display:none'], 'font' => ['family' => '</style><script>x</script>']];\n");
            foreach (['/webpage' => 200, '/webpage/blocks' => 200, '/no-such-page' => 404, '/webpage/none' => 404] as $path => $status) {
                $page = self::open($path);
                $this->assertSame($status, $page->status, $path);
                $this->assertSame(1, preg_match_all('~<style nonce="[^"]+">(:root\{.*?)</style>~s', $page->body, $m), $path);
                $this->assertStringContainsString('--b-color-primary:#00aa55;', $m[1][0], $path);
                $this->assertStringContainsString('--bs-primary-rgb:0, 170, 85;', $m[1][0], $path);
                $this->assertStringContainsString('--b-color-dark:'.THEME_TOKENS['color']['dark'].';', $m[1][0], $path);
                $this->assertStringNotContainsString('display:none', $m[1][0], $path);
                $this->assertStringNotContainsString('<script>x', $page->body, $path);
                // 테마 → 토큰 → theme.css 순서
                $order = array_map(function ($word) use ($page) { return strpos($page->body, $word); }, ['theme-default.css', '<style nonce', 'web/css/theme.css']);
                $sorted = $order;
                sort($sorted);
                $this->assertSame($sorted, $order, $path);
            }
            unlink($file);
            $this->assertStringContainsString('--b-color-primary:'.THEME_TOKENS['color']['primary'].';', self::open('/no-such-page')->body, '설정 파일이 없으면 기본값');
        } finally {
            file_put_contents($file, $original);
        }
        $this->assertStringNotContainsString('--b-color', self::open('/admin/auth/login')->body);
    }

    public function testNotFound(): void
    {
        // 라우터에서 난 것(없는 클래스)과 컨트롤러 안에서 난 것(없는 메서드·도우미)
        foreach (['/nothing', '/nothing/here/now', '/webpage/nothing', '/webpage/setSeo', '/home/nothing?a=1'] as $path) {
            $page = self::open($path);
            $this->assertSame(404, $page->status, $path);
            $this->assertSame(['페이지를 찾을 수 없습니다 - 사이트', '', 'noindex', ''], self::meta($page->body), $path);
            foreach (['/admin', '<script', 'og:'] as $word) $this->assertStringNotContainsString($word, $page->body, $path);
            $this->assertSame([1, 1], [preg_match_all('~<!DOCTYPE~i', $page->body), substr_count($page->body, '</html>')], $path);
        }

        // 관리자·API 는 전과 같다
        $page = self::open('/admin/nothing');
        $this->assertSame(404, $page->status);
        $this->assertStringContainsString('<title>404 Page Not Found</title>', $page->body);
        foreach (['/api/nothing', '/admin/api/nothing'] as $path) {
            $page = self::open($path);
            $this->assertSame(404, $page->status, $path);
            $this->assertNotNull($page->json, $path);
            $this->assertStringNotContainsString('<html', $page->body, $path);
        }
    }

    /** 설정 경고는 개발 환경에서만 보인다 */
    public function testConfigIssuesOnlyInDevelopment(): void
    {
        $page = self::open('/webpage/broken');
        $this->assertStringContainsString('page-body', $page->body);
        $this->assertSame((getenv('TEST_CI_ENV') ?: 'development') === 'development', strpos($page->body, 'unknown_key') !== false);
    }
}
