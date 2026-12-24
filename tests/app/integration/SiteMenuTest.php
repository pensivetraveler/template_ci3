<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 모든 사용자 페이지의 위 메뉴·바닥글(block.site-menu·block.footer, web_nav_config)과 예시 페이지 (빌더-202, docs/builder/components.md 7-16)
 */
class SiteMenuTest extends ApiTestCase
{
    use DemoResource;

    private static string $file = APPPATH.'config/extra/web/web_nav_config.php';
    private static string $original;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $screen = ['category' => 'blank'];
        $links = [
            ['text' => 'open', 'url' => '/sitedemo'],
            ['text' => 'open-tab', 'url' => '/sitedemo?tab=2'],
            ['text' => 'member', 'url' => '/sitedemo/member'],
            ['text' => 'guest', 'url' => '/sitedemo/guest/'],
            ['text' => 'grade', 'url' => '/SiteDemo/grade?a=1#b'],
            ['text' => 'noaccess', 'url' => '/sitedemo/noaccess'],
            ['text' => 'typo', 'url' => '/sitedemo/typo'],
            ['text' => 'missing', 'url' => '/sitedemo/nothing'],
            ['text' => 'item3', 'url' => '/sitedemo/item/3'],
            ['text' => 'item4', 'url' => '/sitedemo/item/4'],
            ['text' => 'narrow', 'url' => '/sitedemo', 'access' => 'member'],
            ['text' => 'wider', 'url' => '/sitedemo/member', 'access' => 'public'],
            ['text' => 'wrong', 'url' => '/sitedemo', 'access' => 'everyone'],
            ['text' => 'outside <b>', 'url' => 'https://example.com/?a=1&b=2', 'new_tab' => true],
            ['text' => 'script', 'url' => 'javascript:alert(1)'],
            ['text' => '', 'url' => '/sitedemo'],
            'x',
        ];
        self::makeDemo('sitedemo', ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'main'],
            'methods' => [
                'item' => $screen + ['access' => 'public'],
                'main' => $screen + ['access' => 'public'],
                'member' => $screen + ['access' => 'member'],
                'guest' => $screen + ['access' => 'guest'],
                'grade' => $screen + ['access' => ['USR010']],
                'noaccess' => $screen,
                'typo' => $screen + ['access' => 'publik'],
                'off' => $screen + ['access' => 'public', 'layout' => ['menu' => false, 'footer' => false]],
                'block' => $screen + ['access' => 'public', 'layout' => ['menu' => false], 'widgets' => [['id' => 'm1', 'component' => 'block.site-menu', 'settings' => ['links' => array_slice($links, 0, 4)]]]],
            ],
        ]], implode("\n", array_map(function ($name) {
            return "    public function {$name}(\$id = 0) { \$this->viewApp(['subPage' => 'web/sitedemo/body']); }";
        }, ['item', 'main', 'member', 'guest', 'grade', 'noaccess', 'typo', 'off'])), 'web');
        self::writeDemo('views/web/sitedemo/body.php', '<p>page-body</p>');

        self::$original = file_get_contents(self::$file);
        self::writeNav(['menu' => ['links' => $links, 'align' => 'center'], 'footer' => ['html' => '<p onclick="x()">foot</p><script>alert(1)</script>', 'links' => array_slice($links, 0, 4)]]);
    }

    public static function tearDownAfterClass(): void
    {
        file_put_contents(self::$file, self::$original);
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private static function writeNav($nav): void
    {
        file_put_contents(self::$file, "<?php\n\$config['web_nav_config'] = ".var_export($nav, true).";\n");
    }

    private static function open(string $path, ?ApiClient $client = null): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], [], ['X-Requested-With: none']);
    }

    private static function xpath(string $body): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$body);
        return new DOMXPath($dom);
    }

    private static function texts(DOMXPath $xpath, string $query): array
    {
        $texts = [];
        foreach ($xpath->query($query) as $node) $texts[] = trim($node->nodeValue);
        return $texts;
    }

    /** 메뉴는 그 방문자가 열 수 있는 화면만. 넓은 폭의 목록과 좁은 폭의 목록이 같다 */
    public function testLinksFollowAccess(): void
    {
        [$member] = self::makeUser('USR010');
        [$other] = self::makeUser('USR011');
        $expected = [
            '비로그인' => [null, ['open', 'open-tab', 'guest', 'item3', 'item4', 'outside <b>'], ['open', 'open-tab', 'guest']],
            '회원' => [$this->login($member), ['open', 'open-tab', 'member', 'grade', 'noaccess', 'item3', 'item4', 'narrow', 'wider', 'outside <b>'], ['open', 'open-tab', 'member']],
            '다른 등급' => [$this->login($other), ['open', 'open-tab', 'member', 'noaccess', 'item3', 'item4', 'narrow', 'wider', 'outside <b>'], ['open', 'open-tab', 'member']],
        ];
        foreach ($expected as $who => [$client, $menu, $footer]) {
            $page = self::open('/sitedemo', $client);
            $this->assertSame(200, $page->status, $who);
            $x = self::xpath($page->body);
            $this->assertSame($menu, self::texts($x, '//body/header//div[contains(@class,"d-lg-block")]//li/a'), $who);
            $this->assertSame($menu, self::texts($x, '//body/header//details//li/a'), $who);
            $this->assertSame($footer, self::texts($x, '//body/footer//li/a'), $who);
        }
    }

    public function testMarkup(): void
    {
        $page = self::open('/sitedemo');
        $x = self::xpath($page->body);
        $this->assertStringNotContainsString('<script', $page->body);
        // 건너뛰기 링크가 body 의 첫 요소이고 그 대상이 있다. 순서는 메뉴 → 본문 → 바닥글
        // (div 는 일부러 틀린 링크에 대한 개발 환경의 설정 경고)
        $this->assertSame(['a', 'header', 'main', 'footer'], array_map(function ($node) { return $node->nodeName; }, iterator_to_array($x->query('//body/*[not(self::div)]'))));
        $this->assertSame([['#content'], 1], [self::texts($x, '//body/a[1]/@href'), $x->query('//main[@id="content"]')->length]);
        $this->assertSame(1, $x->query('//header//details/summary')->length);
        $this->assertSame(1, $x->query('//header//ul[contains(@class,"justify-content-center")]')->length);
        $this->assertSame([['https://example.com/?a=1&b=2'], ['noopener']], [self::texts($x, '//header//details//a[@target="_blank"]/@href'), self::texts($x, '//header//details//a[@target="_blank"]/@rel')]);
        $this->assertSame([0, ['foot']], [$x->query('//footer//@onclick')->length, self::texts($x, '//footer//p')]);
        $this->assertSame(0, $x->query('//a[starts-with(@href,"javascript")]')->length);

        $off = self::xpath(self::open('/sitedemo/off')->body);
        $this->assertSame([0, 0, 1], [$off->query('//header')->length, $off->query('//footer')->length, $off->query('//main')->length]);

        // 화면의 widgets 로 놓아도 같은 규칙
        $block = self::xpath(self::open('/sitedemo/block')->body);
        $this->assertSame(['open', 'open-tab', 'guest'], self::texts($block, '//main//header[@data-widget="m1"]//details//li/a'));
    }

    public function testCurrentPage(): void
    {
        $expected = ['/sitedemo' => ['open'], '/sitedemo/main?utm=1' => ['open'], '/sitedemo/item/3' => ['item3'], '/sitedemo/item/5' => [], '/sitedemo/guest' => ['guest'], '/home' => [], '/sitedemo/nothing' => []];
        foreach ($expected as $path => $current) {
            $this->assertSame($current, self::texts(self::xpath(self::open($path)->body), '//header//details//a[@aria-current="page"]'), $path);
        }
    }

    /** 오류 화면은 누가 보는지 모르므로 누구나 여는 화면만. 로그인해도 같다 */
    public function testNotFoundPage(): void
    {
        [$member] = self::makeUser('USR010');
        foreach (['/no-such-page', '/sitedemo/nothing'] as $path) foreach ([null, $this->login($member)] as $client) {
            $page = self::open($path, $client);
            $this->assertSame(404, $page->status, $path);
            $x = self::xpath($page->body);
            $this->assertSame(['open', 'open-tab', 'item3', 'item4', 'outside <b>'], self::texts($x, '//header//details//li/a'), $path);
            $this->assertSame(['open', 'open-tab'], self::texts($x, '//footer//li/a'), $path);
            $this->assertStringNotContainsString('A PHP Error', $page->body, $path);
        }
    }

    /** 메뉴 설정이 틀리거나 없어도 화면과 404 는 나온다 */
    public function testBrokenConfig(): void
    {
        $current = file_get_contents(self::$file);
        try {
            $codes = [
                '<?php $config["web_nav_config"] = "x";', '<?php $config["web_nav_config"] = ["menu" => ["links" => "x", "logo" => "javascript:1", "align" => ["x"]], "footer" => "x"];',
                '<?php $config["web_nav_config"] = ["menu" => ["links" => [["text" => ["a"], "url" => ["/home"]], ["text" => "lang:Cancel", "url" => "/home"]]]];',
            ];
            foreach ($codes as $code) {
                file_put_contents(self::$file, $code);
                foreach (['/sitedemo' => 200, '/no-such-page' => 404, '/sitedemo/nothing' => 404] as $path => $status) {
                    $page = self::open($path);
                    $this->assertSame([$status, 1], [$page->status, substr_count($page->body, '</html>')], "$path $code");
                    foreach (['A PHP Error', 'javascript:'] as $word) $this->assertStringNotContainsString($word, substr($page->body, strpos($page->body, '<main')), "$path $code");
                }
            }
            // 컨트롤러가 없는 404 에서는 문구 파일을 읽지 못해 그 링크만 빠진다
            $this->assertSame(['취소'], self::texts(self::xpath(self::open('/sitedemo')->body), '//header//details//li/a'));

            // 컨트롤러가 있을 때만 있는 상수를 쓴 설정: 메뉴 없이 404 를 그린다
            file_put_contents(self::$file, '<?php $config["web_nav_config"] = ["menu" => ["logo" => PLATFORM_ASSET_URI]];');
            $page = self::open('/no-such-page');
            $this->assertSame([404, false], [$page->status, strpos($page->body, 'PLATFORM_ASSET_URI')]);
            $this->assertStringContainsString('</html>', $page->body);
        } finally {
            file_put_contents(self::$file, $current);
        }
    }

    /** 예시 페이지: 블록만으로 그린다. 스크립트·개발 경고·경로 표시가 없고 h1 은 하나다. 템플릿의 메뉴 링크는 모두 열린다 */
    public function testExamplePages(): void
    {
        $current = file_get_contents(self::$file);
        file_put_contents(self::$file, self::$original);
        try {
            foreach (['/home' => '홈', '/about' => '소개'] as $path => $name) {
                $page = self::open($path);
                $this->assertSame(200, $page->status, $path);
                foreach (['<script', 'breadcrumb', 'alert-', '준비 중'] as $word) $this->assertStringNotContainsString($word, $page->body, "$path $word");
                $x = self::xpath($page->body);
                $this->assertSame(1, $x->query('//h1')->length, $path);
                $this->assertGreaterThan(3, $x->query('//main/section')->length, $path);
                $this->assertSame([$name], self::texts($x, '//header//details//a[@aria-current="page"]'), $path);
                foreach ($x->query('//header//li/a/@href|//footer//li/a/@href|//main//a/@href') as $href) {
                    if (strpos($href->nodeValue, 'mailto:') !== 0) $this->assertSame(200, self::open(parse_url($href->nodeValue, PHP_URL_PATH))->status, $href->nodeValue);
                }
            }
        } finally {
            file_put_contents(self::$file, $current);
        }
    }

    /**
     * 템플릿의 메뉴: 로그인·가입·내 정보는 .env 로 그 화면을 연 프로젝트에만 (빌더-232).
     * $hasLogin·$hasSignup 은 메뉴 설정이 .env 를 직접 보던 때의 판정이다 — 값만 있는 파일로 바꾼 뒤에도 방문자의 메뉴가 같아야 한다
     */
    public function testTemplateMenuFollowsEnv(): void
    {
        [$user] = self::makeUser('USR010');
        $member = $this->login($user);
        $current = file_get_contents(self::$file);
        file_put_contents(self::$file, self::$original);
        try {
            foreach (['', 'false', '0', 'TRUE', '1', 'on', 'x'] as $auth) foreach (['', '0', 'USR010', 'USR000', ' '] as $signup) {
                $env = ['WEB_AUTH_API' => $auth, 'SIGNUP_USER_CD' => $signup];
                $hasLogin = filter_var($auth, FILTER_VALIDATE_BOOLEAN);
                $hasSignup = $hasLogin && $signup;
                $menus = [
                    '비로그인' => ['/home', null, array_merge(['홈', '소개'], $hasLogin ? ['로그인'] : [], $hasSignup ? ['회원가입'] : [])],
                    '회원' => ['/home', $member, array_merge(['홈', '소개'], $hasLogin ? ['내 정보', '로그아웃'] : [])],
                    '404' => ['/no-such-page', null, ['홈', '소개']],
                    '회원 404' => ['/no-such-page', $member, ['홈', '소개']],
                ];
                foreach ($menus as $who => [$path, $client, $menu]) {
                    $x = self::xpath(($client ?? new ApiClient())->request('GET', $path, [], $env, ['X-Requested-With: none'])->body);
                    $label = $who.' '.json_encode($env);
                    $this->assertSame($menu, self::texts($x, '//body/header//div[contains(@class,"d-lg-block")]//li/a'), $label);
                    $this->assertSame($menu, self::texts($x, '//body/header//details//li/a'), $label);
                    $this->assertSame(['소개'], self::texts($x, '//body/footer//li/a'), $label);
                }
            }
        } finally {
            file_put_contents(self::$file, $current);
        }
    }

    /** 값만 있는 파일이라야 편집기에서 고치고 resource_apply 로 적용한다 */
    public function testTemplateMenuIsLiteral(): void
    {
        require_once APPPATH.'libraries/Resource_converter.php';
        $converter = new Resource_converter();
        $statements = $converter->findConfigStatements(self::$original);
        $this->assertSame([['web_nav_config']], array_column($statements, 'keys'));
        $this->assertSame([], $converter->findComputed(self::$original, $statements[0]));
    }

    /** 관리자 화면에는 붙지 않고, 관리자 메뉴(tbl_menu·캐시)는 그대로다 */
    public function testAdminIsUntouched(): void
    {
        $before = [TestDb::row('SELECT COUNT(*) c, MAX(menu_id) m FROM tbl_menu'), md5_file(APPPATH.'cache/menu_done')];
        self::open('/sitedemo');
        self::open('/no-such-page');
        clearstatcache();
        $this->assertSame($before, [TestDb::row('SELECT COUNT(*) c, MAX(menu_id) m FROM tbl_menu'), md5_file(APPPATH.'cache/menu_done')]);
        $this->assertStringNotContainsString('builder-site-', $this->systemAdmin()->request('GET', '/admin/dashboard')->body);
    }
}
