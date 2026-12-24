<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 블록이 어느 메뉴의 권한을 쓰는지 (v4.0 감사)
 */
class BlockMenuTest extends ApiTestCase
{
    use DemoResource;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => false]];
        $fields = [['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'name', 'label' => 'lang:company.company_name']];
        $resource = function (array $methods) use ($fields): array {
            return ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'list'], 'methods' => $methods], 'list' => $fields, 'form' => $fields];
        };
        self::makeDemo('menuchild', $resource(['list' => $list]));
        self::makeDemo('menusplit', $resource([
            'list' => $list,
            'other' => $list,
            'board' => ['category' => 'blank', 'widgets' => [
                ['id' => 'same', 'component' => 'block.list', 'settings' => ['resource' => 'menusplit', 'method' => 'list']],
                ['id' => 'split', 'component' => 'block.list', 'settings' => ['resource' => 'menusplit', 'method' => 'other']],
                ['id' => 'child', 'component' => 'block.list', 'settings' => ['resource' => 'menuchild']],
            ]],
        ]));
        self::makeDemo('menuboard', $resource([
            'list' => $list,
            'board' => ['category' => 'blank', 'widgets' => [['id' => 'only', 'component' => 'block.list', 'settings' => ['resource' => 'menuboard']]]],
        ]));
        self::addDemoMenu('menuboard', 'board');
        self::addDemoMenu('menusplit');
        self::addDemoMenu('menusplit', 'other');
        self::addDemoMenu('menuchild', 'index', true);
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id IN (SELECT menu_id FROM tbl_menu WHERE class IN ('menusplit', 'menuchild', 'menuboard'))");
    }

    private function blocks(ApiClient $client, string $class = 'menusplit'): array
    {
        $response = $client->request('GET', "/admin/$class/board");
        $this->assertSame(200, $response->status);
        preg_match_all('/data-widget="([a-z]+)"/', $response->body, $m);
        return $m[1];
    }

    public function testBlockUsesTheMenuOfItsScreen(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'menusplit');
        $this->assertSame(['same'], $this->blocks($this->login($id)), '자기 메뉴가 따로 있는 같은 class 의 화면, 권한을 보지 않는 상위 메뉴 아래의 메뉴');
        self::grant('USR002', 'menusplit', '111111', 'other');
        $this->assertSame(['same', 'split'], $this->blocks($this->login($id)));
        self::grant('USR002', 'menuchild');
        $this->assertSame(['same', 'split', 'child'], $this->blocks($this->login($id)));
        $this->assertSame(['same', 'split', 'child'], $this->blocks($this->systemAdmin()));
    }

    /** 자기 메뉴가 없는 화면(board)은 그 class 의 볼 수 있는 메뉴로 열린다. 블록은 그 메뉴가 아니라 자기 화면의 메뉴로 본다 */
    public function testScreenOpenedByAnotherMenu(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'menusplit', '111111', 'other');
        $client = $this->login($id);
        $this->assertSame(403, $client->request('GET', '/admin/menusplit/fragment/list')->status);
        $this->assertSame(['split'], $this->blocks($client));
    }

    /** 메뉴 캐시를 쓰지 않으면 메뉴에 menuId 가 없다. 그래도 시스템 관리자 메뉴의 화면은 블록으로도 나가지 않는다 */
    public function testWithoutMenuCache(): void
    {
        $nav = APPPATH.'config/extra/admin/admin_nav_config.php';
        $cache = APPPATH.'cache/menu_done';
        $saved = [$nav => file_get_contents($nav), $cache => file_get_contents($cache)];
        [$id] = self::makeUser('USR002');
        $client = $this->login($id);
        try {
            file_put_contents($nav, $saved[$nav]."\n\$config['admin_nav_menu'][] = ['title' => 'Demo', 'class' => 'menusplit'];\n"
                ."\$config['admin_nav_menu'][] = ['title' => 'Demo', 'class' => 'menusplit', 'method' => 'other', 'isSuper' => true];\n");
            unlink($cache);
            $open = function (ApiClient $client, string $path): ApiResponse { return $client->request('GET', "/admin/menusplit/$path", [], ['CACHING_MENU' => '']); };
            $this->assertSame(403, $open($client, 'fragment/other')->status);
            foreach (['same' => 200, 'split' => 403] as $block => $status) $this->assertSame($status, $open($client, "fragment/board/$block")->status, $block);
            $this->assertSame(200, $open($this->systemAdmin(), 'fragment/board/split')->status);
        } finally {
            foreach ($saved as $file => $content) file_put_contents($file, $content);
        }
    }

    /** 블록의 화면도 기준 화면도 가리키는 메뉴가 없으면 지금 메뉴로 본다 (그 화면을 여는 규칙과 같다) */
    public function testMenuPointsOnlyToThisScreen(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'menuboard', '111111', 'board');
        $client = $this->login($id);
        $this->assertSame(200, $client->request('GET', '/admin/menuboard/fragment/list')->status);
        $this->assertSame(['only'], $this->blocks($client, 'menuboard'));
    }
}
