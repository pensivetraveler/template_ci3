<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 달력·차트 블록 block.calendar·block.chart 와 그 데이터 API widgetData (빌더-171, docs/builder/components.md 7-10):
 * 목록에서 볼 수 없는 행은 일정에도 집계에도 들어가지 않고, 요청으로는 설정에 있는 블록만 고를 수 있다
 */
class DataWidgetTest extends ApiTestCase
{
    use DemoResource;

    /** 화면(databoard)과 데이터 범위가 있는 리소스(scopeitem), 목록을 다시 만든 리소스(madeitem) */
    private const SCREEN = 'databoard';
    private const ITEM = 'scopeitem';
    private const MADE = 'madeitem';
    /** 범위 안·밖 게시판 */
    private const IN = 7101;
    private const OUT = 7102;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $widget = function (string $id, string $kind, array $settings): array {
            return ['id' => $id, 'component' => "block.$kind", 'settings' => $settings];
        };
        $calendar = ['resource' => self::ITEM, 'start' => 'created_dt', 'end' => 'updated_dt', 'title_field' => 'subject'];
        $chart = ['resource' => self::ITEM, 'type' => 'bar'];
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'];
        $form = [
            ['field' => 'article_id', 'label' => 'ID', 'type' => 'hidden', 'subtype' => 'identifier', 'form' => true, 'list' => false],
            ['field' => 'subject', 'label' => 'Subject', 'form' => true, 'list' => true],
            ['field' => 'open_yn', 'label' => 'Open', 'type' => 'select', 'form' => true, 'list' => true, 'option_attributes' => ['option_type' => 'static', 'option_data' => ['Y' => '공개<b>', 'N' => '비공개']]],
            ['field' => 'link', 'label' => 'Pin', 'type' => 'password', 'form' => true, 'list' => false],
        ];
        self::makeDemo(self::SCREEN, ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base',
            'properties' => ['baseMethod' => 'board', 'noIdentifier' => true],
            'methods' => ['board' => ['category' => 'blank', 'widgets' => [
                $widget('cal', 'calendar', $calendar + ['title' => 'lang:<b>Cal', 'color' => 'open_yn', 'colors' => ['N' => 'danger']]),
                $widget('open', 'chart', $chart + ['group' => 'open_yn']),
                $widget('sum', 'chart', $chart + ['group' => 'parent_id', 'aggregate' => 'sum', 'field' => 'view_count', 'limit' => 1]),
                $widget('avg', 'chart', $chart + ['group' => 'open_yn', 'aggregate' => 'avg', 'field' => 'view_count']),
                $widget('day', 'chart', ['type' => 'line'] + $chart + ['group' => 'created_dt', 'unit' => 'day', 'period' => 3]),
                $widget('month', 'chart', $chart + ['group' => 'created_dt', 'unit' => 'month', 'period' => 2]),
                $widget('s-count', 'stat', ['resource' => self::ITEM, 'title' => 'lang:<b>Stat', 'icon' => 'ri-article-line']),
                $widget('s-sum', 'stat', ['resource' => self::ITEM, 'aggregate' => 'sum', 'field' => 'view_count']),
                $widget('s-avg', 'stat', ['resource' => self::ITEM, 'aggregate' => 'avg', 'field' => 'view_count']),
                $widget('s-day', 'stat', ['resource' => self::ITEM, 'date' => 'created_dt', 'unit' => 'day', 'period' => 3]),
                $widget('s-none', 'stat', ['resource' => self::ITEM, 'aggregate' => 'avg', 'field' => 'view_count', 'date' => 'updated_dt', 'unit' => 'month', 'period' => 1]),
                $widget('s-zero', 'stat', ['resource' => self::ITEM, 'aggregate' => 'sum', 'field' => 'view_count', 'date' => 'updated_dt', 'unit' => 'month']),
                // 조건: 목록이 뺀 행은 조건에 적어도 나오지 않는다
                $widget('w-one', 'stat', ['resource' => self::ITEM, 'where' => ['open_yn' => 'N']]),
                $widget('w-many', 'stat', ['resource' => self::ITEM, 'aggregate' => 'sum', 'field' => 'view_count', 'where' => ['parent_id' => [1, 9], 'open_yn' => ['N', 'Y']]]),
                $widget('w-wide', 'stat', ['resource' => self::ITEM, 'where' => ['board_id' => [self::IN, self::OUT], 'del_yn' => ['Y', 'N'], 'subject' => ['숨김', '걸침', '삭제', '범위 밖']]]),
                $widget('w-out', 'stat', ['resource' => self::ITEM, 'where' => ['board_id' => self::OUT]]),
                $widget('w-zero', 'stat', ['resource' => self::ITEM, 'where' => ['subject' => 0]]),
                $widget('w-quote', 'stat', ['resource' => self::ITEM, 'where' => ['subject' => "x') OR 1=1 -- "]]),
                $widget('w-day', 'stat', ['resource' => self::ITEM, 'date' => 'created_dt', 'unit' => 'day', 'period' => 3, 'where' => ['open_yn' => 'N']]),
                $widget('w-chart', 'chart', $chart + ['group' => 'parent_id', 'limit' => 1, 'where' => ['open_yn' => 'Y']]),
                $widget('list', 'list', ['resource' => 'articles']),
                $widget('l-all', 'list', ['resource' => self::ITEM]),
                $widget('l-two', 'list', ['resource' => self::ITEM, 'fields' => ['open_yn', 'subject']]),
                $widget('l-one', 'list', ['resource' => self::ITEM, 'fields' => ['open_yn'], 'isRowNumber' => false]),
                // 옆 폼을 끈 목록도 열은 적은 폼 설정에서 읽는다
                $widget('l-form', 'list', ['resource' => self::ITEM, 'formConfig' => self::MADE, 'formExist' => false, 'fields' => ['view_count']]),
                // 설정이 틀린 것
                $widget('bad-sum', 'chart', $chart + ['group' => 'open_yn', 'aggregate' => 'sum', 'field' => 'subject']),
                $widget('bad-col', 'chart', $chart + ['group' => 'nothing']),
                $widget('bad-pin', 'chart', $chart + ['group' => 'link']),
                $widget('bad-date', 'calendar', ['start' => 'subject'] + $calendar),
                $widget('bad-api', 'chart', $chart + ['group' => 'password']),
                $widget('bad-stat-sum', 'stat', ['resource' => self::ITEM, 'aggregate' => 'sum', 'field' => 'subject']),
                $widget('bad-stat-pin', 'stat', ['resource' => self::ITEM, 'aggregate' => 'sum', 'field' => 'link']),
                $widget('bad-stat-date', 'stat', ['resource' => self::ITEM, 'date' => 'subject', 'unit' => 'day']),
                $widget('bad-stat-unit', 'stat', ['resource' => self::ITEM, 'unit' => 'day']),
                $widget('bad-where-col', 'stat', ['resource' => self::ITEM, 'where' => ['nothing' => 'x']]),
                $widget('bad-where-pin', 'stat', ['resource' => self::ITEM, 'where' => ['link' => '1234']]),
                $widget('bad-where-mail', 'stat', ['resource' => self::ITEM, 'where' => ['email' => 'a@b.c']]),
                $widget('bad-where-sql', 'stat', ['resource' => self::ITEM, 'where' => ['open_yn =' => 'Y']]),
                $widget('bad-where-none', 'stat', ['resource' => self::ITEM, 'where' => ['open_yn' => []]]),
                $widget('bad-where-num', 'stat', ['resource' => self::ITEM, 'where' => ['view_count' => [10, '']]]),
                $widget('bad-where-word', 'chart', $chart + ['group' => 'open_yn', 'where' => ['view_count' => 'abc']]),
                $widget('made', 'chart', ['resource' => self::MADE] + $chart + ['group' => 'open_yn']),
            ]]],
        ]]);
        foreach ([self::ITEM, self::MADE] as $class) {
            self::makeDemo($class, [
                'route' => [
                    'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'list'],
                    'methods' => ['list' => $list + ['properties' => ['viewConfig' => $class]], 'own' => ['category' => 'blank', 'widgets' => []]],
                ],
                // API 의 권한 검사는 nav 설정의 메뉴를 본다
                'nav' => ['title' => 'Demo', 'icon' => 'ri-code-box-line', 'class' => $class],
                'form' => $class === self::MADE ? array_merge($form, [['field' => 'view_count', 'label' => 'Views', 'form' => true, 'list' => true]]) : $form,
            ]);
            self::writeDemo('controllers/api/'.ucfirst($class).'.php', '<?php
require_once __DIR__."/Common.php";
class '.ucfirst($class).' extends Common
{
    function __construct()
    {
        parent::__construct();
        $this->validateModel("Model_Article", "Model");
        $this->setProperties($this->Model);
    }
    protected function getDataScope(): array { return $this->session->userdata("is_sys_admin") ? [] : ["board_id" => ['.self::IN.']]; }
    protected function beforeList($data): array
    {
        $data = parent::beforeList($data);
        $data["whereNot"] = ["subject" => "숨김"];
        $data["join"][] = ["table" => "user", "select" => "*", "matches" => ["user_id" => "created_id"]];
        return $data;
    }
    protected function transformView($data): object { $data->subject = "[".$data->subject."]"; return parent::transformView($data); }
'.($class === self::MADE ? '    protected function executeList($data, $model = null): array { return parent::executeList($data, $model); }' : '').'
}
');
        }

        $rows = [
            // 게시판, 제목, 삭제, 공개, 부모, 조회수, 시작, 종료
            [self::IN, '<img src=x>', 'N', 'Y', 1, 10, '2001-02-10 09:00:00', '2001-02-10 10:30:00'],
            [self::IN, '걸침', 'N', 'N', 1, 20, '2001-01-20 00:00:00', '2001-02-02 00:00:00'],
            [self::IN, '종료 없음', 'N', 'Y', 2, 5, '2001-02-28 23:59:59', null],
            [self::IN, '거꾸로', 'N', 'Y', 2, 5, '2001-02-11 00:00:00', '2001-02-01 00:00:00'],
            [self::IN, '기간 밖', 'N', 'Y', 2, 5, '2001-03-01 00:00:00', null],
            [self::IN, '기간 앞', 'N', 'Y', 2, 5, '2001-01-01 00:00:00', '2001-01-31 23:00:00'],
            // 목록에 나오지 않는 것
            [self::IN, '삭제', 'Y', 'N', 9, 1000, '2001-02-10 00:00:00', null],
            [self::IN, '숨김', 'N', 'N', 9, 1000, '2001-02-10 00:00:00', null],
            [self::OUT, '범위 밖', 'N', 'N', 9, 1000, '2001-02-10 00:00:00', null],
        ];
        foreach ($rows as $row) self::addArticle($row);
        foreach ([[self::IN, 'N'], [self::IN, 'N'], [self::IN, 'Y'], [self::OUT, 'N']] as [$board, $deleted]) {
            self::addArticle([$board, '오늘', $deleted, 'Y', 2, 0, date('Y-m-d').' 12:00:00', null]);
        }
    }

    private static function addArticle(array $row): void
    {
        $values = array_map(function ($value) { return $value === null ? 'NULL' : "'".TestDb::esc((string)$value)."'"; }, $row);
        TestDb::exec('INSERT INTO tbl_article (board_id, subject, del_yn, open_yn, parent_id, view_count, created_dt, updated_dt, created_id) VALUES ('.implode(',', $values).', 1)');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        TestDb::exec('DELETE FROM tbl_article WHERE board_id IN ('.self::IN.','.self::OUT.')');
        parent::tearDownAfterClass();
    }

    /** 화면과 $class 의 권한이 $auth 인 사용자. null 이면 $class 메뉴의 권한 행이 없다 */
    private function client(?string $auth = '010000'): ApiClient
    {
        foreach ([self::SCREEN, self::ITEM, self::MADE] as $class) {
            if (!self::menuExists($class)) $this->addMenu($class);
            if ($class === self::SCREEN || $auth !== null) self::grant('USR002', $class, $class === self::SCREEN ? '010000' : $auth);
            else TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId($class));
        }
        [$id] = self::makeUser('USR002');
        return $this->login($id);
    }

    /** addDemoMenu 는 되돌릴 캐시를 매번 새로 기억한다 → 처음 것을 남긴다 */
    private function addMenu(string $class): void
    {
        $cache = self::$demoMenuCache;
        self::addDemoMenu($class);
        self::$demoMenuCache = $cache ?? self::$demoMenuCache;
    }

    private function get(ApiClient $client, string $widget, array $query = [], string $api = self::ITEM): ApiResponse
    {
        return $client->request('GET', "/admin/api/$api/widgetData?".http_build_query(['source' => self::SCREEN."/board/$widget"] + $query));
    }

    private function data(ApiClient $client, string $widget, array $query = []): array
    {
        $response = $this->get($client, $widget, $query);
        $this->assertSame(200, $response->status, $widget.' '.substr($response->body, 0, 500));
        return $response->json['data'][0];
    }

    private function points(array $data): array
    {
        return array_column($data['points'], 'value', 'label');
    }

    private const FEBRUARY = ['start' => '2001-02-01', 'end' => '2001-03-01'];

    public function testCalendarShowsOnlyRowsOfTheListInTheVisiblePeriod(): void
    {
        $data = $this->data($this->client(), 'cal', self::FEBRUARY);
        $this->assertFalse($data['truncated']);
        // 목록과 같은 가공([…])을 거친 제목, 시작 순서
        $this->assertSame(['[걸침]', '[<img src=x>]', '[거꾸로]', '[종료 없음]'], array_column($data['events'], 'title'));
        $this->assertSame(['danger', 'primary', 'primary', 'primary'], array_column($data['events'], 'color'));
        // 조인한 회원 표의 같은 이름 칸(created_dt·updated_dt)이 아니라 이 리소스의 값
        $this->assertSame(['2001-01-20T00:00:00', '2001-02-10T09:00:00', '2001-02-11T00:00:00', '2001-02-28T23:59:59'], array_column($data['events'], 'start'));
        $this->assertSame(['2001-02-02T00:00:00', '2001-02-10T10:30:00', null, null], array_column($data['events'], 'end'));
        $this->assertSame(['key', 'title', 'color', 'start', 'end', 'allDay'], array_keys($data['events'][0]), '설정한 칸만 나간다');
        $this->assertSame((int)TestDb::value("SELECT article_id FROM tbl_article WHERE subject = '걸침' AND board_id = ".self::IN), (int)$data['events'][0]['key']);
    }

    public function testChartCountsOnlyRowsOfTheList(): void
    {
        $client = $this->client();
        // 선택지 이름은 글자 그대로 (화면이 이스케이프). 오늘 2건은 공개
        $this->assertSame(['공개<b>' => 7, '비공개' => 1], $this->points($this->data($client, 'open')));

        // 큰 것 하나와 나머지: 삭제·숨김·범위 밖의 1000 은 어디에도 없다
        $data = $this->data($client, 'sum');
        $this->assertSame([[['label' => '1', 'value' => 30]], 20, true], [$data['points'], $data['others'], $data['truncated']]);
        $this->assertEqualsWithDelta(30 / 7, $this->points($this->data($client, 'avg'))['공개<b>'], 0.01);

        $days = $this->points($this->data($client, 'day'));
        $this->assertSame([date('Y-m-d', strtotime('-2 day')) => 0, date('Y-m-d', strtotime('-1 day')) => 0, date('Y-m-d') => 2], $days);
        $months = $this->points($this->data($client, 'month'));
        $this->assertSame([date('Y-m', strtotime('first day of last month')) => 0, date('Y-m') => 2], $months);
    }

    public function testStatCountsOnlyRowsOfTheList(): void
    {
        $client = $this->client();
        $values = [];
        foreach (['s-count', 's-sum', 's-avg', 's-day', 's-none', 's-zero'] as $widget) $values[$widget] = $this->data($client, $widget);
        // 삭제·숨김·범위 밖의 1000 은 들어가지 않는다. 행이 없으면 평균은 0 이 아니라 값 없음
        $this->assertEquals(['s-count' => ['value' => 8], 's-sum' => ['value' => 50], 's-avg' => ['value' => 6.25], 's-day' => ['value' => 2], 's-none' => ['value' => null], 's-zero' => ['value' => 0]], $values);
        $this->assertNull($values['s-none']['value']);
        $this->assertGreaterThan(8, $this->data($this->systemAdmin(), 's-count')['value'], '범위가 없는 시스템 관리자');
    }

    /** 조건(settings.where)은 목록의 행을 거르기만 한다: 범위 밖·삭제·숨김 행을 적어도 들어오지 않는다 */
    public function testWhereOnlyNarrows(): void
    {
        $client = $this->client();
        $values = [];
        foreach (['w-one', 'w-many', 'w-wide', 'w-out', 'w-zero', 'w-quote', 'w-day'] as $widget) $values[$widget] = $this->data($client, $widget)['value'];
        $this->assertEquals(['w-one' => 1, 'w-many' => 30, 'w-wide' => 1, 'w-out' => 0, 'w-zero' => 0, 'w-quote' => 0, 'w-day' => 0], $values);
        $this->assertSame(2, $this->data($this->systemAdmin(), 'w-out')['value'], '범위가 없는 시스템 관리자');

        // 나머지(others)도 조건 안에서 센다: 공개 7건 = 부모 2 여섯 + 부모 1 하나
        $data = $this->data($client, 'w-chart');
        $this->assertSame([['2' => 6], 1], [$this->points($data), $data['others']]);
        $this->assertStringNotContainsString('"where"', json_encode($this->open($client)[1]), '조건은 브라우저로 내려가지 않는다');
        $this->assertSame(400, $this->get($client, 'w-one', ['where' => ['open_yn' => 'Y']])->status);
    }

    /** 조건의 칸이 표에 없으면 resource_check 가 error 로 알린다 */
    public function testCheckFindsWrongWhere(): void
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check admin 2>&1', $output, $code);
        $lines = array_values(preg_grep('/^error .*settings\.where/', $output));
        $this->assertSame(1, $code);
        // 없는 칸이면서 감추는 칸(email)은 둘 다 알린다
        $this->assertCount(7, $lines, implode("\n", $lines));
        $this->assertStringContainsString("settings.where.nothing: 'nothing' is not a column of Model_Article", implode("\n", $lines));
        $this->assertCount(2, preg_grep("/settings\.where\.view_count: 'view_count' is a number column/", $lines), implode("\n", $lines));
        $this->assertSame([], preg_grep('/settings\.fields/', $output), '검사기와 화면이 같은 폼 설정에서 열을 읽는다');
        $this->assertStringContainsString("settings.where.email: 'email' looks like personal or secret data", implode("\n", $lines));
    }

    /** 차트는 화면을 열 때마다 불리므로 사용자 로그를 남기지 않고, 레코드를 보이는 달력은 목록처럼 남긴다 */
    public function testOnlyCalendarWritesUserLog(): void
    {
        $client = $this->client();
        $count = function (): int { return (int)TestDb::value('SELECT COUNT(*) FROM tbl_user_logs'); };
        $before = $count();
        $this->data($client, 'open');
        $this->data($client, 's-count');
        $this->assertSame($before, $count(), '차트·통계 카드');
        $this->data($client, 'cal', self::FEBRUARY);
        $this->assertSame($before + 1, $count(), '달력');
    }

    /** 범위가 없는 시스템 관리자에게는 범위 밖도 보인다 (삭제·숨김은 여전히 없다) */
    public function testSystemAdminSeesOtherBoards(): void
    {
        $titles = array_column($this->data($this->systemAdmin(), 'cal', self::FEBRUARY)['events'], 'title');
        $this->assertContains('[범위 밖]', $titles);
        $this->assertNotContains('[삭제]', $titles);
        $this->assertNotContains('[숨김]', $titles);
    }

    public function testApiNeedsReadPermission(): void
    {
        // 등록·수정만 있거나(메뉴는 보임) 권한 행이 없다
        foreach (['101000' => 'read', '000000' => 'read', '' => 'menu'] as $auth => $reason) {
            $client = $this->client($auth === '' ? null : (string)$auth);
            foreach (['cal' => self::FEBRUARY, 'open' => [], 's-count' => []] as $widget => $query) {
                $response = $this->get($client, $widget, $query);
                $this->assertSame(403, $response->status, "$auth $widget");
                $this->assertStringNotContainsString('공개', $response->body);
                $this->assertSame($reason, $response->reason());
            }
        }
        $this->assertSame(401, $this->get(new ApiClient(), 'open')->status);
    }

    public function testRequestCannotChooseWhatToRead(): void
    {
        $client = $this->client();
        foreach ([['group' => 'subject'], ['field' => 'view_count'], ['filters' => ['where' => ['open_yn' => 'N']]], ['format' => 'datatable'], ['limit' => 1], ['_mode' => 'option'], ['orderField' => 'subject'], ['board_id' => self::OUT]] as $extra) {
            foreach (['open', 's-count'] as $widget) $this->assertSame(400, $this->get($client, $widget, $extra)->status, $widget.json_encode($extra));
        }
        foreach (['list', 'nothing', 'cal-modal', 'open--m1', 'open/x', "open'"] as $widget) $this->assertSame(404, $this->get($client, $widget)->status, $widget);
        // 설정의 리소스와 다른 API 로는 부를 수 없다
        foreach (['articles', self::MADE, self::SCREEN] as $api) $this->assertContains($this->get($this->systemAdmin(), 'open', [], $api)->status, [404], $api);
        $this->assertSame(404, $client->request('GET', '/admin/api/'.self::ITEM.'/widgetData')->status);
        $this->assertSame(404, $client->request('GET', '/admin/api/'.self::ITEM.'/widgetData?source[]=a')->status);
        $this->assertSame(405, $client->request('POST', '/admin/api/'.self::ITEM.'/widgetData', ['source' => 'x'])->status);

        foreach ([[], ['start' => '2001-02-01'], ['start' => '2001-02-30', 'end' => '2001-03-01'], ['start' => "2001-02-01' OR 1", 'end' => '2001-03-01'], ['start' => '2001-03-01', 'end' => '2001-02-01'], ['start' => '2001-01-01', 'end' => '2002-01-01'], ['start' => ['2001-02-01'], 'end' => '2001-03-01']] as $query) {
            $this->assertSame(400, $this->get($client, 'cal', $query)->status, json_encode($query));
        }
    }

    public function testWrongSettingsAreRefused(): void
    {
        $client = $this->client();
        foreach (['bad-sum' => 'type varchar', 'bad-col' => 'is not a column', 'bad-pin' => 'cannot be shown', 'bad-date' => 'type varchar', 'bad-api' => 'cannot be shown',
            'bad-stat-sum' => 'type varchar', 'bad-stat-pin' => 'cannot be shown', 'bad-stat-date' => 'type varchar', 'bad-stat-unit' => 'required with unit',
            'bad-where-col' => 'is not a column', 'bad-where-pin' => 'cannot be shown', 'bad-where-mail' => 'cannot be a condition', 'bad-where-sql' => 'must be {column', 'bad-where-none' => 'must be {column',
            'bad-where-num' => 'is a number column', 'bad-where-word' => 'is a number column'] as $widget => $message) {
            $response = $this->get($client, $widget, $widget === 'bad-date' ? self::FEBRUARY : []);
            $this->assertSame(400, $response->status, $widget);
            $this->assertStringContainsString($message, $response->body, $widget);
            // 카드에는 답의 msg 가 보인다. 칸 이름과 DB 타입이 적힌 개발자용 글은 errors 에만
            $this->assertStringNotContainsString($message, (string)$response->json['msg'], $widget);
        }
        $response = $this->get($client, 'made', [], self::MADE);
        $this->assertSame(400, $response->status);
        $this->assertStringContainsString('overrides executeList', $response->body);
    }

    /** 화면의 [본문(프로파일러 제외), common.WIDGETS] */
    private function open(ApiClient $client): array
    {
        $response = $client->request('GET', '/admin/'.self::SCREEN.'/board');
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        $body = (string)preg_replace('/<div id="codeigniter_profiler".*/s', '', $response->body);
        preg_match_all('/common\.WIDGETS = (.*?);(?=common\.|\s*<\/script>)/s', $body, $m);
        return [$body, json_decode((string)end($m[1]), true) ?? []];
    }

    public function testScreen(): void
    {
        [$body, $widgets] = $this->open($this->client());
        foreach (['cal', 'open', 'sum', 'day', 's-count', 's-day'] as $id) $this->assertStringContainsString('data-widget="'.$id.'"', $body);
        $this->assertStringContainsString('&lt;b&gt;Cal', $body);
        $this->assertStringContainsString('&lt;b&gt;Stat', $body);
        $this->assertSame(1, substr_count($body, 'js/class/BuilderStat.js'));
        $this->assertStringContainsString('최근 3일', $body);
        $this->assertSame(['component', 'DATA_URI', 'SOURCE', 'CONTEXT'], array_keys($widgets['s-sum']), '칸·집계 방식은 내려 주지 않는다');
        $this->assertSame(1, substr_count($body, 'js/class/BuilderChart.js'));
        $this->assertSame(1, substr_count($body, 'fullcalendar/fullcalendar.js'));
        // 화면이 거절할 수 있는 틀린 설정은 그리지 않는다
        $this->assertArrayNotHasKey('bad-api', $widgets);
        $this->assertArrayNotHasKey('bad-stat-unit', $widgets);

        $this->assertStringEndsWith('/admin/api/'.self::ITEM.'/widgetData', $widgets['cal']['DATA_URI']);
        $this->assertSame([self::SCREEN.'/board/cal', 'month', ['view' => self::SCREEN.'/board/cal-modal']], [$widgets['cal']['SOURCE'], $widgets['cal']['CALENDAR_VIEW'], $widgets['cal']['STACK']]);
        $this->assertSame(['bar', 'sum', ''], [$widgets['sum']['CHART_TYPE'], $widgets['sum']['CHART_AGGREGATE'], $widgets['sum']['CHART_UNIT']]);
        $this->assertStringNotContainsString('view_count', json_encode($widgets['sum']));

        // 읽을 수 없으면 HTML 도 설정도 없다
        foreach (['101000', null] as $auth) {
            $client = $this->client($auth);
            [$body, $widgets] = $this->open($client);
            $this->assertDoesNotMatchRegularExpression('/data-(chart|calendar|stat)=/', $body);
            $this->assertSame([], array_intersect(array_keys($widgets), ['cal', 'open', 'sum', 's-count']));
            foreach (['cal', 'open', 's-count', 'cal-modal?key=1'] as $path) {
                $response = $client->request('GET', '/admin/'.self::SCREEN."/fragment/board/$path");
                $this->assertContains($response->status, $path === 'cal-modal?key=1' ? [404] : [403], $path);
                $this->assertSame(['msg'], array_keys($response->json));
            }
        }
    }

    /** 목록이 고른 열(settings.fields): 적은 차례대로 보이고, 번호·행 버튼·선택지는 그대로다. 자료를 숨기지는 않는다 */
    public function testListShowsChosenColumns(): void
    {
        $client = $this->client('011100');
        [$body, $widgets] = $this->open($client);
        $columns = function (string $id) use ($widgets): array {
            return array_map(function (array $column): string { return in_array($column['type'], ['row_num', 'actions'], true) ? $column['type'] : $column['field']; }, $widgets[$id]['LIST_COLUMNS']);
        };
        $this->assertSame([['row_num', 'subject', 'open_yn', 'actions'], ['row_num', 'open_yn', 'subject', 'actions'], ['open_yn', 'actions']], [$columns('l-all'), $columns('l-two'), $columns('l-one')]);
        $this->assertSame(['row_num', 'view_count', 'actions'], $columns('l-form'));
        // 표의 머리글 수는 LIST_COLUMNS + 반응형 열 하나 (다르면 목록이 그려지지 않는다)
        foreach (['l-all' => 5, 'l-two' => 5, 'l-one' => 3] as $id => $count) {
            preg_match('/data-widget="'.$id.'".*?<\/table>/s', $body, $table);
            $this->assertSame($count, preg_match_all('/<th[\s>]/', $table[0]), $id);
        }
        $this->assertSame($widgets['l-all']['LIST_ACTIONS'], $widgets['l-one']['LIST_ACTIONS']);
        $this->assertSame($widgets['l-all']['LIST_COLUMNS'][2], $widgets['l-one']['LIST_COLUMNS'][0], '선택지 이름');

        $rows = $client->request('GET', '/admin/api/'.self::ITEM.'?format=datatable&draw=1&pageNo=0&limit=1&orderField=open_yn&orderDir=asc')->json;
        $this->assertArrayHasKey('subject', $rows['data'][0] ?? $rows['data'] ?? [], json_encode($rows));
    }

    /** 틀에 띄워 id 에 번호가 붙어도 데이터는 설정의 id 로 찾고, 일정의 상세는 기존 상세 블록이다 */
    public function testFragmentAndDetail(): void
    {
        $client = $this->client();
        $json = $client->request('GET', '/admin/'.self::SCREEN.'/fragment/board/cal?layout=modal&m=3')->json;
        $this->assertSame('cal--m3', $json['main']);
        $this->assertSame([self::SCREEN.'/board/cal', self::SCREEN.'/board/cal-modal'], [$json['widgets']['cal--m3']['SOURCE'], $json['widgets']['cal--m3']['STACK']['view']]);
        $this->assertStringContainsString('BuilderCalendar.js', implode(' ', $json['assets']));

        $path = '/admin/'.self::SCREEN.'/fragment/board/cal-modal?layout=modal';
        $this->assertSame(400, $client->request('GET', $path)->status, '키 없음');
        $response = $client->request('GET', "$path&key=5&m=4");
        $this->assertSame(200, $response->status, $response->body);
        $widget = $response->json['widgets']['cal-modal--m4'];
        $this->assertSame(['block.view', '5'], [$widget['component'], $widget['CONTEXT']['KEY']]);
        $this->assertStringEndsWith('/api/'.self::ITEM, $widget['CONTEXT']['API_URI']);
        $this->assertSame(404, $client->request('GET', '/admin/'.self::SCREEN.'/fragment/board/cal-side?key=1')->status);
    }
}
