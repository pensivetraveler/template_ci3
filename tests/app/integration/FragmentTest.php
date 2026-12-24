<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 블록 하나를 JSON 으로 주는 fragment 주소 (빌더-161, docs/builder/components.md 7-2)
 */
class FragmentTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'fragmentdemo';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['companies', 'boards', 'articles'] as $class) self::menuId($class);

        $fields = [
            ['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'],
            ['field' => 'name', 'label' => 'lang:company.company_name'],
        ];
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'];
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'board'],
                'methods' => [
                    'board' => ['category' => 'blank', 'widgets' => [
                        ['id' => 'l1', 'component' => 'block.list', 'settings' => ['resource' => 'articles', 'filter' => 'f1', 'title' => 'lang:Recent Articles']],
                        ['id' => 'f1', 'component' => 'block.filter'],
                        ['id' => 'l2', 'component' => 'block.list', 'settings' => ['resource' => 'companies']],
                        ['id' => 'w1', 'component' => 'block.form', 'settings' => ['resource' => 'categories']],
                        ['id' => 't1', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Pick "company"', 'source' => 'companies/list', 'mode' => 'pick', 'text' => 'company_name', 'reload' => 'l2', 'params' => ['filter' => ['company_cd' => '"><b>']]]],
                        ['id' => 't2', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Admins', 'source' => 'administrators/list']],
                        ['id' => 't3', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Wrong', 'source' => 'companies/list', 'params' => ['filter' => ['company_id' => '{record.x}']]]],
                    ]],
                    'view' => ['category' => 'view', 'type' => 'base', 'widgets' => [
                        ['id' => 't4', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Children', 'source' => 'articles/list', 'params' => ['filter' => ['board_id' => '{key}']]]],
                    ]],
                    'closed' => $list + ['layout' => ['allowed' => ['page', 'fragment']]],
                    'items' => $list,
                    'custom' => $list,
                    'edit' => ['category' => 'form', 'type' => 'base', 'mode' => 'update'],
                    'run' => ['category' => 'action'],
                ],
            ],
            'list' => $fields,
            'form' => $fields,
        ], '    public function custom() { show_error("row check"); }');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function fragment(ApiClient $client, string $path): array
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame(200, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['main', 'title', 'html', 'widgets', 'assets'], array_keys($response->json));
        return $response->json;
    }

    /** 거부: 정한 상태 코드와 문구뿐이고 HTML 도 설정도 없다 */
    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
        $this->assertStringNotContainsString('<', $response->body, $path);
        $this->assertNotEmpty(preg_grep('#^Content-Type: application/json#i', $response->headers));
    }

    private function elementIds(string $html): array
    {
        preg_match_all('/\sid="([^"]*)"/', $html, $m);
        return $m[1];
    }

    public function testListFragmentHasHtmlConfigAndAssets(): void
    {
        $data = $this->fragment($this->systemAdmin(), 'boards/fragment/list?layout=modal&mode=pick&m=1');
        $this->assertSame('list-table--m1', $data['main']);
        $this->assertStringContainsString('class="modal fade builder-frame"', $data['html']);
        $this->assertStringContainsString('data-widget="list-table--m1"', $data['html']);
        $this->assertDoesNotMatchRegularExpression('/<script|<html|\son[a-z]+=/i', $data['html']);

        $config = $data['widgets']['list-table--m1'];
        $this->assertSame('block.list', $config['component']);
        // 고르기만: 등록·행 동작·옆 폼·모달 상세·화면 이동이 없다
        $this->assertSame(['pick'], $config['LIST_ACTIONS']);
        $this->assertSame([], array_filter($config['LIST_BUTTONS']));
        $this->assertArrayNotHasKey('form', $config);
        $this->assertArrayNotHasKey('view', $config);
        $this->assertArrayNotHasKey('STACK', $config);
        $this->assertStringNotContainsString('offcanvas', $data['html']);
        $this->assertSame([], array_filter($config['CONTEXT'], function ($value, $name) { return strpos($name, 'PAGE_') === 0 && $value !== ''; }, ARRAY_FILTER_USE_BOTH));
        // 여는 화면의 common 을 읽지 않는다
        foreach (['API_URI', 'API_PARAMS', 'CURRENT_URI', 'KEY', 'IDENTIFIER'] as $name) $this->assertArrayHasKey($name, $config['CONTEXT']);
        $this->assertStringEndsWith('/api/boards', $config['CONTEXT']['API_URI']);

        $this->assertNotEmpty(preg_grep('/app-page-list\.js$/', $data['assets']));
        foreach ($data['assets'] as $url) $this->assertMatchesRegularExpression('#^'.preg_quote(ApiClient::base(), '#').'/public/assets/[^?]+\.(js|css)$#', $url);
    }

    /** 같은 블록을 여러 번 띄워도, 화면에 이미 있어도 id 가 겹치지 않는다 */
    public function testIdsDoNotCollide(): void
    {
        $client = $this->systemAdmin();
        $page = $client->request('GET', '/admin/boards')->body;
        $ids = [$this->elementIds($page)];
        foreach (['boards/fragment/list', 'boards/fragment/list/list-form', 'boards/fragment/list/list-view'] as $path) {
            foreach ([1, 2] as $m) $ids[] = array_unique($this->elementIds($this->fragment($client, "{$path}?layout=modal&key=1&m={$m}")['html']));
        }
        $all = array_merge(...array_map('array_unique', $ids));
        $this->assertSame([], array_keys(array_filter(array_count_values($all), function ($n) { return $n > 1; })));
    }

    /** 틀 안 목록의 동작마다 버튼과 모달로 쌓을 블록 */
    public function testListModes(): void
    {
        $client = $this->systemAdmin();
        $list = $this->fragment($client, 'boards/fragment/list?layout=modal&m=1')['widgets']['list-table--m1'];
        $this->assertSame(['view'], $list['LIST_ACTIONS'], '틀 안에서는 보기 전용이 기본');
        $this->assertSame(['view' => 'boards/list/list-view'], $list['STACK']);

        $data = $this->fragment($client, 'boards/fragment/list?layout=modal&mode=manage&m=1');
        $list = $data['widgets']['list-table--m1'];
        $this->assertSame(['view', 'edit', 'delete'], $list['LIST_ACTIONS']);
        $this->assertTrue($list['LIST_BUTTONS']['add']);
        $this->assertSame(['view' => 'boards/list/list-view', 'form' => 'boards/list/list-form'], $list['STACK']);
        // 옆 폼(offcanvas)·모달 상세를 모달 안에 겹쳐 그리지 않는다
        $this->assertSame(['list-table--m1'], array_keys($data['widgets']));
        $this->assertStringNotContainsString('offcanvas', $data['html']);

        // 틀이 없으면 화면에 놓은 그대로
        $data = $this->fragment($client, 'boards/fragment/list');
        $this->assertSame(['list-table', 'list-table-side', 'list-table-modal'], array_keys($data['widgets']));
    }

    public function testFormAndViewFragments(): void
    {
        $client = $this->systemAdmin();
        $form = $this->fragment($client, 'boards/fragment/list/list-form?layout=offcanvas&m=1');
        $this->assertStringContainsString('class="offcanvas offcanvas-end builder-frame"', $form['html']);
        $this->assertSame('create', $form['widgets']['list-form--m1']['FORM_MODE']);
        $this->assertStringNotContainsString('history-back', $form['html']);

        $form = $this->fragment($client, 'boards/fragment/list/list-form?layout=modal&key=1&m=1')['widgets']['list-form--m1'];
        $this->assertSame(['update', '1'], [$form['FORM_MODE'], $form['CONTEXT']['KEY']]);

        $view = $this->fragment($client, 'boards/fragment/list/list-view?layout=modal&key[board_id]=3&m=1');
        $this->assertSame('3', $view['widgets']['list-view--m1']['CONTEXT']['KEY']);

        // 수정 화면: 키가 있어야 하고, 화면 주소에 쓸 수 있는 글자만 받는다 (칸의 기본값으로 HTML 에 들어감)
        $this->assertDenied(400, $client, 'fragmentdemo/fragment/edit');
        $this->assertSame('edit-form', $this->fragment($client, 'fragmentdemo/fragment/edit?key=COM001')['main']);
        foreach (['"><i id=x>', "1'", '<b>', "1\n"] as $key) $this->assertDenied(400, $client, 'fragmentdemo/fragment/edit?key='.rawurlencode($key));
        $this->assertDenied(400, $client, 'boards/fragment/list/list-view?layout=modal');
        $this->assertDenied(400, $client, 'boards/fragment/list/list-view?key[user_id]=1');
    }

    public function testWidgetsScreen(): void
    {
        $data = $this->fragment($this->systemAdmin(), 'fragmentdemo/fragment/board/l1?layout=modal&m=4');
        $this->assertSame(['f1--m4', 'l1--m4'], array_keys($data['widgets']), '그 블록과 검색 폼만');
        $this->assertSame('f1--m4', $data['widgets']['l1--m4']['filter']);
        $this->assertStringEndsWith('/api/articles', $data['widgets']['l1--m4']['CONTEXT']['API_URI']);
        $this->assertStringContainsString('data-widget="f1--m4"', $data['html']);
    }

    /** 모달 버튼: 열 수 없는 화면을 가리키면 그리지 않고, 조회 조건은 서버가 채운다 */
    public function testModalTrigger(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        self::grant('USR002', 'companies', '010000');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('administrators'));
        $body = $this->login($id)->request('GET', '/admin/'.self::CLASS_NAME.'/board')->body;
        $this->assertStringContainsString('data-widget="t1" data-filter="{&quot;company_cd&quot;:&quot;\&quot;&gt;&lt;b&gt;&quot;}">Pick &quot;company&quot;</button>', $body);
        $this->assertStringContainsString('"SOURCE":"companies\/list","MODE":"pick","LAYOUT":"modal","TEXT":"company_name","RELOAD":"l2"', $body);
        $this->assertStringNotContainsString('administrators', $body);
        $this->assertStringNotContainsString('data-widget="t3"', $body);

        $body = $this->systemAdmin()->request('GET', '/admin/'.self::CLASS_NAME.'/view/7')->body;
        $this->assertStringContainsString('data-widget="t4" data-filter="{&quot;board_id&quot;:&quot;7&quot;}"', $body);
    }

    /** 서버 설정에 없는 화면·블록은 404, 정해진 값이 아니면 400. 컴포넌트·설정·뷰 이름을 보내도 달라지지 않는다 */
    public function testOnlyConfiguredBlocks(): void
    {
        $client = $this->systemAdmin();
        foreach (['boards/fragment', 'boards/fragment/nothing', 'boards/fragment/fragment', 'boards/fragment/downloader', 'boards/fragment/list/nothing',
            'boards/fragment/..%2Flist', 'fragmentdemo/fragment/board/l1-nothing', 'fragmentdemo/fragment/run', 'common/fragment/index', 'auth/fragment/login'] as $path) {
            $this->assertDenied(404, $client, $path);
        }
        foreach (['layout=page', 'layout=../x', 'layout[]=modal', 'mode=all', 'm=0', 'm=1x', 'm[]=1'] as $query) $this->assertDenied(400, $client, "boards/fragment/list?{$query}");
        $this->assertDenied(400, $client, 'boards/fragment/list/list-form?mode=pick');

        $plain = $client->request('GET', '/admin/boards/fragment/list?m=1')->body;
        $forged = $client->request('GET', '/admin/boards/fragment/list?m=1&component=block.form&config=user&resourceConfig=user&view=../errors&subPage=x&settings[resource]=administrators&widgets[0][component]=block.form')->body;
        $this->assertSame($plain, $forged);
    }

    public function testLayoutMustBeAllowed(): void
    {
        $client = $this->systemAdmin();
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/closed?layout=modal');
        $this->fragment($client, 'fragmentdemo/fragment/closed');
    }

    /** 컨트롤러가 화면 함수를 직접 만든 화면은 그 함수의 검사를 지나지 않으므로 내주지 않는다 */
    public function testScreensWithOwnControllerMethodAreRefused(): void
    {
        $this->assertDenied(404, $this->systemAdmin(), 'fragmentdemo/fragment/custom');
        $this->fragment($this->systemAdmin(), 'fragmentdemo/fragment/items');
    }

    public function testNeedsLogin(): void
    {
        $this->assertDenied(401, new ApiClient(), 'boards/fragment/list');
        // 다른 곳에서 로그인해 토큰이 바뀐 세션
        [$id] = self::makeUser('USR000');
        $old = $this->login($id);
        $this->login($id);
        $this->assertDenied(401, $old, 'boards/fragment/list');
    }

    /** 화면과 같은 기준: 메뉴가 있어야 하고, 그 안의 폼·상세는 mode 권한이 있어야 한다 */
    public function testNeedsMenuPermission(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'companies');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id IN (".self::menuId('boards').','.self::menuId('administrators').')');
        $client = $this->login($id);
        $this->assertDenied(403, $client, 'boards/fragment/list');
        $this->assertDenied(403, $client, 'boards/fragment/list/list-form');
        $this->assertDenied(403, $client, 'administrators/fragment/list?layout=modal&mode=pick');

        $paths = ['목록' => 'list', '등록' => 'list/list-form', '수정' => 'list/list-form?key=1', '상세' => 'list/list-view?key=1'];
        // 6자리: 등록 읽기 수정 삭제 내보내기 가져오기
        foreach (['000000' => ['목록'], '010000' => ['목록', '상세'], '100000' => ['목록', '등록'], '001000' => ['목록', '수정', '상세']] as $auth => $allowed) {
            self::grant('USR002', 'boards', (string)$auth);
            $client = $this->login($id);
            foreach ($paths as $name => $path) {
                if (in_array($name, $allowed, true)) $this->fragment($client, "boards/fragment/{$path}");
                else $this->assertDenied(403, $client, "boards/fragment/{$path}");
            }
        }
        // 권한이 없는 행 동작·등록은 관리 목록에도 없다
        self::grant('USR002', 'boards', '010000');
        $list = $this->fragment($this->login($id), 'boards/fragment/list?mode=manage')['widgets']['list-table'];
        $this->assertSame(['view'], $list['LIST_ACTIONS']);
        $this->assertFalse($list['LIST_BUTTONS']['add']);
        $this->assertSame(['view'], array_keys($list['STACK']));

        // 숨긴 메뉴
        TestDb::exec("UPDATE tbl_menu_auth SET is_show = 0 WHERE menu_id = ".self::menuId('boards')." AND grade_cd = 'USR002'");
        $this->assertDenied(403, $this->login($id), 'boards/fragment/list');
        // 수정 화면은 update 권한
        self::addDemoMenu(self::CLASS_NAME);
        self::grant('USR002', self::CLASS_NAME, '110000');
        $this->assertDenied(403, $this->login($id), 'fragmentdemo/fragment/edit?key=1');
    }

    /** 화면을 볼 수 있어도 다른 리소스의 블록은 그 메뉴의 권한이 있어야 한다 */
    public function testNeedsPermissionOfBlockResource(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        self::grant('USR002', 'articles', '000000');
        self::grant('USR002', 'companies', '010000');
        self::grant('USR002', 'categories', '010000');
        $client = $this->login($id);
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/board/l1');
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/board/l1?layout=modal&mode=pick');
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/board/f1');
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/board/w1');
        $this->fragment($client, 'fragmentdemo/fragment/board/l2');
        $this->assertDenied(403, $client, 'fragmentdemo/fragment/board/l2-side');
        $this->assertDenied(404, $client, 'fragmentdemo/fragment/board/l1-modal?key=1');

        self::grant('USR002', 'companies', '100000');
        $this->assertDenied(403, $this->login($id), 'fragmentdemo/fragment/board/l2');
    }
}
