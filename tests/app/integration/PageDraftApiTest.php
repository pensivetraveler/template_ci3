<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';
require_once __DIR__.'/../support/ImageFiles.php';
require_once APPPATH.'libraries/Page_draft.php';

/**
 * 시각 빌더의 초안 API /api/pageDrafts 와 편집 권한 (빌더-213, docs/builder/v6-visual-builder.md 3-9·4장)
 */
class PageDraftApiTest extends ApiTestCase
{
    use DemoResource;
    use ImageFiles;

    private const ENV = ['PAGE_EDITOR' => 'file'];
    private const ABOUT = '?class=about&method=index';
    private const MIGRATION = 'docs/migrations/2026-12-24-page-draft.sql';

    /** @var string[] 시험이 만든 이미지 */
    private array $images = [];

    protected function setUp(): void
    {
        parent::setUp();
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    protected function tearDown(): void
    {
        self::removeDemo();
        foreach ($this->images as $file) if (is_file($file)) unlink($file);
        $this->images = [];
    }

    /** 운영에서는 편집기가 늘 닫혀 있어 여는 시험을 하지 않는다 (testClosedByDefaultAndInProduction 이 본다) */
    private function needsOpenEditor(): void
    {
        if (!self::devMode()) $this->markTestSkipped('운영에서는 닫혀 있다');
    }

    private static function origin(): array
    {
        return ['Origin: '.ApiClient::base(), 'Content-Type: application/json'];
    }

    private static function call(ApiClient $client, string $method, string $query = self::ABOUT, array $body = [], ?array $headers = null, array $env = self::ENV): ApiResponse
    {
        return $client->request($method, '/api/pageDrafts'.$query, $body, $env, $headers ?? self::origin());
    }

    private static function draftCount(): int
    {
        return (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft');
    }

    private static function about(): array
    {
        return (include APPPATH.'config/extra/web/resources/about.php')['route']['methods']['index'];
    }

    private function open(ApiClient $client, string $query = self::ABOUT): array
    {
        $response = self::call($client, 'GET', $query);
        $this->assertSame(200, $response->status, $response->body);
        return $response->json['data'][0];
    }

    /** 연 값에서 화면만 바꾼 저장 요청 */
    private static function body(array $opened, array $screen = []): array
    {
        return ['draft_id' => $opened['draft_id'], 'row_version' => $opened['row_version'], 'base_hash' => $opened['base_hash'], 'screen' => $screen + $opened['screen']];
    }

    /** 첫 저장까지 한 초안 */
    private function saved(ApiClient $client, string $query = self::ABOUT): array
    {
        $response = self::call($client, 'PUT', $query, self::body($this->open($client, $query)));
        $this->assertSame(200, $response->status, $response->body);
        return $response->json['data'][0];
    }

    /** 답을 잃은 저장을 알아보는 번호. 다음 사람의 저장에는 남지 않는다 */
    public function testSaveIdComesBack(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $this->assertNull($this->open($admin)['save_id']);
        $response = self::call($admin, 'PUT', self::ABOUT, ['save_id' => 'abc123def456'] + self::body($this->open($admin)));
        $this->assertSame([200, 'abc123def456'], [$response->status, $response->json['data'][0]['save_id'] ?? null], $response->body);
        $opened = $this->open($admin);
        $this->assertSame('abc123def456', $opened['save_id']);
        $response = self::call($admin, 'PUT', self::ABOUT, self::body($opened));
        $this->assertSame([200, null], [$response->status, $response->json['data'][0]['save_id']], $response->body);
        foreach (['short', 'ABC123DEF456', 'abc123def456"', str_repeat('a', 41), 12345678, ['abc123def456']] as $id) {
            $this->assertSame(422, self::call($admin, 'PUT', self::ABOUT, ['save_id' => $id] + self::body($this->open($admin)))->status, json_encode($id));
        }
    }

    private static function target(array $draft): string
    {
        return self::ABOUT."&draft_id={$draft['draft_id']}&row_version={$draft['row_version']}";
    }

    /** 로그인한 뒤 등급이 내려가거나 삭제·탈퇴된 관리자의 열린 세션 */
    public function testRevokedAdministratorIsDenied(): void
    {
        $this->needsOpenEditor();
        [$id, $userId] = self::makeUser('USR000');
        $admin = $this->login($id);
        $draft = $this->saved($admin);
        foreach (["user_cd = 'USR010'", "del_yn = 'Y'", "withdraw_yn = 'Y'"] as $change) {
            TestDb::exec("UPDATE tbl_user SET $change WHERE user_id = $userId");
            $this->assertSame(404, self::call($admin, 'GET')->status, $change);
            $this->assertSame(404, self::call($admin, 'PUT', self::ABOUT, self::body($draft))->status, $change);
            $this->assertSame(404, self::call($admin, 'DELETE', self::target($draft))->status, $change);
            TestDb::exec("UPDATE tbl_user SET user_cd = 'USR000', del_yn = 'N', withdraw_yn = 'N' WHERE user_id = $userId");
            $this->assertSame(200, self::call($admin, 'GET')->status, $change);
        }
        $this->assertSame(1, self::draftCount());
    }

    public function testOpenSaveDiscard(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $file = file_get_contents(APPPATH.'config/extra/web/resources/about.php');

        $opened = $this->open($admin);
        $this->assertSame([null, 0, Page_draft::hash(self::about())], [$opened['draft_id'], $opened['row_version'], $opened['base_hash']]);
        $this->assertSame(Page_draft::fromMethod(self::about()), $opened['screen']);
        $this->assertSame(0, self::draftCount(), 'GET 은 저장하지 않는다');

        $widgets = array_reverse($opened['screen']['widgets']);
        unset($widgets[0]['id']);
        $response = self::call($admin, 'PUT', self::ABOUT, self::body($opened, ['widgets' => $widgets]));
        $this->assertSame(200, $response->status, $response->body);
        $first = $response->json['data'][0];
        $this->assertSame(1, $first['row_version']);
        $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]{6}$/D', $first['screen']['widgets'][0]['id']);
        $this->assertSame($first['screen'], $this->open($admin)['screen']);

        $row = TestDb::row('SELECT * FROM tbl_page_draft');
        $this->assertSame(['web', 'about', 'index', $opened['base_hash']], [$row['platform'], $row['class'], $row['method'], $row['base_hash']]);
        $this->assertNotEmpty($row['created_id']);
        $this->assertNull($row['updated_id']);
        $this->assertSame(['seo', 'sections', 'widgets', 'versions'], array_keys(json_decode($row['doc'], true)));

        $second = self::call($admin, 'PUT', self::ABOUT, self::body($first, ['seo' => ['title' => '바꿈']]))->json['data'][0];
        $this->assertSame([$first['draft_id'], 2, ['title' => '바꿈']], [$second['draft_id'], $second['row_version'], $second['screen']['seo']]);
        $this->assertSame($row['created_id'], TestDb::value('SELECT updated_id FROM tbl_page_draft'));

        $this->assertSame(200, self::call($admin, 'DELETE', self::target($second))->status);
        $this->assertSame(0, self::draftCount());
        $this->assertSame($opened, $this->open($admin), '버리면 파일 값에서 다시 시작한다');
        $this->assertSame(404, self::call($admin, 'DELETE', self::target($second))->status);
        $this->assertSame($file, file_get_contents(APPPATH.'config/extra/web/resources/about.php'));
    }

    /** 편집 권한이 없으면 무엇을 부르든 같은 404 이고 아무것도 바뀌지 않는다 */
    public function testOnlySystemAdministratorCanEdit(): void
    {
        $clients = ['비로그인' => new ApiClient()];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $clients[$grade] = $this->login(self::makeUser($grade)[0]);
        $draft = ['draft_id' => 1, 'row_version' => 1, 'base_hash' => str_repeat('a', 64), 'screen' => Page_draft::fromMethod(self::about())];
        if (self::devMode()) $draft = $this->saved($this->systemAdmin());
        $before = TestDb::row('SELECT * FROM tbl_page_draft');

        foreach ($clients as $name => $client) {
            foreach ([
                ['GET', self::ABOUT, []],
                ['GET', '?class=nowhere&method=index', []],
                ['PUT', self::ABOUT, self::body($draft, ['seo' => ['title' => '침입']])],
                ['PUT', self::ABOUT, ['screen' => ['access' => 'public']]],
                ['DELETE', self::target($draft), []],
                ['POST', self::ABOUT, self::body($draft)],
            ] as [$method, $query, $body]) {
                foreach ([self::origin(), ['Content-Type: application/json'], ['Origin: http://evil.example', 'Content-Type: application/json']] as $headers) {
                    $response = self::call($client, $method, $query, $body, $headers);
                    $this->assertSame([404, 'API_NOT_EXIST'], [$response->status, $response->json['errors'][0]['type'] ?? ''], "$name $method $query ".$response->body);
                }
            }
        }
        $this->assertSame($before, TestDb::row('SELECT * FROM tbl_page_draft'));
    }

    public function testClosedByDefaultAndInProduction(): void
    {
        $admin = $this->systemAdmin();
        foreach (['', 'PUBLISH', 'FILE', 'true', '1', 'file,publish'] as $value) {
            foreach (['GET', 'PUT', 'DELETE'] as $method) $this->assertSame(404, self::call($admin, $method, self::ABOUT, [], null, ['PAGE_EDITOR' => $value])->status, "$value $method");
        }
        $this->assertSame(self::devMode() ? 200 : 404, self::call($admin, 'GET')->status);
    }

    /** 다른 곳에서 로그인해 끊긴 세션으로는 열지 못한다 */
    public function testReplacedSessionIsDenied(): void
    {
        $this->needsOpenEditor();
        [$id] = self::makeUser('USR000');
        $old = $this->login($id);
        $this->assertSame(200, self::call($old, 'GET')->status);
        $this->login($id);
        $this->assertSame(404, self::call($old, 'GET')->status);
    }

    public function testOtherSitesCannotWrite(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $opened = $this->open($admin);
        $json = 'Content-Type: application/json';
        foreach ([[$json], ['Origin: http://evil.example', $json], ['Origin: null', $json], ['Referer: http://evil.example/a', $json], ['Origin: http://evil.example', 'Referer: '.ApiClient::base().'/', $json]] as $headers) {
            $this->assertSame(403, self::call($admin, 'PUT', self::ABOUT, self::body($opened), $headers)->status, implode(' ', $headers));
        }
        $this->assertSame(0, self::draftCount());

        $draft = $this->saved($admin);
        foreach ([[], ['Origin: http://evil.example']] as $headers) $this->assertSame(403, self::call($admin, 'DELETE', self::target($draft), [], $headers)->status);
        $this->assertSame(1, self::draftCount());
        $this->assertSame(200, self::call($admin, 'DELETE', self::target($draft), [], ['Referer: '.ApiClient::base().'/admin'])->status);
    }

    public function testRefusesOtherMethodsAndInheritedEndpoints(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $draft = $this->saved($admin);
        foreach (['POST', 'PATCH'] as $method) $this->assertSame(404, self::call($admin, $method, self::ABOUT, self::body($draft))->status, $method);
        foreach (['GET /options', 'GET /checkDuplicate', 'POST /duplicate', 'POST /prepareExports', 'GET /widgetData', 'GET /'.$draft['draft_id'], 'DELETE /'.$draft['draft_id'], 'PATCH /reset'] as $call) {
            [$method, $path] = explode(' ', $call);
            $this->assertSame(404, self::call($admin, $method, $path.self::target($draft))->status, $call);
        }
        // 관리자 주소는 v8 까지 닫혀 있다
        foreach (['GET', 'DELETE'] as $method) $this->assertSame(404, $admin->request($method, '/admin/api/pageDrafts'.self::target($draft), [], self::ENV, self::origin())->status, $method);
        // GET 에 메서드를 바꾸는 값을 붙여도 저장·삭제가 되지 않는다
        self::call($admin, 'GET', self::target($draft).'&_method=delete', [], array_merge(self::origin(), ['X-HTTP-Method-Override: DELETE']));
        $this->assertSame('1', TestDb::value('SELECT row_version FROM tbl_page_draft'));
    }

    public function testInvalidDraftIsNotSaved(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $opened = $this->open($admin);
        foreach (json_decode(file_get_contents(FCPATH.'tests/app/fixtures/page_draft/examples.json'), true)['bad'] as $case) {
            $response = self::call($admin, 'PUT', self::ABOUT, ['screen' => $case['screen']] + self::body($opened));
            $this->assertSame(422, $response->status, $case['name'].$response->body);
            $this->assertSame([], array_diff($case['errors'], array_column($response->json['errors'], 'param')), $case['name']);
        }
        foreach ([['access' => 'public'], ['draft_id' => '1'], ['draft_id' => 0], ['row_version' => 1], ['row_version' => '0'], ['base_hash' => null], ['screen' => 'a']] as $wrong) {
            $response = self::call($admin, 'PUT', self::ABOUT, $wrong + self::body($opened));
            $this->assertSame([422, key($wrong)], [$response->status, $response->json['errors'][0]['param']], json_encode($wrong).$response->body);
        }
        $this->assertSame(422, self::call($admin, 'PUT', self::ABOUT, self::body($opened), ['Origin: '.ApiClient::base()])->status, '폼으로 보낸 본문');
        $this->assertSame(0, self::draftCount());
    }

    public function testWarningsAreSavedAndReturned(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $response = self::call($admin, 'PUT', self::ABOUT, self::body($this->open($admin), ['widgets' => []]));
        $this->assertSame([200, ['sections']], [$response->status, array_column($response->json['data'][0]['warnings'], 'path')], $response->body);
        $this->assertSame([], $this->open($admin)['screen']['widgets']);
    }

    public function testHtmlIsSanitizedWhenSaved(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $widgets = [['id' => 'a5k1t9w', 'component' => 'block.text', 'settings' => ['html' => '<p onclick="a()">글<script>alert(1)</script></p>', 'title' => '<b>a</b>']]];
        $response = self::call($admin, 'PUT', self::ABOUT, self::body($this->open($admin), ['widgets' => $widgets]));
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame(['html' => '<p>글</p>', 'title' => '<b>a</b>'], $response->json['data'][0]['screen']['widgets'][0]['settings']);
        $this->assertStringNotContainsString('<script', TestDb::value('SELECT doc FROM tbl_page_draft'));
    }

    public function testStaleSaveIsAConflict(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $other = $this->login(self::makeUser('USR000')[0]);
        $mine = $this->open($admin);
        $theirs = $this->open($other);

        // 둘 다 첫 저장
        $theirs = self::call($other, 'PUT', self::ABOUT, self::body($theirs, ['seo' => ['title' => '먼저']]))->json['data'][0];
        $this->assertConflict(self::call($admin, 'PUT', self::ABOUT, self::body($mine, ['seo' => ['title' => '나중']])), '먼저');

        // 같은 판을 열고 차례로 저장
        $mine = $this->open($admin);
        self::call($other, 'PUT', self::ABOUT, self::body($theirs, ['seo' => ['title' => '둘째']]));
        $this->assertConflict(self::call($admin, 'PUT', self::ABOUT, self::body($mine, ['seo' => ['title' => '나중']])), '둘째');
        $this->assertConflict(self::call($admin, 'DELETE', self::target($mine)), '둘째');

        // 버리고 새로 만든 초안은 row_version 이 다시 1 이다
        $old = $mine;
        $this->assertSame(200, self::call($other, 'DELETE', self::target($this->open($other)))->status);
        self::call($other, 'PUT', self::ABOUT, self::body($this->open($other), ['seo' => ['title' => '새것']]));
        $this->assertSame(1, $old['row_version']);
        $this->assertConflict(self::call($admin, 'PUT', self::ABOUT, self::body($old, ['seo' => ['title' => '나중']])), '새것');
        $this->assertConflict(self::call($admin, 'DELETE', self::target($old)), '새것');
    }

    private function assertConflict(ApiResponse $response, string $title): void
    {
        $this->assertSame([409, 'conflict'], [$response->status, $response->json['errors'][0]['type'] ?? ''], $response->body);
        $this->assertSame($title, json_decode(TestDb::value('SELECT doc FROM tbl_page_draft'), true)['seo']['title']);
    }

    /** 파일이 바뀐 뒤의 첫 저장은 409, 이미 있는 초안은 처음 원본의 해시를 지킨다 */
    public function testFileChangedAfterOpening(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $query = '?class=draftDemo&method=index';
        $resource = function (string $title): array {
            return ['route' => ['methods' => ['index' => ['category' => 'blank', 'access' => ['USR000'], 'widgets' => [['component' => 'block.text', 'settings' => ['title' => $title]]]]]]];
        };
        self::makeDemo('draftDemo', $resource('처음'), '', 'web');
        $opened = $this->open($admin, $query);
        $this->assertSame('text-1', $opened['screen']['widgets'][0]['id']);
        $this->assertSame(Page_draft::hash($resource('처음')['route']['methods']['index']), $opened['base_hash'], 'CLI 가 파일에서 바로 계산한 값');

        self::removeDemo();
        self::makeDemo('draftDemo', $resource('바뀜'), '', 'web');
        $response = self::call($admin, 'PUT', $query, self::body($opened));
        $this->assertSame([409, 'file_changed'], [$response->status, $response->json['errors'][0]['type']]);
        $this->assertSame(0, self::draftCount());

        $draft = $this->saved($admin, $query);
        self::removeDemo();
        self::makeDemo('draftDemo', $resource('또 바뀜'), '', 'web');
        $response = self::call($admin, 'PUT', $query, ['base_hash' => $opened['base_hash']] + self::body($draft));
        $this->assertSame(200, $response->status, $response->body);
        $saved = $response->json['data'][0];
        $this->assertSame($draft['base_hash'], $saved['base_hash']);
        $this->assertNotSame($saved['base_hash'], $saved['file_hash']);

        // 파일에서 사라진 화면의 초안은 열리지 않지만 버릴 수 있다
        self::removeDemo();
        $this->assertSame(404, self::call($admin, 'GET', $query)->status);
        $this->assertSame(200, self::call($admin, 'DELETE', "$query&draft_id={$saved['draft_id']}&row_version={$saved['row_version']}")->status);
    }

    /** 다른 설정에 원래 있던 문제는 저장을 막지 않는다 */
    public function testProblemsOutsideTheDraftDoNotBlock(): void
    {
        $this->needsOpenEditor();
        self::makeDemo('draftDemo', ['route' => ['methods' => [
            'index' => ['category' => 'blank', 'access' => ['USR000'], 'wrongKey' => 1, 'widgets' => []],
            'other' => ['category' => 'blank', 'access' => 'nobody', 'widgets' => [['id' => 'a', 'component' => 'block.none']]],
        ]]], '', 'web');
        $this->saved($this->systemAdmin(), '?class=draftDemo&method=index');
        $this->assertSame(1, self::draftCount());
    }

    public function testScreensThatCannotBeEdited(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        self::writeDemo('config/extra/web/resources/draftPlan.php', "<?php\nreturn ['route' => ['methods' => ['index' => ['access' => 'public', 'widgets' => []]]]];\n");
        foreach ([
            '', '?class=about', '?class=about&method=nothing', '?class=nowhere&method=index', '?class=About&method=index', '?class[]=about&method=index', '?class=../about&method=index', '?class=draftPlan&method=index',
            self::ABOUT.'&platform=admin', '?class=articles&method=index&platform=admin',
        ] as $query) {
            foreach (['GET', 'PUT'] as $method) $this->assertSame(404, self::call($admin, $method, $query)->status, "$method $query");
        }
        $this->assertSame(200, self::call($admin, 'GET', self::ABOUT.'&platform=web')->status);

        $response = self::call($admin, 'GET', '?class=myinfo&method=index');
        $this->assertSame([422, 'no_widgets'], [$response->status, $response->json['errors'][0]['type']], $response->body);
        $this->assertSame(422, self::call($admin, 'PUT', '?class=myinfo&method=index')->status);
    }

    public function testLimits(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $opened = $this->open($admin);
        $text = function (int $count, string $html): array {
            return array_fill(0, $count, ['component' => 'block.text', 'settings' => ['html' => $html]]);
        };
        $this->assertSame(200, self::call($admin, 'PUT', self::ABOUT, self::body($opened, ['widgets' => $text(100, 'a')]))->status);
        $draft = $this->open($admin);
        $this->assertCount(100, array_unique(array_column($draft['screen']['widgets'], 'id')));

        $response = self::call($admin, 'PUT', self::ABOUT, self::body($draft, ['widgets' => $text(101, 'a')]));
        $this->assertSame([422, 'widgets'], [$response->status, $response->json['errors'][0]['param']]);
        $this->assertSame(413, self::call($admin, 'PUT', self::ABOUT, self::body($draft, ['widgets' => $text(1, str_repeat('a', 262144))]))->status);
        // 보낸 것은 작지만 정화하면 커진다
        $this->assertSame(413, self::call($admin, 'PUT', self::ABOUT, self::body($draft, ['widgets' => $text(1, str_repeat('& ', 60000))]))->status);
        $this->assertSame('1', TestDb::value('SELECT row_version FROM tbl_page_draft'));
    }

    public function testDraftIsNotWrittenToTheRequestLog(): void
    {
        $this->needsOpenEditor();
        $before = TestDb::value('SELECT COUNT(*) FROM tbl_rest_logs');
        $this->saved($this->systemAdmin());
        $this->assertSame($before, TestDb::value('SELECT COUNT(*) FROM tbl_rest_logs'));
    }

    /** 마이그레이션은 schema.sql 과 같은 표를 만들고, 다시 실행해도 초안이 남는다 */
    public function testMigrationMatchesSchema(): void
    {
        $schema = TestDb::row('SHOW CREATE TABLE tbl_page_draft')['Create Table'];
        TestDb::exec('DROP TABLE tbl_page_draft');
        $this->runMigration();
        $clean = function (string $sql): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql); };
        $this->assertSame($clean($schema), $clean(TestDb::row('SHOW CREATE TABLE tbl_page_draft')['Create Table']));
        TestDb::exec("INSERT INTO tbl_page_draft (platform, class, method, doc, base_hash, created_id) VALUES ('web', 'a', 'b', '{}', 'c', 1)");
        $this->runMigration();
        $this->assertSame(1, self::draftCount());
    }

    private function runMigration(): void
    {
        $db = TestDb::conn();
        $this->assertTrue($db->multi_query(file_get_contents(FCPATH.self::MIGRATION)), $db->error);
        do {
            if ($result = $db->store_result()) $result->free();
        } while ($db->more_results() && $db->next_result());
        $this->assertSame('', $db->error);
    }

    /** 적용한 초안(page_apply)은 이어 고칠 수 있다: 다음 저장부터 지금 파일에서 시작한 것이 된다. 다른 내용으로 바뀐 파일은 그대로 알린다 */
    public function testAppliedDraftContinues(): void
    {
        $this->needsOpenEditor();
        $upload = '/public/uploads/pageImages/2026/'.str_repeat('a', 32).'.png';
        $copied = '/public/assets/web/img/pages/'.str_repeat('a', 32).'.png';
        $method = ['category' => 'blank', 'access' => 'public', 'seo' => ['title' => '처음'], 'widgets' => []];
        $write = function (array $change) use ($method) {
            self::removeDemo();
            self::makeDemo('demoApplied', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => $change + $method]]], '', 'web');
        };
        // 올린 원본과 page_apply 가 놓은 복사본
        $this->images = [FCPATH.ltrim($upload, '/'), FCPATH.ltrim($copied, '/')];
        if (!is_dir(dirname($this->images[0]))) mkdir(dirname($this->images[0]), 0777, true);
        file_put_contents($this->images[0], self::png());
        $write([]);
        $admin = $this->systemAdmin();
        $query = '?class=demoApplied&method=index';
        $widget = ['id' => 'aaaaaaa', 'component' => 'block.image', 'settings' => ['src' => $upload, 'alt' => '']];
        $draft = self::call($admin, 'PUT', $query, self::body($this->open($admin, $query), ['widgets' => [$widget]]))->json['data'][0];
        $this->assertFalse($draft['is_applied']);

        $write(['seo' => ['title' => '남이 바꿈']]);
        $opened = $this->open($admin, $query);
        $this->assertSame([false, $draft['base_hash']], [$opened['is_applied'], $opened['base_hash']]);
        $saved = self::call($admin, 'PUT', $query, self::body($opened))->json['data'][0];
        $this->assertSame($draft['base_hash'], $saved['base_hash'], '다른 내용이면 처음의 해시를 지킨다');

        // 이름만 같은 다른 이미지는 이 초안을 적용한 것이 아니다
        file_put_contents($this->images[1], 'other');
        $write(['widgets' => [array_replace_recursive($widget, ['settings' => ['src' => $copied]])]]);
        $this->assertFalse($this->open($admin, $query)['is_applied']);

        // 복사한 이미지는 주소가 달라도 같은 것이다
        file_put_contents($this->images[1], Page_image::read(self::png(), 'png')['bytes']);
        $write(['widgets' => [array_replace_recursive($widget, ['settings' => ['src' => $copied]])]]);
        $opened = $this->open($admin, $query);
        $this->assertSame([true, $draft['base_hash']], [$opened['is_applied'], $opened['base_hash']]);
        $stale = self::call($admin, 'PUT', $query, self::body(['row_version' => 1] + $opened));
        $this->assertSame([409, $draft['base_hash']], [$stale->status, TestDb::value('SELECT base_hash FROM tbl_page_draft')]);
        $saved = self::call($admin, 'PUT', $query, self::body($opened, ['seo' => ['title' => '이어서']]))->json['data'][0];
        $this->assertSame([$opened['file_hash'], false, ['title' => '이어서']], [$saved['base_hash'], $saved['is_applied'], $saved['screen']['seo']]);
    }

    /** 이미지 칸이 아닌 글자는 주소처럼 보여도 그대로 견준다. 같다고 하면 저장할 때 해시가 바뀌어 다음 적용이 파일의 변경을 덮는다 */
    public function testTextThatLooksLikeAnImageIsNotApplied(): void
    {
        $this->needsOpenEditor();
        $name = str_repeat('a', 32).'.png';
        $method = ['category' => 'blank', 'access' => 'public', 'seo' => ['title' => '처음'], 'widgets' => []];
        $write = function (string $title) use ($method) {
            self::removeDemo();
            self::makeDemo('demoApplied', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => ['seo' => ['title' => $title]] + $method]]], '', 'web');
        };
        $write('처음');
        $admin = $this->systemAdmin();
        $query = '?class=demoApplied&method=index';
        $draft = self::call($admin, 'PUT', $query, self::body($this->open($admin, $query), ['seo' => ['title' => "/public/uploads/pageImages/2026/$name"]]))->json['data'][0];
        $write("/public/assets/web/img/pages/$name");
        $opened = $this->open($admin, $query);
        $this->assertFalse($opened['is_applied']);
        $saved = self::call($admin, 'PUT', $query, self::body($opened))->json['data'][0];
        $this->assertSame($draft['base_hash'], $saved['base_hash']);
    }
}
