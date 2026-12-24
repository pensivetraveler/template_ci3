<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 레코드 고르기 칸 field.record-picker (빌더-161, docs/builder/components.md 7-4)
 */
class RecordPickerTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'pickerdemo';

    private static int $board;
    /** 조건(where)에 맞지 않는 게시판 */
    private static int $otherBoard;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::menuId('boards');
        self::menuId('administrators');

        $picker = function (string $field, array $picker, array $more = []): array {
            return array_merge(['field' => $field, 'label' => 'lang:board.board_id', 'type' => 'text', 'subtype' => 'record-picker', 'picker' => $picker], $more);
        };
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'list'],
                'methods' => [
                    'list' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'],
                    'add' => ['category' => 'form', 'type' => 'base', 'mode' => 'create'],
                    'edit' => ['category' => 'form', 'type' => 'base', 'mode' => 'update'],
                    'excel' => ['category' => 'form', 'type' => 'excel'],
                ],
            ],
            'list' => [['field' => 'article_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'subject', 'label' => 'lang:article.subject']],
            'form' => [
                ['field' => 'article_id', 'type' => 'hidden', 'subtype' => 'identifier', 'rules' => 'trim|required_mod[update]'],
                $picker('board_id', ['source' => 'boards/list', 'model' => 'Model_Board', 'text' => 'board_name', 'where' => ['board_cd' => 'BRD001']], ['rules' => 'trim|required']),
                // 모델을 적지 않은 칸
                $picker('parent_id', ['source' => 'administrators/list']),
                ['field' => 'subject', 'label' => 'lang:article.subject', 'rules' => 'trim|required'],
            ],
        ]);
        self::writeDemo('controllers/api/Pickerdemo.php', "<?php\nrequire_once __DIR__.'/Common.php';\nclass Pickerdemo extends Common\n{\n    function __construct()\n    {\n"
            ."        parent::__construct();\n        \$this->load->model('Model_Article', 'Model');\n        \$this->setProperties(\$this->Model);\n        \$this->defaultList = ['open_yn' => 'Y', 'del_yn' => 'N'];\n    }\n}\n");
        self::addDemoMenu(self::CLASS_NAME);

        foreach (['board' => 'BRD001', 'otherBoard' => 'BRD002'] as $name => $code) {
            TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('고르기', '$code', 1)");
            self::$$name = (int)TestDb::conn()->insert_id;
        }
    }

    public static function tearDownAfterClass(): void
    {
        TestDb::exec('DELETE FROM tbl_article WHERE board_id IN ('.self::$board.','.self::$otherBoard.')');
        TestDb::exec('DELETE FROM tbl_board WHERE board_id IN ('.self::$board.','.self::$otherBoard.')');
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function assertRejected(ApiResponse $response, string $field = 'board_id'): void
    {
        $this->assertSame(422, $response->status, $response->body);
        $this->assertContains("{$field}:in_list", $response->errorTypes(), $response->body);
    }

    public function testFormHasButtonOnlyWhenSourceIsAllowed(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', self::CLASS_NAME);
        self::grant('USR002', 'boards', '010000');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('administrators'));
        $body = $this->login($id)->request('GET', '/admin/'.self::CLASS_NAME.'/add')->body;

        $picker = function (string $field) use ($body): array {
            $this->assertSame(1, preg_match('/data-field-id="add-form-'.$field.'" data-picker="([^"]*)">(.*?)<\/span>/s', $body, $m), $field);
            return [json_decode(html_entity_decode($m[1]), true), strpos($m[2], 'data-picker-action="open"') !== false];
        };
        [$board, $hasButton] = $picker('board_id');
        $this->assertTrue($hasButton);
        $this->assertStringEndsWith('/admin/api/boards', $board['api']);
        unset($board['api']);
        $this->assertSame(['source' => 'boards/list', 'text' => 'board_name', 'where' => ['board_cd' => 'BRD001'], 'allowed' => true], $board);
        [$admin, $hasButton] = $picker('parent_id');
        $this->assertFalse($hasButton, '열 수 없는 화면');
        $this->assertSame([false, ''], [$admin['allowed'], $admin['api']]);
        // 저장되는 것은 숨은 입력 하나
        $this->assertSame(1, preg_match_all('/<input[^>]*name="board_id"/', $body));
        $this->assertStringContainsString('<input type="text" id="add-form-board_id-text" readonly', $body);
        $this->assertStringNotContainsString('Model_Board', $body);
    }

    public function testValueIsCheckedWhenSaving(): void
    {
        $sys = $this->systemAdmin();
        $api = '/admin/api/'.self::CLASS_NAME;
        $post = function (array $data) use ($sys, $api) { return $sys->request('POST', $api, $data + ['subject' => '고름']); };

        foreach (['99999999', self::$board.'x', self::$otherBoard, '-1', '1 OR 1=1'] as $value) $this->assertRejected($post(['board_id' => $value]));
        $this->assertSame(422, $post(['board_id' => [self::$board]])->status);
        // 확인할 모델이 없는 칸은 아무 값도 받지 않는다. 빈 값은 된다
        $this->assertRejected($post(['board_id' => self::$board, 'parent_id' => 1]), 'parent_id');

        $response = $post(['board_id' => self::$board, 'parent_id' => '']);
        $this->assertSame(201, $response->status, $response->body);
        $article = (int)TestDb::value('SELECT MAX(article_id) FROM tbl_article WHERE board_id = '.self::$board);
        $this->assertGreaterThan(0, $article);

        $this->assertRejected($sys->request('PATCH', "$api/$article", ['board_id' => self::$otherBoard]));
        $this->assertRejected($sys->request('PUT', "$api/$article", ['article_id' => $article, 'board_id' => 99999999, 'subject' => '고침']));
        $this->assertSame((string)self::$board, (string)TestDb::value("SELECT board_id FROM tbl_article WHERE article_id = $article"));
        // 저장된 값은 조건에서 빠진 뒤에도 그대로 저장된다
        TestDb::exec('UPDATE tbl_article SET board_id = '.self::$otherBoard." WHERE article_id = $article");
        $response = $sys->request('PATCH', "$api/$article", ['board_id' => self::$otherBoard, 'subject' => '고침']);
        $this->assertSame(200, $response->status, $response->body);
    }

    public function testValueIsCheckedInExcelImport(): void
    {
        $send = function (array $row) {
            return $this->systemAdmin()->request('POST', '/admin/api/'.self::CLASS_NAME.'/validateExcel', [['_row' => 2, 'subject' => '글'] + $row], [], ['Content-Type: application/json']);
        };
        $this->assertRejected($send(['board_id' => self::$otherBoard]));
        $response = $send(['board_id' => self::$board]);
        $this->assertSame(200, $response->status, $response->body);
    }
}
