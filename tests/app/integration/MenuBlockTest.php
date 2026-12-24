<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 메뉴 관리(block.menu-list)·메뉴 권한(block.menu-auth) 블록 (빌더-168, docs/builder/components.md 7-6).
 * 어디에 놓든 원래 화면을 볼 수 없는 사람에게는 HTML 도 설정도 나가지 않는다
 */
class MenuBlockTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'menublockdemo';
    private const WIDGETS = [
        // 설정으로 다른 리소스·메서드를 가리켜도 자기 화면이다
        ['id' => 'm1', 'component' => 'block.menu-list', 'settings' => ['title' => '<b>Menus', 'resource' => 'articles', 'method' => 'list', 'api' => 'articles']],
        ['id' => 'a1', 'component' => 'block.menu-auth', 'settings' => ['title' => 'Auth', 'buttons' => ['resetDB' => false], 'resource' => 'articles', 'method' => 'list', 'api' => 'articles']],
        // 딸린 블록이 쓰는 이름
        ['id' => 'm1-form', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
        ['id' => 'a1-filter', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
    ];
    private const ROUTE_FILE = APPPATH.'config/extra/admin/admin_route_config.php';

    private static string $routeSource = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $board = ['category' => 'blank', 'widgets' => self::WIDGETS];
        self::makeDemo(self::CLASS_NAME, [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'board'], 'methods' => ['board' => $board]],
        ]);
        // 두 화면과 같은 class(system)의 다른 화면. 컨테이너 안 복사본이고 끝나면 되돌린다
        self::$routeSource = file_get_contents(self::ROUTE_FILE);
        file_put_contents(self::ROUTE_FILE, self::$routeSource."\n\$config['route_config']['system']['methods']['demoBoard'] = ".var_export($board, true).";\n");
        if (function_exists('opcache_invalidate')) @opcache_invalidate(self::ROUTE_FILE, true);
        self::addDemoMenu(self::CLASS_NAME);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$routeSource !== '') file_put_contents(self::ROUTE_FILE, self::$routeSource);
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    /** 화면이 내려준 common.WIDGETS (마지막 것이 전체) */
    private function widgets(string $body): array
    {
        if (!preg_match_all('/common\.WIDGETS = (\{.*?\});(?=common\.|<\/script>|\s)/s', $body, $m)) return [];
        return json_decode(end($m[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    private function elements(string $body): array
    {
        preg_match_all('/data-widget="([^"]+)"/', $body, $m);
        sort($m[1]);
        return $m[1];
    }

    private function board(ApiClient $client, string $path = self::CLASS_NAME.'/board'): string
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        return $response->body;
    }

    /** 메뉴 권한 메뉴의 표시 여부 */
    private static function showMenuAuth(string $grade, bool $show): void
    {
        self::grant($grade, 'system', '000000', 'menuAuth');
        if (!$show) TestDb::exec("UPDATE tbl_menu_auth SET is_show = 0 WHERE grade_cd = '$grade' AND menu_id = ".self::menuId('system', 'menuAuth'));
    }

    /** 개발 환경의 설정 경고(일부러 틀리게 적은 시험 설정)를 뺀 화면 */
    private function output(string $body): string
    {
        return str_replace('\/', '/', preg_replace('/<h6[^>]*>Builder config check.*?<\/ul>/s', '', $body));
    }

    private function assertNoMenuList(string $body): void
    {
        $body = $this->output($body);
        foreach (['builder-menu-list', 'data-menu-tree', 'block.menu-list', '"m1', 'app-page-menu-list.js', 'admin/api/menuList'] as $text) $this->assertStringNotContainsString($text, $body);
    }

    private function assertNoMenuAuth(string $body): void
    {
        $body = $this->output($body);
        foreach (['block.menu-auth', '"a1', 'renderMenuAuthCheckbox', 'fillDefaultAuth', 'app-page-menu-auth.js', 'admin/api/menuAuth'] as $text) $this->assertStringNotContainsString($text, $body);
    }

    public function testOriginalScreens(): void
    {
        $client = $this->systemAdmin();
        $body = $client->request('GET', '/admin/system/menuList')->body;
        $this->assertSame(['menu-list', 'menu-list-form'], $this->elements($body));
        $widgets = $this->widgets($body);
        $this->assertSame(['component' => 'block.menu-list', 'form' => 'menu-list-form'], $widgets['menu-list']);

        $body = $client->request('GET', '/admin/system/menuAuth')->body;
        $this->assertSame(['list-filter', 'list-table'], $this->elements($body));
        $list = $this->widgets($body)['list-table'];
        $this->assertSame(['block.menu-auth', 'list-filter', false], [$list['component'], $list['filter'], $list['LIST_PAGING']]);
    }

    public function testBlocksOnOtherScreen(): void
    {
        foreach ([self::CLASS_NAME.'/board', 'system/demoBoard'] as $path) {
            $body = $this->board($this->systemAdmin(), $path);
            $this->assertSame(['a1', 'a1-filter', 'm1', 'm1-form'], $this->elements($body), $path);
            $widgets = $this->widgets($body);

            $this->assertSame(['block.menu-list', 'm1-form'], [$widgets['m1']['component'], $widgets['m1']['form']]);
            $this->assertStringEndsWith('/admin/api/menuList', $widgets['m1']['CONTEXT']['API_URI']);
            $this->assertSame(['menu_id'], $widgets['m1']['CONTEXT']['IDENTIFIER']);
            $this->assertSame(['block.form', 'm1'], [$widgets['m1-form']['component'], $widgets['m1-form']['owner']]);
            $this->assertStringContainsString('&lt;b&gt;Menus', $body);

            $this->assertSame(['block.menu-auth', 'a1-filter', false], [$widgets['a1']['component'], $widgets['a1']['filter'], $widgets['a1']['LIST_PAGING']]);
            $this->assertStringEndsWith('/admin/api/menuAuth', $widgets['a1']['CONTEXT']['API_URI']);
            $this->assertSame(['grade_cd' => 'USR001'], $widgets['a1']['CONTEXT']['API_PARAMS']);
            $this->assertSame(['menu_id', 'grade_cd'], $widgets['a1']['CONTEXT']['IDENTIFIER']);
            $this->assertSame(['block.filter', 'a1'], [$widgets['a1-filter']['component'], $widgets['a1-filter']['owner']]);
            $this->assertFalse($widgets['a1']['LIST_BUTTONS']['resetDB']);
            $this->assertNotEmpty($widgets['a1']['LIST_BUTTONS']['fillDefault']);
            foreach (['menu-list', 'menu-auth'] as $name) $this->assertSame(1, substr_count($body, "app-page-{$name}.js"));
        }
    }

    /** 메뉴 관리는 시스템 관리자 메뉴, 메뉴 권한은 그 메뉴가 보이는 등급만. 읽기 권한이 있어도 메뉴가 없으면 안 된다 */
    public function testBlocksFollowTheirOwnScreenPermission(): void
    {
        foreach (['USR001', 'USR002'] as $grade) {
            [$id] = self::makeUser($grade);
            self::grant($grade, self::CLASS_NAME);

            self::showMenuAuth($grade, true);
            $body = $this->board($this->login($id));
            $this->assertNoMenuList($body);
            $this->assertSame(['a1', 'a1-filter'], $this->elements($body), "$grade 메뉴가 보임");

            self::showMenuAuth($grade, false);
            $body = $this->board($this->login($id));
            $this->assertNoMenuList($body);
            $this->assertNoMenuAuth($body);
        }
    }

    /** nav 와 저장된 메뉴에서 시스템 메뉴를 모두 뺀 프로젝트: 원래 화면처럼 시스템 관리자만 */
    public function testWithoutSystemMenusOnlySystemAdmin(): void
    {
        $cache = APPPATH.'cache/menu_done';
        $nav = APPPATH.'config/extra/admin/admin_nav_config.php';
        $saved = [$cache => file_get_contents($cache), $nav => file_get_contents($nav)];
        $drop = function (array $menus) use (&$drop): array {
            $kept = [];
            foreach ($menus as $menu) {
                if (($menu['class'] ?? '') === 'system') continue;
                if (!empty($menu['subMenu'])) $menu['subMenu'] = $drop($menu['subMenu']);
                $kept[] = $menu;
            }
            return $kept;
        };
        $data = unserialize($saved[$cache]);
        $data['data'] = $drop($data['data']);
        $config = [];
        (function () use ($nav, &$config) { include $nav; })();
        $this->assertNotSame($config['admin_nav_menu'], $drop($config['admin_nav_menu']));
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        try {
            file_put_contents($cache, serialize($data));
            file_put_contents($nav, $saved[$nav]."\n\$config['admin_nav_menu'] = ".var_export($drop($config['admin_nav_menu']), true).";\n");
            $client = $this->login($id);
            $this->assertSame(403, $client->request('GET', '/admin/system/fragment/menuAuth')->status, '원래 화면');
            $body = $this->board($client);
            $this->assertNoMenuList($body);
            $this->assertNoMenuAuth($body);
            $this->assertStringContainsString('data-widget="a1"', $this->board($this->systemAdmin()));
        } finally {
            foreach ($saved as $file => $content) file_put_contents($file, $content);
        }
    }

    /** 같은 class 의 다른 화면을 열 수 있어도 그 화면의 권한으로 새지 않는다 */
    public function testSystemScreenDoesNotLendItsPermission(): void
    {
        [$id] = self::makeUser('USR001');
        self::showMenuAuth('USR001', true);
        // 이 화면의 메뉴를 보이게 둔다 (메뉴가 없으면 화면부터 막힌다)
        $cache = APPPATH.'cache/menu_done';
        $saved = file_get_contents($cache);
        $data = unserialize($saved);
        foreach ($data['data'] as &$menu) {
            if (($menu['class'] ?? '') === self::CLASS_NAME) $menu = array_merge($menu, ['class' => 'system', 'method' => 'demoBoard']);
        }
        unset($menu);
        self::grant('USR001', self::CLASS_NAME);
        try {
            file_put_contents($cache, serialize($data));
            $this->assertNoMenuList($this->board($this->login($id), 'system/demoBoard'));
            self::showMenuAuth('USR001', false);
            $this->assertNoMenuAuth($this->board($this->login($id), 'system/demoBoard'));
        } finally {
            file_put_contents($cache, $saved);
        }
    }

    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
        $this->assertStringNotContainsString('<', $response->body, $path);
    }

    public function testFragments(): void
    {
        $client = $this->systemAdmin();
        $data = $client->request('GET', '/admin/system/fragment/menuList?m=1')->json;
        $this->assertSame('menu-list--m1', $data['main']);
        $this->assertEqualsCanonicalizing(['menu-list--m1', 'menu-list--m1-form'], array_keys($data['widgets']));
        $this->assertSame(['menu-list--m1', 'menu-list--m1-form'], $this->elements($data['html']));
        $this->assertDoesNotMatchRegularExpression('/<script|\son[a-z]+=/i', preg_replace('/<!--.*?-->/s', '', $data['html']));
        $this->assertNotEmpty(preg_grep('/app-page-menu-list\.js$/', $data['assets']));
        $this->assertDenied(403, $client, 'system/fragment/menuList?layout=modal');

        foreach (['', '&layout=modal'] as $more) {
            $data = $client->request('GET', "/admin/system/fragment/menuAuth?m=1{$more}")->json;
            $this->assertEqualsCanonicalizing(['list-table--m1', 'list-table--m1-filter'], array_keys($data['widgets']));
            $this->assertSame(['grade_cd' => 'USR001'], $data['widgets']['list-table--m1']['CONTEXT']['API_PARAMS']);
            $this->assertNotEmpty(preg_grep('/app-page-menu-auth\.js$/', $data['assets']));
        }
        $this->assertDenied(400, $client, 'system/fragment/menuAuth?layout=modal&mode=pick');
        // 직접 만든 다른 화면은 그대로 막혀 있다
        $this->assertDenied(404, $client, 'system/fragment/sysCfg');
    }

    public function testFragmentsAreDenied(): void
    {
        foreach (['menuList', 'menuAuth'] as $method) $this->assertDenied(401, new ApiClient(), "system/fragment/{$method}");

        foreach (['USR001', 'USR002'] as $grade) {
            [$id] = self::makeUser($grade);
            self::grant($grade, self::CLASS_NAME);
            self::showMenuAuth($grade, false);
            $client = $this->login($id);
            foreach (['system/fragment/menuList', 'system/fragment/menuAuth', self::CLASS_NAME.'/fragment/board/m1', self::CLASS_NAME.'/fragment/board/a1'] as $path) $this->assertDenied(403, $client, $path);

            self::showMenuAuth($grade, true);
            $client = $this->login($id);
            $this->assertDenied(403, $client, 'system/fragment/menuList');
            $this->assertSame(200, $client->request('GET', '/admin/system/fragment/menuAuth')->status, $grade);
            $this->assertSame(200, $client->request('GET', '/admin/'.self::CLASS_NAME.'/fragment/board/a1')->status, $grade);
        }
    }
}
