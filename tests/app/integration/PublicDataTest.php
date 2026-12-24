<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 공개 데이터(public 섹션 + Public_reader): 적지 않은 칸과 닫힌 행은 어떤 요청으로도 나오지 않는다
 * (빌더-197, docs/builder/v5-web-pages.md 2-5)
 */
class PublicDataTest extends ApiTestCase
{
    use DemoResource;

    private const BOARD = 7301;
    private const FIELDS = ['article_id', 'subject', 'created_dt', 'thumbnail'];

    /** @var array [이름 => article_id] */
    private static array $ids = [];
    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $screen = ['category' => 'blank', 'access' => 'public'];
        $public = [
            // 조인·훅으로 칸과 행을 더하는 모델 (아래)
            'model' => 'Model_Pubdemo',
            'where' => ['open_yn' => 'Y', 'board_id' => [self::BOARD]],
            'fields' => self::FIELDS,
            'sort' => ['created_dt' => 'desc', 'title' => ['subject' => 'asc']],
            'search' => ['subject'],
            'limit' => 3,
        ];
        self::makeDemo('pubitem', [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $screen, 'all' => $screen, 'record' => $screen]],
            'public' => $public,
        ], '    private function reader() { $this->load->library("public_reader", null, "publicReader"); return $this->publicReader; }
    private function show($data) { $this->output->set_content_type("application/json")->set_output(json_encode($data)); }
    public function index() { $this->show($this->reader()->getList((string)($this->input->get("resource") ?? "pubitem"), $this->input->get() ?: [])); }
    // 화면이 줄이는 줄 수, 앞에서 쓰다 남은 쿼리 빌더 상태
    public function all($limit = 0) { $this->db->select("content, created_id")->or_where("1 = 1", null, false); $this->show($this->reader()->getList("pubitem", [], (int)$limit)); }
    public function record($key = null) { $this->show($this->reader()->getRecord("pubitem", $this->input->get("key") ?? $key)); }', 'web');

        self::writeDemo('models/Model_Pubdemo.php', '<?php
require_once __DIR__."/Model_Article.php";
class Model_Pubdemo extends Model_Article
{
    public bool $useDelYnAsBase = false;
    function getList($select = [], $dto = [], $filter = []) { $dto["join"][] = ["select" => "*", "table" => "user", "matches" => ["user_id" => "created_id"]]; return parent::getList([], [], []); }
    function getData($select = [], $dto = []) { return parent::getData([], []); }
    public function where($table, $data) {}
    public function select($table, $data) { $this->db->select("*"); }
}
');
        // 분할형, 그리고 닫혀 있어야 하는 것들
        $config = [
            'public_pubsplit_config' => $public,
            'public_pubclosed1_config' => ['fields' => ['subject', 'content', 'nothing'], 'search' => [], 'sort' => []] + $public,
            'public_pubclosed2_config' => ['search' => ['content']] + $public,
            'public_pubclosed3_config' => ['model' => 'Model_User', 'where' => [], 'fields' => ['name', 'email'], 'search' => [], 'sort' => []] + $public,
            'public_pubclosed4_config' => ['where' => ['open_yn' => false]] + $public,
            'public_pubclosed5_config' => ['where' => ['nothing' => 'Y']] + $public,
            // 글자 칸을 숫자 0 과 견주면 모든 행이 맞는다
            'public_pubzero_config' => ['where' => ['subject' => 0]] + $public,
            // use_yn 칸은 있지만 isUseYn 을 켜지 않은 모델
            'public_pubcode_config' => ['model' => 'Model_Sys_Code', 'where' => ['big_cd' => 'BRD'], 'fields' => ['cmb_cd', 'cd_name']],
        ];
        $code = "<?php\n";
        foreach ($config as $name => $section) $code .= "\$config['{$name}'] = ".var_export($section, true).";\n";
        self::writeDemo('config/extra/web/web_public_config.php', $code);

        foreach (['open' => 'public/uploads/demo/open.png', 'private' => 'application/uploads/demo/2026/secret.png', 'oldprivate' => 'http://old.example/application/uploads/demo/2026/secret.png'] as $name => $link) {
            TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, created_id) VALUES ('x', 'image/png', '$link', 'x', 'x', 'x', 'x', 'x', '.png', 1, 1)");
            self::$files[$name] = (int)TestDb::conn()->insert_id;
        }
        $rows = [
            // 제목, 공개, 삭제, 게시판, 날짜, 파일
            'a' => ['가 100%_할인!', 'Y', 'N', self::BOARD, '2001-01-01', self::$files['open']],
            'b' => ['나 글', 'Y', 'N', self::BOARD, '2001-01-02', self::$files['private']],
            'c' => ['다 글', 'Y', 'N', self::BOARD, '2001-01-02', self::$files['oldprivate']],
            'd' => ['라 글', 'Y', 'N', self::BOARD, '2001-01-02', null],
            'closed' => ['닫힌글', 'N', 'N', self::BOARD, '2001-01-05', null],
            'deleted' => ['지운글', 'Y', 'Y', self::BOARD, '2001-01-05', null],
            'other' => ['남의게시판', 'Y', 'N', self::BOARD + 1, '2001-01-05', null],
        ];
        foreach ($rows as $name => [$subject, $open, $deleted, $board, $date, $file]) {
            TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_dt, thumbnail, created_id) VALUES ($board, '".TestDb::esc($subject)."', 'hidden-content', '$open', '$deleted', '$date', ".($file ?? 'NULL').', 1)');
            self::$ids[$name] = (int)TestDb::conn()->insert_id;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        TestDb::exec('DELETE FROM tbl_article WHERE board_id IN ('.self::BOARD.','.(self::BOARD + 1).')');
        TestDb::exec('DELETE FROM tbl_file WHERE file_id IN ('.implode(',', self::$files).')');
        parent::tearDownAfterClass();
    }

    private function read(string $path, array $query = [], ?ApiClient $client = null)
    {
        $response = ($client ?? new ApiClient())->request('GET', $path.($query ? '?'.http_build_query($query) : ''));
        $this->assertSame(200, $response->status, $path.json_encode($query).substr($response->body, 0, 500));
        foreach (['hidden-content', '닫힌글', '지운글', '남의게시판', 'uploads/demo/2026'] as $text) {
            $this->assertStringNotContainsString(trim(json_encode($text), '"'), $response->body, $path.json_encode($query));
        }
        return json_decode($response->body, true);
    }

    private function names(?array $list): array
    {
        return array_map(function ($row) { return array_search((int)$row['article_id'], self::$ids, true); }, $list['rows'] ?? []);
    }

    public function testOnlyListedColumnsAndOpenRows(): void
    {
        $list = $this->read('/pubitem');
        $this->assertSame(['d', 'c', 'b'], $this->names($list), '같은 날짜는 키 순서');
        $this->assertSame([4, 1, 2, 3, '', 'created_dt'], [$list['total'], $list['page'], $list['pages'], $list['limit'], $list['search'], $list['sort']]);
        foreach ($list['rows'] as $row) $this->assertSame(self::FIELDS, array_keys($row));
        $this->assertSame(['a'], $this->names($this->read('/pubitem', ['page' => 2])));
        // 관리자가 열어도 같다. 분할형도 같다
        $this->assertSame($list, $this->read('/pubitem', [], $this->systemAdmin()));
        $this->assertSame($list, $this->read('/pubitem', ['resource' => 'pubsplit']));
    }

    /** 파일 칸은 번호 대신 주소. 비공개 폴더의 파일은 예전 전체 주소로 저장했어도 내지 않는다 */
    public function testFileColumns(): void
    {
        $this->assertStringEndsWith('public/uploads/demo/open.png', $this->read('/pubitem/record/'.self::$ids['a'])['thumbnail']);
        foreach (['b', 'c', 'd'] as $name) $this->assertSame('', $this->read('/pubitem/record/'.self::$ids[$name])['thumbnail'], $name);
    }

    public function testLeftoverQueryBuilderStateIsNotUsed(): void
    {
        $list = $this->read('/pubitem/all/2');
        $this->assertSame([2, 4], [count($list['rows']), $list['total']]);
        $this->assertSame(self::FIELDS, array_keys($list['rows'][0]));
        foreach ([99, 3] as $limit) $this->assertSame(3, $this->read("/pubitem/all/$limit")['limit'], '설정의 limit 이 상한');
        $this->assertSame(1, $this->read('/pubitem/all/0')['limit']);
    }

    public function testRequestCannotWiden(): void
    {
        $default = $this->read('/pubitem');
        $requests = [
            ['where' => ['open_yn' => 'N']], ['open_yn' => 'N'], ['fields' => ['content']], ['select' => 'content'], ['limit' => 100], ['limit' => -1],
            ['filters' => ['where' => ['open_yn' => 'N']]], ['model' => 'Model_User'], ['whereIn' => ['board_id' => [self::BOARD + 1]]],
            ['page' => '-1'], ['page' => '0'], ['page' => 'abc'], ['page' => ['2']], ['page' => '1 OR 1=1'],
            ['sort' => 'content'], ['sort' => 'created_id'], ['sort' => 'created_dt asc'], ['sort' => ['title']], ['sort' => 'created_dt,(select 1)'],
            ['search' => ['닫힌글']], ['search' => ['content' => 'hidden']], ['search' => "\xff"], ['search' => ''],
        ];
        foreach ($requests as $request) $this->assertSame($default, $this->read('/pubitem', $request), json_encode($request, JSON_PARTIAL_OUTPUT_ON_ERROR));

        $far = $this->read('/pubitem', ['page' => str_repeat('9', 30)]);
        $this->assertSame([[], 4, 2], [$far['rows'], $far['total'], $far['pages']]);
        $this->assertSame(['a', 'b', 'c'], $this->names($this->read('/pubitem', ['sort' => 'title'])));
    }

    public function testSearch(): void
    {
        foreach (['글' => 3, '100%_' => 1, '할인!' => 1, '%' => 1, '_' => 1, '!' => 1, '\\' => 0, "' OR '1'='1" => 0, "글') OR 1=1 -- " => 0, '닫힌' => 0, '지운' => 0, 'hidden' => 0, '?' => 0] as $word => $count) {
            $list = $this->read('/pubitem', ['search' => $word]);
            $this->assertSame([$count, trim((string)$word)], [$list['total'], $list['search']], $word);
        }
    }

    public function testRecordUsesTheSameConditions(): void
    {
        $id = self::$ids['b'];
        $this->assertSame('나 글', $this->read("/pubitem/record/$id")['subject']);
        $this->assertSame(self::FIELDS, array_keys($this->read("/pubitem/record/$id")));
        foreach (['closed', 'deleted', 'other'] as $name) $this->assertNull($this->read('/pubitem/record/'.self::$ids[$name]), $name);
        foreach (['0', '-1', "0$id", "{$id}abc", "$id OR 1=1", " $id", str_repeat('9', 30), '', [$id]] as $key) $this->assertNull($this->read('/pubitem/record', ['key' => $key]), json_encode($key));
    }

    public function testUnusedRowsWithoutModelFlag(): void
    {
        $this->assertSame('N', TestDb::row("SELECT use_yn FROM tbl_sys_code WHERE cmb_cd = 'BRD000'")['use_yn']);
        $codes = array_column($this->read('/pubitem', ['resource' => 'pubcode'])['rows'], 'cmb_cd');
        $this->assertContains('BRD001', $codes);
        $this->assertNotContains('BRD000', $codes);
    }

    /** 섹션이 없거나 틀린 리소스는 통째로 닫힌다 */
    public function testClosedResources(): void
    {
        foreach (['companies', 'home', 'users', 'nothing', '', '../x', 'pubclosed1', 'pubclosed2', 'pubclosed3', 'pubclosed4', 'pubclosed5'] as $resource) {
            $this->assertNull($this->read('/pubitem', ['resource' => $resource]), $resource);
        }
        $this->assertSame(0, $this->read('/pubitem', ['resource' => 'pubzero'])['total']);
    }

    /** 공개 데이터 설정은 API 를 열지 않는다 */
    public function testNoAnonymousApi(): void
    {
        foreach (['/api/pubitem', '/api/pubsplit', '/api/articles', '/api/articles/'.self::$ids['a'], '/api/articles/widgetData'] as $path) {
            $this->assertContains((new ApiClient())->request('GET', $path)->status, [401, 404], $path);
        }
    }

    public function testResourceCheckFindsMissingColumns(): void
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check web 2>&1', $output, $code);
        $errors = implode("\n", preg_grep('/^error /', $output));
        $this->assertSame(1, $code, implode("\n", $output));
        $this->assertStringContainsString("public_pubclosed1_config fields[2]: 'nothing' is not a column of Model_Pubdemo", $errors);
        $this->assertStringContainsString("public_pubclosed3_config fields[1]: 'email'", $errors);
        $this->assertStringContainsString("public_pubclosed5_config where.nothing", $errors);
        $this->assertStringNotContainsString('public_pubitem_config', $errors);
        $this->assertStringNotContainsString('public_pubsplit_config', $errors);
    }
}
