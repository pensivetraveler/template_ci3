<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 시스템 설정(block.system-config)·시스템 코드(block.system-code) 블록 (빌더-170, docs/builder/components.md 7-8).
 * 어디에 놓든 원래 화면을 볼 수 없는 사람에게는 HTML·설정·환경값이 나가지 않고, 볼 수 있어도 원래 화면보다 더 나가지 않는다
 */
class SystemBlockTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'systemblockdemo';
    private const WIDGETS = [
        // 설정으로 다른 리소스·메서드를 가리켜도 자기 화면이다
        ['id' => 'c1', 'component' => 'block.system-config', 'settings' => ['title' => '<b>Config', 'resource' => 'articles', 'method' => 'list', 'api' => 'articles']],
        ['id' => 'd1', 'component' => 'block.system-code', 'settings' => ['title' => 'Codes', 'resource' => 'articles', 'method' => 'list', 'api' => 'articles', 'buttons' => ['add' => false]]],
        // 딸린 블록이 쓰는 이름
        ['id' => 'c1-form', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
        ['id' => 'c1-big', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
        ['id' => 'd1-list', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
        ['id' => 'd1-side', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
        ['id' => 'd1-big', 'component' => 'block.list', 'settings' => ['resource' => 'articles']],
    ];
    private const CONFIG_IDS = ['c1', 'c1-big', 'c1-form'];
    private const CODE_IDS = ['d1', 'd1-big', 'd1-list', 'd1-side'];
    /** 가려 보이는 환경값(cfg_type password) */
    private const SECRET = 'sysBlockSecret170';

    private static array $saved = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::makeDemo(self::CLASS_NAME, [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'board'], 'methods' => [
                'board' => ['category' => 'blank', 'widgets' => self::WIDGETS],
            ]],
        ]);
        self::addDemoMenu(self::CLASS_NAME);
        TestDb::exec("REPLACE INTO tbl_sys_cfg (cmb_cfg, big_cfg, sml_cfg, cfg_name, cfg_val, cfg_type, cfg_options, created_id) VALUES
            ('SBT_000', 'SBT', '000', '블록 시험', '', 'text', '', 1), ('SBT_KEY', 'SBT', 'KEY', '<i>Key', '".self::SECRET."', 'password', '', 1)");
    }

    public static function tearDownAfterClass(): void
    {
        TestDb::exec("DELETE FROM tbl_sys_cfg WHERE big_cfg = 'SBT'");
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        foreach (self::$saved as $file => $content) self::put($file, $content);
        self::$saved = [];
    }

    /** 컨테이너 안 복사본의 파일을 바꾼다. 시험이 끝나면 되돌린다 */
    private static function change(string $path, callable $change): void
    {
        $file = APPPATH.$path;
        $content = file_get_contents($file);
        self::$saved += [$file => $content];
        self::put($file, $change($content));
    }

    private static function put(string $file, string $content): void
    {
        file_put_contents($file, $content);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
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

    private function page(ApiClient $client, string $path = self::CLASS_NAME.'/board'): string
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        return $response->body;
    }

    /** 개발 환경의 설정 경고(일부러 틀리게 적은 시험 설정)와 요청마다 바뀌는 nonce(찾는 글자와 우연히 겹칠 수 있음)를 뺀 화면 */
    private function output(string $body): string
    {
        return str_replace('\/', '/', preg_replace(['/<h6[^>]*>Builder config check.*?<\/ul>/s', '/ nonce="[^"]*"/'], '', $body));
    }

    private function assertNoSystemBlocks(string $body): void
    {
        $body = $this->output($body);
        foreach ([
            self::SECRET, 'SBT_KEY', 'data-big-cfg', 'builder-system-', 'data-config-action', 'edit-big-cd', 'block.system-', '"c1', '"d1',
            'app-page-system-', 'admin/api/sysCfg', 'admin/api/sysCode', 'DISABLED_OPTIONS',
        ] as $text) $this->assertStringNotContainsString($text, $body);
    }

    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
        $this->assertStringNotContainsString('<', $response->body, $path);
        $this->assertStringNotContainsString(self::SECRET, $response->body, $path);
    }

    /** 가려 보이는 값은 password 칸의 값으로 한 번만 나가고 설정(JS)에는 없다 */
    private function assertSecretOnlyInPasswordInput(string $html, string $id): void
    {
        $this->assertSame(1, substr_count($html, self::SECRET), $id);
        $this->assertMatchesRegularExpression('/<input type="password" name="SBT_KEY" value="'.self::SECRET.'" id="'.$id.'-SBT_KEY"[^>]* readonly>/', $html);
    }

    public function testOriginalScreens(): void
    {
        $body = $this->page($this->systemAdmin(), 'system/sysCfg');
        $config = $this->widgets($body)['sys-cfg'];
        $this->assertSame(['block.system-config', 'sys-cfg-form', 'big-cfg-form'], [$config['component'], $config['form'], $config['big']]);
        $this->assertSecretOnlyInPasswordInput($body, 'sys-cfg');
        $this->assertStringContainsString('&lt;i&gt;Key', $body);

        $body = $this->page($this->systemAdmin(), 'system/sysCode');
        $widgets = $this->widgets($body);
        $this->assertSame(['component' => 'block.system-code', 'list' => 'list-table', 'big' => 'big-cd-form'], $widgets['sys-code']);
        $this->assertSame('list-form', $widgets['list-table']['form']);
        $this->assertMatchesRegularExpression('/common\.API_PARAMS = \{"big_cd":"[A-Z]{3}"\}/', $body);
    }

    public function testBlocksOnOtherScreen(): void
    {
        $body = $this->page($this->systemAdmin());
        $this->assertSame(array_merge(self::CONFIG_IDS, self::CODE_IDS), $this->elements($body));
        $widgets = $this->widgets($body);

        $this->assertSame(['block.system-config', 'c1-form', 'c1-big'], [$widgets['c1']['component'], $widgets['c1']['form'], $widgets['c1']['big']]);
        $this->assertStringEndsWith('/admin/api/sysCfg', $widgets['c1']['CONTEXT']['API_URI']);
        $this->assertSame(['cmb_cfg'], $widgets['c1']['CONTEXT']['IDENTIFIER']);
        foreach (['c1-form', 'c1-big'] as $id) $this->assertSame(['block.form', 'c1'], [$widgets[$id]['component'], $widgets[$id]['owner']]);
        $this->assertContains('cfg_val', array_column($widgets['c1-form']['FORM_DATA'], 'field'));
        $this->assertStringContainsString('&lt;b&gt;Config', $body);
        $this->assertSecretOnlyInPasswordInput($body, 'c1');

        $this->assertSame(['block.system-code', 'd1-list', 'd1-big'], [$widgets['d1']['component'], $widgets['d1']['list'], $widgets['d1']['big']]);
        $this->assertStringEndsWith('/admin/api/sysCode', $widgets['d1']['CONTEXT']['API_URI']);
        $this->assertSame(['cmb_cd'], $widgets['d1']['CONTEXT']['IDENTIFIER']);
        $this->assertSame(['big_cd'], array_keys($widgets['d1']['CONTEXT']['API_PARAMS']));
        $this->assertSame(['block.list', 'd1', 'd1-side'], [$widgets['d1-list']['component'], $widgets['d1-list']['owner'], $widgets['d1-list']['form']]);
        $this->assertSame(['block.form', 'd1-list'], [$widgets['d1-side']['component'], $widgets['d1-side']['owner']]);
        $this->assertSame(['block.form', 'd1'], [$widgets['d1-big']['component'], $widgets['d1-big']['owner']]);
        // 목록 버튼은 이 블록의 설정이 아니다
        $this->assertTrue($widgets['d1-list']['LIST_BUTTONS']['add']);

        foreach (['config', 'code'] as $name) $this->assertSame(1, substr_count($body, "app-page-system-{$name}.js"));
        preg_match_all('/ id="([^"]+)"/', $body, $m);
        $this->assertSame([], array_values(array_filter(array_keys(array_filter(array_count_values($m[1]), function ($count) { return $count > 1; })), function ($id) {
            return preg_match('/^[cd]1/', $id) === 1;
        })), '겹치는 id');
    }

    /** 두 화면은 시스템 관리자 메뉴(isSuper)다. 메뉴 권한 행이 DB 에 들어 있어도 블록·fragment 로는 나가지 않는다 */
    public function testOnlySystemAdminSeesBlocks(): void
    {
        foreach (['USR001', 'USR002'] as $grade) {
            [$id] = self::makeUser($grade);
            self::grant($grade, self::CLASS_NAME);
            foreach ([false, true] as $hasRow) {
                foreach (['sysCfg', 'sysCode'] as $method) {
                    if ($hasRow) self::grant($grade, 'system', '111111', $method);
                    else TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = '$grade' AND menu_id = ".self::menuId('system', $method));
                }
                $client = $this->login($id);
                $body = $this->page($client);
                $this->assertNoSystemBlocks($body);
                $this->assertSame([], $this->elements($body), $grade);
                foreach (['sysCfg', 'sysCode', 'index', 'sysCfg/sys-cfg'] as $path) $this->assertDenied(403, $client, "system/fragment/$path");
                foreach (['c1', 'd1'] as $widget) $this->assertDenied(403, $client, self::CLASS_NAME."/fragment/board/$widget");
            }
            TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = '$grade' AND menu_id IN (".self::menuId('system', 'sysCfg').', '.self::menuId('system', 'sysCode').')');
        }
        foreach (['system/fragment/sysCfg', 'system/fragment/sysCode', self::CLASS_NAME.'/fragment/board/c1'] as $path) $this->assertDenied(401, new ApiClient(), $path);
    }

    /** 시스템 메뉴를 아예 뺀 프로젝트: isSuper 를 볼 메뉴가 없어도 시스템 관리자만 */
    public function testWithoutSystemMenusOnlySystemAdmin(): void
    {
        $drop = function (array $menus) use (&$drop): array {
            $kept = [];
            foreach ($menus as $menu) {
                if (($menu['class'] ?? '') === 'system') continue;
                if (!empty($menu['subMenu'])) $menu['subMenu'] = $drop($menu['subMenu']);
                $kept[] = $menu;
            }
            return $kept;
        };
        self::change('config/extra/admin/admin_nav_config.php', function ($code) use ($drop) {
            $config = [];
            include APPPATH.'config/extra/admin/admin_nav_config.php';
            return $code."\n\$config['admin_nav_menu'] = ".var_export($drop($config['admin_nav_menu']), true).";\n";
        });
        self::change('cache/menu_done', function ($cache) use ($drop) {
            $cache = unserialize($cache);
            return serialize(['data' => $drop($cache['data'])] + $cache);
        });
        [$id] = self::makeUser('USR001');
        self::grant('USR001', self::CLASS_NAME);
        $client = $this->login($id);
        $this->assertNoSystemBlocks($this->page($client));
        foreach (['sysCfg', 'sysCode'] as $method) $this->assertDenied(403, $client, "system/fragment/$method");
        $this->assertSame(array_merge(self::CONFIG_IDS, self::CODE_IDS), $this->elements($this->page($this->systemAdmin())));
    }

    /** isSuper 를 푼 프로젝트: 메뉴가 보이는 등급은 원래 화면처럼 읽기만 하고, 한 화면의 메뉴가 다른 화면을 열어 주지 않는다 */
    public function testReadOnlyWhenMenuIsOpened(): void
    {
        $open = function (array $menus) use (&$open): array {
            foreach ($menus as &$menu) {
                if (isset($menu['isSuper'])) $menu['isSuper'] = false;
                if (!empty($menu['subMenu'])) $menu['subMenu'] = $open($menu['subMenu']);
            }
            return $menus;
        };
        self::change('config/extra/admin/admin_nav_config.php', function ($code) { return str_replace("'isSuper' => true", "'isSuper' => false", $code); });
        self::change('cache/menu_done', function ($cache) use ($open) {
            $cache = unserialize($cache);
            return serialize(['data' => $open($cache['data'])] + $cache);
        });
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        $menus = self::menuId('system', 'sysCfg').', '.self::menuId('system', 'sysCode');
        try {
            foreach (['sysCfg' => self::CONFIG_IDS, 'sysCode' => self::CODE_IDS] as $method => $ids) {
                TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id IN ($menus)");
                self::grant('USR002', 'system', '111111', $method);
                $client = $this->login($id);
                $board = $this->page($client);
                $this->assertSame($ids, $this->elements($board), $method);
                $fragment = $client->request('GET', "/admin/system/fragment/$method");
                $this->assertSame(200, $fragment->status, $method);

                foreach ([$this->page($client, "system/$method"), $board, $fragment->json['html']] as $html) {
                    foreach (['data-config-action', 'add-big-cd'] as $text) $this->assertStringNotContainsString($text, $html, $method);
                }
                if ($method === 'sysCode') {
                    $this->assertSame(['add', 'excel'], array_keys($this->widgets($board)['d1-list']['LIST_BUTTONS']));
                    $this->assertSame(['add', 'excel'], array_keys($fragment->json['widgets']['sys-code-list']['LIST_BUTTONS']));
                    $this->assertStringNotContainsString(self::SECRET, $board.$fragment->body);
                }
            }
        } finally {
            TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id IN ($menus)");
        }
    }

    public function testFragments(): void
    {
        $client = $this->systemAdmin();
        foreach ([
            'sysCfg' => ['sys-cfg--m2', ['sys-cfg--m2', 'sys-cfg--m2-big', 'sys-cfg--m2-form'], 'app-page-system-config'],
            'sysCode' => ['sys-code--m2', ['sys-code--m2', 'sys-code--m2-big', 'sys-code--m2-list', 'sys-code--m2-side'], 'app-page-system-code'],
        ] as $method => [$main, $ids, $script]) {
            $response = $client->request('GET', "/admin/system/fragment/$method?m=2");
            $this->assertSame(200, $response->status, $response->body);
            $data = $response->json;
            $this->assertSame($main, $data['main']);
            $this->assertEqualsCanonicalizing($ids, array_keys($data['widgets']));
            $this->assertSame($ids, $this->elements($data['html']));
            $this->assertDoesNotMatchRegularExpression('/<script|\son[a-z]+=/i', preg_replace('/<!--.*?-->/s', '', $data['html']));
            $this->assertNotEmpty(preg_grep("/{$script}\\.js$/", $data['assets']));
            $this->assertStringNotContainsString(self::SECRET, json_encode($data['widgets']));
            if ($method === 'sysCfg') $this->assertSecretOnlyInPasswordInput($data['html'], $main);

            foreach (['modal', 'offcanvas'] as $layout) $this->assertDenied(403, $client, "system/fragment/$method?layout=$layout");
            $this->assertDenied(400, $client, "system/fragment/$method?mode=pick");
        }
        // 딸린 블록은 따로 주지 않는다
        foreach (['sysCfg/sys-cfg-form', 'sysCfg/big-cfg-form', 'sysCode/list-table', 'sysCode/list-form'] as $path) $this->assertDenied(404, $client, "system/fragment/$path");
    }
}
