<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 메서드 설정 widgets 로 여러 블록을 놓은 화면 (빌더-158, docs/builder/components.md 7장)
 */
class WidgetScreenTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'widgetdemo';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['articles', 'companies', 'categories'] as $class) self::menuId($class);

        $list = function (string $id, array $settings, array $more = []): array {
            return $more + ['id' => $id, 'component' => 'block.list', 'settings' => $settings];
        };
        $form = function (string $id, array $settings, string $component = 'block.form'): array {
            return ['id' => $id, 'component' => $component, 'settings' => $settings];
        };
        $blank = function (array $widgets): array {
            return ['category' => 'blank', 'widgets' => $widgets];
        };
        // 대시보드 설정에서 게시글 리소스만 없는 것으로 바꾼다
        $config = [];
        include APPPATH.'config/extra/admin/admin_route_config.php';
        $gone = json_decode(str_replace('"articles"', '"gonearticles"', json_encode($config['route_config']['dashboard']['methods']['view']['widgets'])), true);
        $stat = function (string $id, array $settings): array { return ['id' => $id, 'component' => 'block.stat', 'settings' => $settings]; };
        $own = [
            ['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'],
            ['field' => 'name', 'label' => 'lang:company.company_name'],
        ];
        $resource = [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'board'],
                'methods' => [
                    // 같은 종류 블록이 둘씩, id 없는 블록 하나
                    'board' => $blank([
                        $list('l1', ['resource' => 'articles', 'filter' => 'f1', 'limit' => 5], ['colspan' => 8]),
                        ['id' => 'f1', 'component' => 'block.filter', 'colspan' => 4],
                        $list('l2', ['resource' => 'companies', 'title' => 'lang:Recent Companies']),
                        $form('w1', ['resource' => 'categories']),
                        $form('w2', ['resource' => 'categories', 'key' => 1]),
                        $form('v1', ['resource' => 'articles', 'key' => 1], 'block.view'),
                        ['component' => 'block.list', 'settings' => ['resource' => 'companies', 'formExist' => false, 'buttons' => false, 'actions' => false]],
                    ]),
                    // 제목을 적은 검색 폼·상세, 정의에 없는 설정
                    'titled' => $blank([
                        $list('l1', ['resource' => 'articles', 'filter' => 'f1']),
                        ['id' => 'f1', 'component' => 'block.filter', 'settings' => ['title' => 'Filter <b>title</b>']],
                        $form('v1', ['resource' => 'articles', 'key' => 1, 'title' => 'View <b>title</b>'], 'block.view'),
                        $form('w1', ['resource' => 'categories', 'formStyle' => 'side', 'formConfig' => 'companies']),
                    ]),
                    // 틀린 설정: 겹치는 id, 모르는 블록, 리소스 없음, 옆 폼 이름과 겹침
                    'broken' => $blank([
                        $list('l1', ['resource' => 'companies']),
                        $list('l1', ['resource' => 'articles']),
                        $list('l1-side', ['resource' => 'articles']),
                        ['id' => 'x1', 'component' => 'block.nothing', 'settings' => ['resource' => 'articles']],
                        $list('x2', []),
                        $list('x3', ['resource' => 'nothing']),
                    ]),
                    // 자기 리소스 블록과 다른 리소스 블록
                    'items' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'actions' => ['edit' => false, 'delete' => true], 'buttons' => ['add' => false, 'excel' => false],
                        'widgets' => [$list('own', []), $list('other', ['resource' => 'companies'])]],
                    // 화면이 연 레코드를 고치는 폼과 다른 리소스의 등록 폼
                    'edit' => ['category' => 'form', 'type' => 'base', 'mode' => 'update', 'widgets' => [$form('own', []), $form('other', ['resource' => 'categories'])]],
                    'gone' => $blank($gone),
                    'stats' => $blank([$stat('s1', ['resource' => 'articles']), $stat('s2', ['resource' => 'userApprovals']), $stat('s3', ['resource' => self::CLASS_NAME, 'method' => 'items'])]),
                    'tabbed' => $blank([
                        $form('t1', ['resource' => self::CLASS_NAME], 'block.tabs'),
                        $form('t2', ['resource' => self::CLASS_NAME, 'key' => 2], 'block.tabs'),
                    ]),
                ],
            ],
            'list' => $own,
            'form' => array_merge($own, [['field' => 'memo', 'label' => 'lang:company.company_name', 'tab' => 'more']]),
            'tabs' => ['main' => ['label' => 'Main'], 'more' => ['label' => 'More']],
        ];

        self::makeDemo(self::CLASS_NAME, $resource);
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    /** 화면을 열어 [본문, XPath, common.WIDGETS] */
    private function open(ApiClient $client, string $path): array
    {
        $response = $client->request('GET', $path);
        $this->assertSame(200, $response->status, $path.' '.substr($response->body, 0, 300));
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->body);
        return [$response->body, new DOMXPath($dom), $this->jsVar($response->body, 'WIDGETS') ?? []];
    }

    /** 마지막에 넣은 common.{이름} 값 (JSON) */
    private function jsVar(string $body, string $name)
    {
        if (!preg_match_all('/common\.'.$name.' = (.*?);(?=common\.|\s*<\/script>)/s', $body, $m)) return null;
        return json_decode(end($m[1]), true);
    }

    private function widgetsIn(DOMXPath $xpath): array
    {
        $ids = [];
        foreach ($xpath->query('//*[@data-widget]') as $node) $ids[] = $node->getAttribute('data-widget');
        sort($ids);
        return $ids;
    }

    private function sortedKeys(array $data): array
    {
        $keys = array_map('strval', array_keys($data));
        sort($keys);
        return $keys;
    }

    public function testSeveralBlocksOnOneScreen(): void
    {
        [$body, $xpath, $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/board');

        $expected = ['f1', 'l1', 'l2', 'l2-side', 'list-7', 'v1', 'w1', 'w2'];
        $this->assertSame($expected, $this->widgetsIn($xpath));
        $this->assertSame($expected, $this->sortedKeys($widgets), '요소마다 설정이 있다');

        $count = [];
        foreach ($xpath->query('//*[@id][not(ancestor-or-self::*[@id="profilerModal" or @id="errorModal" or @id="codeigniter_profiler"])]') as $node) {
            $id = $node->getAttribute('id');
            $count[$id] = ($count[$id] ?? 0) + 1;
        }
        $this->assertSame([], array_keys(array_filter($count, function ($n) { return $n > 1; })), '겹치는 요소 id');

        // 칸 배치: colspan 을 적은 것과 기본 12
        $this->assertSame(1, $xpath->query('//div[contains(@class,"col-md-8")]//*[@data-widget="l1"]')->length);
        $this->assertSame(1, $xpath->query('//div[contains(@class,"col-md-12")]//*[@data-widget="l2"]')->length);
        // 같은 스크립트를 블록 수만큼 싣지 않는다
        $this->assertSame(1, substr_count($body, 'js/app-page-list.js'));
        $this->assertSame(1, substr_count($body, 'common.WIDGETS = '), '블록 설정은 한 번만 내보낸다');

        // 블록마다 자기 리소스의 값
        $this->assertStringEndsWith('/articles', $widgets['l1']['CONTEXT']['API_URI']);
        $this->assertSame(['article_id'], $widgets['l1']['CONTEXT']['IDENTIFIER']);
        $this->assertStringEndsWith('/admin/articles/view', $widgets['l1']['CONTEXT']['PAGE_VIEW_URI']);
        $this->assertStringEndsWith('/companies', $widgets['l2']['CONTEXT']['API_URI']);
        $this->assertSame(['company_id'], $widgets['l2']['CONTEXT']['IDENTIFIER']);
        $this->assertSame('l2', $widgets['l2-side']['owner']);
        $this->assertSame('l2-side', $widgets['l2']['form']);

        // 검색 폼은 자기를 가리키는 목록의 리소스를 쓴다
        $this->assertSame('f1', $widgets['l1']['filter']);
        $this->assertStringEndsWith('/articles', $widgets['f1']['CONTEXT']['API_URI']);
        $this->assertSame(5, $widgets['l1']['LIST_LIMIT']);
        $this->assertArrayNotHasKey('filter', $widgets['l2']);

        // 레코드 키가 있으면 수정, 없으면 등록
        $this->assertSame(['create', 'update'], [$widgets['w1']['FORM_MODE'], $widgets['w2']['FORM_MODE']]);
        $this->assertSame(1, $widgets['w2']['CONTEXT']['KEY']);
        // settings 로 끈 버튼·행 동작
        $this->assertSame([], $widgets['list-7']['LIST_ACTIONS']);
        $this->assertFalse($widgets['list-7']['LIST_BUTTONS']['add']);
        $this->assertArrayNotHasKey('form', $widgets['list-7']);
    }

    public function testOwnBlockUsesScreenSettings(): void
    {
        [$body, $xpath, $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/items');
        $this->assertSame(['other', 'other-side', 'own'], $this->widgetsIn($xpath));
        // 화면 설정의 actions·buttons 는 자기 리소스 블록에만 넘어간다
        $this->assertSame(['delete'], $widgets['own']['LIST_ACTIONS']);
        $this->assertFalse($widgets['own']['LIST_BUTTONS']['add']);
        $this->assertTrue($widgets['other']['LIST_BUTTONS']['add']);
        // 자기 리소스의 API 주소·키는 화면 값을 그대로 쓴다
        $this->assertArrayNotHasKey('API_URI', $widgets['own']['CONTEXT']);
        $this->assertSame(['demo_id'], $this->jsVar($body, 'IDENTIFIER'));

        [, , $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/edit/3');
        $this->assertSame(['update', 'create'], [$widgets['own']['FORM_MODE'], $widgets['other']['FORM_MODE']]);
        $this->assertArrayNotHasKey('KEY', $widgets['own']['CONTEXT']);
        $this->assertSame('', $widgets['other']['CONTEXT']['KEY']);
    }

    /** 탭 폼이 둘이어도 탭 id 가 겹치지 않는다 */
    public function testTabForms(): void
    {
        [, $xpath, $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/tabbed');
        $this->assertSame(['t1', 't2'], $this->widgetsIn($xpath));
        $this->assertSame(['block.tabs', 'create', 'block.tabs', 'update'], [$widgets['t1']['component'], $widgets['t1']['FORM_MODE'], $widgets['t2']['component'], $widgets['t2']['FORM_MODE']]);
        foreach (['t1', 't2'] as $id) {
            foreach (['main', 'more'] as $tab) $this->assertSame(1, $xpath->query("//*[@id='{$id}-tab-{$tab}']")->length, "$id $tab");
        }
        $this->assertSame(0, $xpath->query('//*[starts-with(@id,"form-tab-")]')->length);
    }

    public function testTitlesAndUnknownSettings(): void
    {
        [$body, , $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/titled');
        foreach (['Filter', 'View'] as $name) $this->assertStringContainsString("$name &lt;b&gt;title&lt;/b&gt;", $body);
        [, , $board] = $this->open($this->systemAdmin(), '/admin/widgetdemo/board');
        $this->assertSame($board['w1']['FORM_DATA'], $widgets['w1']['FORM_DATA'], '정의에 없는 formConfig 는 쓰지 않는다');
    }

    public function testBrokenWidgetsAreSkipped(): void
    {
        [, $xpath, $widgets] = $this->open($this->systemAdmin(), '/admin/widgetdemo/broken');
        $this->assertSame(['l1', 'l1-side'], $this->widgetsIn($xpath));
        $this->assertSame(['l1', 'l1-side'], $this->sortedKeys($widgets));
        $this->assertStringEndsWith('/companies', $widgets['l1']['CONTEXT']['API_URI'], '먼저 적은 것이 남는다');
        $this->assertSame('block.form', $widgets['l1-side']['component']);
    }

    /** 다른 리소스의 블록은 그 메뉴의 권한으로: 목록·상세 read, 폼 create|update. 없으면 HTML 도 설정도 없다 */
    public function testBlocksNeedPermissionOfTheirResource(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        $cases = [
            // 6자리: 등록 읽기 수정 삭제 내보내기 가져오기
            '읽기만' => ['010000', ['f1', 'l1', 'l2', 'list-7', 'v1']],
            '등록만' => ['100000', ['w1']],
            '수정만' => ['001000', ['w2']],
            '모두 없음' => ['000000', []],
        ];
        foreach ($cases as $name => [$auth, $expected]) {
            foreach (['articles', 'companies', 'categories'] as $class) self::grant('USR002', $class, $auth);
            [$body, $xpath, $widgets] = $this->open($this->login($id), '/admin/widgetdemo/board');
            $this->assertSame($expected, $this->widgetsIn($xpath), $name);
            $this->assertSame($expected, $this->sortedKeys($widgets), "$name: 설정도 없다");
            if (!in_array('l1', $expected, true)) $this->assertDoesNotMatchRegularExpression('~"field":"article_id"|api\\\\?/articles~', $this->bodyWithoutProfiler($body), $name);
        }

        // 메뉴를 숨긴 리소스
        $menuId = self::menuId('articles');
        foreach (['articles', 'companies', 'categories'] as $class) self::grant('USR002', $class, '111111');
        TestDb::exec("UPDATE tbl_menu_auth SET is_show = 0 WHERE menu_id = $menuId AND grade_cd = 'USR002'");
        [, $xpath, $widgets] = $this->open($this->login($id), '/admin/widgetdemo/board');
        $this->assertSame(['l2', 'l2-side', 'list-7', 'w1', 'w2'], $this->widgetsIn($xpath));
        $this->assertSame(['l2', 'l2-side', 'list-7', 'w1', 'w2'], $this->sortedKeys($widgets));
    }

    /** 개발 모드의 프로파일러는 쿼리를 보여 주므로 뺀다 */
    private function bodyWithoutProfiler(string $body): string
    {
        return (string)preg_replace('/<div id="codeigniter_profiler".*/s', '', $body);
    }

    public function testDashboardShowsOnlyPermittedLists(): void
    {
        [, $xpath, $widgets] = $this->open($this->systemAdmin(), '/admin/dashboard');
        $this->assertCount(7, $this->widgetsIn($xpath));
        $this->assertSame($this->widgetsIn($xpath), $this->sortedKeys($widgets));

        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'articles', '010000');
        self::grant('USR002', 'companies', '000000');
        self::grant('USR002', 'administrators', '000000');
        [, $xpath, $widgets] = $this->open($this->login($id), '/admin/dashboard');
        $this->assertSame(['a2h7j4s', 'n5d8v1x', 'q4w7c2h', 'r4m8t2q'], $this->widgetsIn($xpath));
        foreach ($widgets as $widget) $this->assertStringEndsWith('/articles', $widget['CONTEXT']['API_URI']);
        $this->assertSame(0, $xpath->query('//*[@data-widgets-empty]')->length);

        // 남는 것이 없으면 안내
        self::grant('USR002', 'articles', '000000');
        [, $xpath, $widgets] = $this->open($this->login($id), '/admin/dashboard');
        $this->assertSame([[], []], [$this->widgetsIn($xpath), $widgets]);
        $this->assertSame(1, $xpath->query('//*[@data-widgets-empty]')->length);
    }

    /** 파생 프로젝트가 게시글을 뺀 대시보드: 그 블록만 빠진다. 대시보드가 쓰는 데이터 주소는 모두 답한다 */
    public function testDashboardWithoutResourceAndItsData(): void
    {
        $client = $this->systemAdmin();
        [, $xpath, $widgets] = $this->open($client, '/admin/widgetdemo/gone');
        $this->assertSame(['b6y3g9e', 'c9w3k6p', 'u8z1f5k'], $this->widgetsIn($xpath));
        $this->assertSame(['b6y3g9e', 'c9w3k6p', 'u8z1f5k'], $this->sortedKeys($widgets));

        [, , $widgets] = $this->open($client, '/admin/dashboard');
        $count = 0;
        foreach ($widgets as $id => $widget) {
            if (!isset($widget['SOURCE'])) continue;
            $response = $client->request('GET', parse_url($widget['DATA_URI'], PHP_URL_PATH).'?source='.$widget['SOURCE']);
            $this->assertSame(200, $response->status, "$id {$response->body}");
            $count++;
        }
        $this->assertSame(5, $count);
        $value = $client->request('GET', '/admin/api/companies/widgetData?source=dashboard/view/b6y3g9e')->json['data'][0]['value'];
        $this->assertSame((int)TestDb::value("SELECT COUNT(*) FROM tbl_company WHERE del_yn = 'N'"), $value);
    }

    /** 통계 카드의 링크는 그 목록 화면을 열 수 있을 때만 */
    public function testStatLinksOnlyToScreensTheUserMayOpen(): void
    {
        $links = function (ApiClient $client): array {
            [, $xpath] = $this->open($client, '/admin/widgetdemo/stats');
            $found = [];
            foreach ($xpath->query('//*[@data-widget]') as $node) {
                $link = $xpath->query('.//a', $node)->item(0);
                $found[$node->getAttribute('data-widget')] = $link ? parse_url($link->getAttribute('href'), PHP_URL_PATH) : '';
            }
            ksort($found);
            return $found;
        };
        $this->assertSame(['s1' => '/admin/articles', 's2' => '/admin/userApprovals', 's3' => '/admin/widgetdemo/items'], $links($this->systemAdmin()));

        self::addDemoMenu(self::CLASS_NAME);
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        self::grant('USR002', 'articles', '010000');
        // userApprovals 는 메뉴가 없다: 블록은 관리자 등급에 보이지만 화면을 여는 기준을 알 수 없다
        $client = $this->login($id);
        $this->assertSame(['s1' => '/admin/articles', 's2' => '', 's3' => '/admin/widgetdemo/items'], $links($client));
        $this->assertSame(200, $client->request('GET', '/admin/articles')->status);

        // 읽을 수 없으면 카드가 없다
        self::grant('USR002', 'articles', '100000');
        $this->assertArrayNotHasKey('s1', $links($this->login($id)));
    }

    /** widgets 를 적지 않은 화면은 id 도 설정 키도 전과 같다 (id 는 WidgetIdTest) */
    public function testPresetScreensKeepTheirConfig(): void
    {
        $list = ['LIST_ACTIONS', 'LIST_BUTTONS', 'LIST_CHEKBOX', 'LIST_COLUMNS', 'LIST_EXPORTS', 'LIST_OPTIONS', 'LIST_PAGING', 'LIST_PLUGIN', 'component', 'filter'];
        $form = ['FORM_DATA', 'FORM_REGEXP', 'FORM_TYPE', 'component'];
        $view = ['VIEW_CHECK_OWNER', 'VIEW_COLUMNS', 'VIEW_TYPE', 'component'];
        $screens = [
            '/admin/companies' => ['list-filter' => ['FILTER_COLUMNS', 'component'], 'list-form' => ['FORM_DATA', 'FORM_REGEXP', 'FORM_STYLE', 'FORM_TYPE', 'component'], 'list-table' => array_merge($list, ['form'])],
            '/admin/articles/add' => ['add-form' => $form],
            '/admin/articles/edit/1' => ['edit-form' => $form],
            '/admin/articles/view/1' => ['view-detail' => array_merge(['READ_API_URI'], array_slice($view, 0, 2), ['VIEW_HTML'], array_slice($view, 2)), 'view-detail-comments' => ['COMMENT_API_URI', 'COMMENT_FIELD', 'component', 'owner']],
        ];
        $client = $this->systemAdmin();
        foreach ($screens as $path => $expected) {
            [$body, , $widgets] = $this->open($client, $path);
            $actual = array_map([$this, 'sortedKeys'], $widgets);
            ksort($actual);
            $this->assertSame($expected, $actual, $path);
            $this->assertStringNotContainsString('app-page-widgets.js', $body);
        }
    }
}
