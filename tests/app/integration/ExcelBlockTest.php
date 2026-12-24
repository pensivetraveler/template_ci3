<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 엑셀 가져오기 블록 block.excel-import (빌더-173, docs/builder/components.md 7-9):
 * 어디에 놓든 그 리소스의 import 권한이 없으면 HTML·설정·샘플 주소가 나가지 않고, API 는 따로 다시 본다
 */
class ExcelBlockTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'exceldemo';
    private const BOARD = 'excelboard';
    private const OTHER = 'excelother';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::menuId('articles');

        $excel = function (string $id, array $settings = []): array {
            return ['id' => $id, 'component' => 'block.excel-import', 'settings' => $settings];
        };
        $page = ['category' => 'page', 'type' => 'page', 'subtype' => 'base'];
        $form = [
            ['field' => 'article_id', 'type' => 'hidden', 'subtype' => 'identifier'],
            ['field' => 'subject', 'label' => 'Subject </script><b>"', 'rules' => 'trim|required_mod[create]'],
            ['field' => 'board_id', 'label' => 'lang:board.board_id', 'rules' => 'trim|required'],
            ['field' => 'content', 'label' => 'lang:article.content', 'type' => 'custom', 'subtype' => 'quill', 'rules' => 'trim'],
        ];
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'];
        self::makeDemo(self::CLASS_NAME, [
            'route' => $page + ['properties' => ['baseMethod' => 'list'], 'methods' => [
                'list' => $list,
                'excel' => ['category' => 'excel'],
                // 같은 리소스의 다른 화면
                'board' => ['category' => 'blank', 'widgets' => [$excel('own1', ['resource' => self::CLASS_NAME])]],
            ]],
            'list' => $form, 'form' => $form,
            // API 는 메뉴를 nav 설정에서 찾는다
            'nav' => ['title' => 'Demo', 'icon' => 'ri-code-box-line'],
        ]);
        self::writeDemo('controllers/api/Exceldemo.php', "<?php\nrequire_once __DIR__.'/Common.php';\nclass Exceldemo extends Common\n{\n    function __construct()\n    {\n"
            ."        parent::__construct();\n        \$this->load->model('Model_Article', 'Model');\n        \$this->setProperties(\$this->Model);\n        \$this->defaultList = ['open_yn' => 'Y', 'del_yn' => 'N'];\n    }\n}\n");

        // 메뉴가 없는 리소스와, 기준 화면도 엑셀도 아닌 메뉴(board)만 있는 리소스
        self::makeDemo(self::OTHER, [
            'route' => $page + ['properties' => ['baseMethod' => 'list'], 'methods' => ['list' => $list, 'excel' => ['category' => 'excel'], 'board' => ['category' => 'blank']]],
            'excel' => [['field' => 'name', 'label' => 'Name', 'required' => true], ['field' => 'memo']],
            'list' => $form,
        ]);
        self::makeDemo(self::BOARD, [
            'route' => $page + ['properties' => ['baseMethod' => 'board'], 'methods' => ['board' => ['category' => 'blank', 'widgets' => [
                $excel('x1', ['resource' => self::CLASS_NAME]),
                $excel('x2', ['resource' => self::OTHER, 'title' => 'lang:<b>Import']),
                // 엑셀 화면이 없는 리소스, 엑셀이 아닌 메서드
                $excel('wrong1', ['resource' => 'articles']),
                $excel('wrong2', ['resource' => self::CLASS_NAME, 'method' => 'list']),
            ]], 'lists' => ['category' => 'blank', 'widgets' => [
                ['id' => 'l1', 'component' => 'block.list', 'settings' => ['resource' => self::OTHER]],
            ]]]],
        ]);
        self::addDemoMenu(self::CLASS_NAME);
        $cache = self::$demoMenuCache;
        self::addDemoMenu(self::BOARD);
        self::$demoMenuCache = $cache;
    }

    public static function tearDownAfterClass(): void
    {
        TestDb::exec("DELETE FROM tbl_article WHERE subject LIKE 'excel173%'");
        foreach ([self::CLASS_NAME, self::OTHER] as $class) @unlink(FCPATH."public/sample/{$class}_upload_sample.xlsx");
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    /** 화면의 [본문(프로파일러·개발 환경의 설정 경고 제외), data-widget 목록, common.WIDGETS] */
    private function open(ApiClient $client, string $path): array
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame(200, $response->status, $path.' '.substr($response->body, 0, 300));
        $body = (string)preg_replace(['/<div id="codeigniter_profiler".*/s', '/<h6[^>]*>Builder config check.*?<\/ul>/s'], '', $response->body);
        preg_match_all('/\sdata-widget="([^"]*)"/', $body, $ids);
        preg_match_all('/common\.WIDGETS = (.*?);(?=common\.|\s*<\/script>)/s', $body, $m);
        return [$body, $ids[1], json_decode((string)end($m[1]), true) ?? []];
    }

    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
    }

    private function assertNoExcel(string $body, string $message): void
    {
        foreach (['data-excel=', 'excel-import', 'EXCEL_HEADERS', '_upload_sample.xlsx', 'BuilderExcelImport.js', 'xlsx.full.min.js'] as $text) $this->assertStringNotContainsString($text, $body, $message);
    }

    /** 이 등급의 권한 6자리(등록·읽기·수정·삭제·내보내기·가져오기). null 이면 권한 행 없음 */
    private function clientWith(?string $auth): ApiClient
    {
        static $id = null;
        if ($id === null) [$id] = self::makeUser('USR002');
        self::grant('USR002', self::BOARD);
        self::grant('USR002', self::CLASS_NAME, $auth ?? '000000');
        if ($auth === null) TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId(self::CLASS_NAME));
        return $this->login($id);
    }

    public function testExcelScreen(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), self::CLASS_NAME.'/excel');
        $this->assertSame([['excel-import'], ['excel-import']], [$ids, array_keys($widgets)]);
        $this->assertSame(['component' => 'block.excel-import', 'EXCEL_HEADERS' => [
            ['field' => 'subject', 'required' => true, 'label' => 'Subject </script><b>"'],
            ['field' => 'board_id', 'required' => true, 'label' => $widgets['excel-import']['EXCEL_HEADERS'][1]['label']],
            ['field' => 'content', 'required' => false, 'label' => $widgets['excel-import']['EXCEL_HEADERS'][2]['label']],
        ]], $widgets['excel-import']);

        // 라벨은 표에서도 설정 스크립트에서도 태그가 되지 않는다
        $this->assertStringContainsString('<span>Subject &lt;/script&gt;&lt;b&gt;&quot;</span>', $body);
        $this->assertStringNotContainsString('Subject </script>', $body);
        $this->assertStringNotContainsString('excelHeaders', $body);
        $this->assertStringContainsString('href="/public/sample/exceldemo_upload_sample.xlsx"', $body);
        $this->assertFileExists(FCPATH.'public/sample/exceldemo_upload_sample.xlsx');
        foreach (['class/BuilderExcelImport.js', 'xlsx.full.min.js'] as $file) $this->assertSame(1, substr_count($body, $file), $file);
        // 요소 id 는 블록 id 로 시작한다
        foreach (['excel-import-form', 'excel-import-file'] as $id) $this->assertSame(1, substr_count($body, " id=\"$id\""), $id);
    }

    public function testBlocksOnAnotherScreen(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), self::BOARD.'/board');
        $this->assertSame([['x1', 'x2'], ['x1', 'x2']], [$ids, array_keys($widgets)]);
        $this->assertSame(['subject', 'board_id', 'content'], array_column($widgets['x1']['EXCEL_HEADERS'], 'field'));
        $this->assertSame([['field' => 'name', 'label' => 'Name', 'required' => true], ['field' => 'memo', 'required' => false, 'label' => 'memo']], $widgets['x2']['EXCEL_HEADERS']);
        $this->assertStringEndsWith('/admin/api/exceldemo', $widgets['x1']['CONTEXT']['API_URI']);
        $this->assertStringEndsWith('/admin/api/excelother', $widgets['x2']['CONTEXT']['API_URI']);
        $this->assertStringContainsString('<h5 class="mb-0">&lt;b&gt;Import</h5>', $body);
        foreach (['x1-form', 'x1-file', 'x2-form', 'x2-file'] as $id) $this->assertSame(1, substr_count($body, " id=\"$id\""), $id);
        $this->assertSame(1, substr_count($body, 'class/BuilderExcelImport.js'));
    }

    /** import 자리가 꺼져 있으면 나머지를 모두 가져도 화면·블록·fragment 어디로도 나가지 않는다 */
    public function testImportPermission(): void
    {
        foreach ([null, '000000', '111110'] as $auth) {
            $client = $this->clientWith($auth);
            $name = json_encode($auth);
            $this->assertNoExcel($client->request('GET', '/admin/'.self::CLASS_NAME.'/excel')->body, "화면 $name");
            [$body, $ids, $widgets] = $this->open($client, self::BOARD.'/board');
            // x2 는 메뉴 없는 리소스라 관리자 등급에게 보인다 (다른 블록과 같은 기준)
            $this->assertNotContains('x1', $ids, $name);
            $this->assertArrayNotHasKey('x1', $widgets, $name);
            $this->assertStringNotContainsString('exceldemo_upload_sample', $body, $name);
            if ($auth !== null) $this->assertNoExcel($this->open($client, self::CLASS_NAME.'/board')[0], "같은 리소스의 다른 화면 $name");

            $this->assertDenied(403, $client, self::CLASS_NAME.'/fragment/excel');
            $this->assertDenied(403, $client, self::BOARD.'/fragment/board/x1');
            foreach (['validateExcel', 'uploadExcel'] as $path) {
                $response = $client->request('POST', '/admin/api/'.self::CLASS_NAME."/$path", [['_row' => 2, 'subject' => 'excel173 no', 'board_id' => 1]], [], ['Content-Type: application/json']);
                $this->assertSame(403, $response->status, "$path $name");
            }
            $this->assertSame(403, $client->request('PATCH', '/admin/api/'.self::CLASS_NAME.'/deleteExcelFile')->status, $name);
        }
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_article WHERE subject = 'excel173 no'"));

        $client = $this->clientWith('000001');
        $this->assertSame(['excel-import'], $this->open($client, self::CLASS_NAME.'/excel')[1]);
        $this->assertContains('x1', $this->open($client, self::BOARD.'/board')[1]);
        $this->assertSame(['own1'], $this->open($client, self::CLASS_NAME.'/board')[1]);
        $this->assertSame(200, $client->request('GET', '/admin/'.self::BOARD.'/fragment/board/x1')->status);
    }

    /** 엑셀 화면을 가리키는 메뉴가 따로 있으면 그 메뉴로, 다른 화면의 메뉴만 있으면 시스템 관리자에게만 */
    public function testOtherMenusDoNotLendTheirPermission(): void
    {
        $client = $this->clientWith('111111');
        $file = APPPATH.'cache/menu_done';
        $saved = file_get_contents($file);
        $with = function (string $class, string $method) use ($file, $saved): void {
            $cache = unserialize($saved);
            // 이 등급에 권한 행이 없는 메뉴
            $cache['data'][] = array_merge($cache['data'][0], ['menuId' => 99173, 'title' => 'Demo', 'class' => $class, 'method' => $method, 'isAuth' => 1, 'isSubMenu' => 0, 'subMenu' => []]);
            file_put_contents($file, serialize($cache));
        };
        try {
            $this->assertSame(['x1', 'x2'], $this->open($client, self::BOARD.'/board')[1]);
            $this->assertContains('l1', $this->open($client, self::BOARD.'/lists')[1]);
            $with(self::OTHER, 'board');
            $this->assertSame([], $this->open($client, self::BOARD.'/lists')[1], '목록 블록도 같은 기준');
            $this->assertContains('l1', $this->open($this->systemAdmin(), self::BOARD.'/lists')[1]);
            $this->assertSame(['x1'], $this->open($client, self::BOARD.'/board')[1]);
            $with(self::CLASS_NAME, 'excel');
            $this->assertSame(['x2'], $this->open($client, self::BOARD.'/board')[1]);
            $this->assertNoExcel($this->open($client, self::CLASS_NAME.'/board')[0], '같은 리소스의 다른 화면');
            $this->assertDenied(403, $client, self::CLASS_NAME.'/fragment/excel');
        } finally {
            file_put_contents($file, $saved);
        }
    }

    public function testFragment(): void
    {
        $client = $this->systemAdmin();
        $response = $client->request('GET', '/admin/'.self::CLASS_NAME.'/fragment/excel?m=1');
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        $data = $response->json;
        $this->assertSame(['excel-import--m1', ['excel-import--m1']], [$data['main'], array_keys($data['widgets'])]);
        $this->assertStringEndsWith('/admin/api/exceldemo', $data['widgets']['excel-import--m1']['CONTEXT']['API_URI']);
        $this->assertStringContainsString('id="excel-import--m1-file"', $data['html']);
        $this->assertDoesNotMatchRegularExpression('/<script|\son[a-z]+=/i', $data['html']);
        $this->assertNotEmpty(preg_grep('/BuilderExcelImport\.js$/', $data['assets']));

        // 요청으로 리소스·API 를 고를 수 없다
        $forged = $client->request('GET', '/admin/'.self::CLASS_NAME.'/fragment/excel?m=1&resource=users&api=users&settings[resource]=users&settings[api]=users')->body;
        $this->assertSame($response->body, $forged);
        $this->assertDenied(403, $client, self::CLASS_NAME.'/fragment/excel?layout=modal');
        $this->assertDenied(404, $client, 'articles/fragment/excel');
        $this->assertDenied(401, new ApiClient(), self::CLASS_NAME.'/fragment/excel');
    }

    /** 화면이 보내는 모양 그대로: 검증 오류의 행·필드, 저장 때의 HTML 정화, 샘플 지우기 */
    public function testApi(): void
    {
        $client = $this->systemAdmin();
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('엑셀', 'BRD001', 1)");
        $board = (int)TestDb::conn()->insert_id;
        $send = function (string $path, array $row) use ($client): ApiResponse {
            return $client->request('POST', '/admin/api/'.self::CLASS_NAME."/$path", [$row + ['_row' => 7]], [], ['Content-Type: application/json']);
        };
        try {
            $response = $send('validateExcel', ['subject' => '', 'board_id' => $board]);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertSame([['subject', 7]], array_map(function ($error) { return [$error['param'], $error['value']]; }, $response->json['errors']));

            $response = $send('uploadExcel', ['subject' => 'excel173 <b>', 'board_id' => $board, 'content' => '<p>글</p><img src=x onerror=alert(173)>']);
            $this->assertSame(201, $response->status, $response->body);
            $row = TestDb::row("SELECT subject, content FROM tbl_article WHERE board_id = $board");
            $this->assertStringContainsString('<p>글</p>', $row['content']);
            $this->assertStringNotContainsString('onerror', $row['content']);
        } finally {
            TestDb::exec("DELETE FROM tbl_article WHERE board_id = $board");
            TestDb::exec("DELETE FROM tbl_board WHERE board_id = $board");
        }

        $this->open($client, self::CLASS_NAME.'/excel');
        $this->assertSame(200, $client->request('PATCH', '/admin/api/'.self::CLASS_NAME.'/deleteExcelFile')->status);
        clearstatcache();
        $this->assertFileDoesNotExist(FCPATH.'public/sample/exceldemo_upload_sample.xlsx');
    }
}
