<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';
require_once __DIR__.'/../support/ImageFiles.php';
require_once __DIR__.'/../support/PageCli.php';
require_once APPPATH.'libraries/Page_publish.php';

/**
 * 시각 빌더의 고객사 단계: 편집 권한, 저장, 게시·이력·되돌리기, 방문자 화면 (빌더-290, docs/builder/v6-visual-builder.md 3-6·4장).
 * 운영에서도 열리는 단계라 두 환경에서 모두 돈다
 */
class PagePublishTest extends ApiTestCase
{
    use DemoResource;
    use ImageFiles;
    use PageCli;

    private const ENV = ['PAGE_EDITOR' => 'publish'];
    private const SCREEN = '?class=pubdemo&method=index';
    private const EDITOR = 'USR001';
    private const TABLE_SQL = 'docs/migrations/2026-12-25-page-publish.sql';
    private const MENU_SQL = 'docs/migrations/2026-12-25-page-editor-menu.sql';

    protected function setUp(): void
    {
        parent::setUp();
        TestDb::exec('DELETE FROM tbl_page_draft');
        TestDb::exec('DELETE FROM tbl_page_publish');
        self::makePubdemo();
        self::addDemoMenu('pageEditor');
        self::$demoClasses[] = 'pageEditor';
    }

    protected function tearDown(): void
    {
        self::removeDemo();
        foreach (glob(FCPATH.'public/uploads/pageImages/*/*') ?: [] as $image) unlink($image);
        TestDb::exec("DELETE FROM tbl_file WHERE file_link LIKE 'public/uploads/pageImages/%'");
        TestDb::exec('DELETE FROM tbl_page_draft');
        TestDb::exec('DELETE FROM tbl_page_publish');
    }

    private static function makePubdemo(string $title = '파일제목'): void
    {
        $page = function (array $more = []) use ($title): array {
            return $more + ['category' => 'blank', 'access' => 'public', 'seo' => ['title' => '시험'], 'sections' => [['id' => 'top']], 'widgets' => [
                ['id' => 'text001', 'component' => 'block.text', 'section' => 'top', 'settings' => ['title' => $title, 'html' => '<p>파일글</p>']],
                ['id' => 'butt001', 'component' => 'block.button', 'section' => 'top', 'settings' => ['text' => '파일버튼', 'url' => '/about']],
            ]];
        };
        self::makeDemo('pubdemo', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
            'index' => $page(), 'other' => $page(), 'closed' => $page(['access' => ['USR000']]),
        ]]], '', 'web');
    }

    /** 설정 파일만 다시 쓴다 (배포로 바뀐 것) */
    private static function deploy(string $title): void
    {
        self::deployWidgets(function (array $widgets) use ($title): array {
            $widgets[0]['settings']['title'] = $title;
            return $widgets;
        });
    }

    private static function deployWidgets(callable $change): void
    {
        $file = APPPATH.'config/extra/web/resources/pubdemo.php';
        $config = include $file;
        $config['route']['methods']['index']['widgets'] = $change($config['route']['methods']['index']['widgets']);
        file_put_contents($file, "<?php\nreturn ".var_export($config, true).";\n");
    }

    /** 이미지와 카드가 있는 화면 */
    private static function addImageBlocks(): void
    {
        self::deployWidgets(function (array $widgets): array {
            return array_merge($widgets, [
                ['id' => 'imag001', 'component' => 'block.image', 'settings' => ['src' => '/public/assets/web/img/sample.svg', 'alt' => '파일그림']],
                ['id' => 'card001', 'component' => 'block.repeat', 'settings' => ['items' => [['title' => '파일카드']]]],
            ]);
        });
    }

    /** @param array $change [블록 차례 => 바꿀 값들] */
    private static function change(array $opened, array $change): array
    {
        $screen = $opened['screen'];
        foreach ($change as $index => $settings) $screen['widgets'][$index]['settings'] = $settings + $screen['widgets'][$index]['settings'];
        return self::body($opened, [], $screen);
    }

    private static function upload(ApiClient $client, string $query = self::SCREEN, string $name = 'a.png'): ApiResponse
    {
        $body = "--line\r\nContent-Disposition: form-data; name=\"image\"; filename=\"$name\"\r\nContent-Type: image/png\r\n\r\n".self::png()."\r\n--line--\r\n";
        return $client->request('POST', "/api/pageImages$query", [], self::ENV, ['Origin: '.ApiClient::base(), 'Content-Type: multipart/form-data; boundary=line'], $body);
    }

    private function editor(string $auth = '001000', string $grade = self::EDITOR): ApiClient
    {
        self::grant($grade, 'pageEditor', $auth);
        return $this->login(self::makeUser($grade)[0]);
    }

    private static function call(ApiClient $client, string $method, string $api = 'pageDrafts', array $body = [], string $query = self::SCREEN, array $env = self::ENV, ?array $headers = null): ApiResponse
    {
        return $client->request($method, "/api/$api$query", $body, $env, $headers ?? ['Origin: '.ApiClient::base(), 'Content-Type: application/json']);
    }

    private function ok(ApiResponse $response, int $status = 200): array
    {
        $this->assertSame($status, $response->status, $response->body);
        return $response->json['data'][0];
    }

    private function open(ApiClient $client, string $query = self::SCREEN): array
    {
        return $this->ok(self::call($client, 'GET', 'pageDrafts', [], $query));
    }

    /** @param array $settings 첫 블록에서 바꿀 값 */
    private static function body(array $opened, array $settings = [], array $screen = []): array
    {
        $screen += $opened['screen'];
        if ($settings) $screen['widgets'][0]['settings'] = $settings + $screen['widgets'][0]['settings'];
        return array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash', 'published_id'])) + ['screen' => $screen];
    }

    private function save(ApiClient $client, array $settings, string $query = self::SCREEN): array
    {
        return $this->ok(self::call($client, 'PUT', 'pageDrafts', self::body($this->open($client, $query), $settings), $query));
    }

    private static function publishBody(array $draft, array $more = []): array
    {
        return $more + array_intersect_key($draft, array_flip(['draft_id', 'row_version', 'base_hash', 'published_id']));
    }

    private function publish(ApiClient $client, array $settings, string $memo = '', string $query = self::SCREEN): array
    {
        return $this->ok(self::call($client, 'POST', 'pagePublishes', self::publishBody($this->save($client, $settings, $query), ['memo' => $memo]), $query), 201);
    }

    private static function page(string $path = '/pubdemo', array $env = self::ENV, ?ApiClient $client = null): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], $env, ['X-Requested-With: none']);
    }

    private function assertShows(string $title, string $path = '/pubdemo', array $env = self::ENV): void
    {
        $page = self::page($path, $env);
        $this->assertSame(200, $page->status, $page->body);
        $this->assertStringNotContainsString('A PHP Error', $page->body);
        $this->assertMatchesRegularExpression('~<h2[^>]*>\s*'.preg_quote($title, '~').'\s*</h2>~', $page->body, $title);
    }

    private static function counts(): array
    {
        return [(int)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'), (int)TestDb::value('SELECT COUNT(*) FROM tbl_page_publish')];
    }

    private static function insert(string $doc, string $method = 'index'): void
    {
        TestDb::exec("INSERT INTO tbl_page_publish (platform, class, method, doc, created_id) VALUES ('web', 'pubdemo', '$method', '".TestDb::esc($doc)."', 1)");
    }

    private static function strip(string $html): string
    {
        return preg_replace('~nonce="[^"]*"~', '', $html);
    }

    private function runSql(string $file): void
    {
        $db = TestDb::conn();
        $this->assertTrue($db->multi_query(file_get_contents(FCPATH.$file)), $db->error);
        do {
            if ($result = $db->store_result()) $result->free();
        } while ($db->more_results() && $db->next_result());
        $this->assertSame('', $db->error);
    }

    /* 게시 */

    public function testPublishHistoryRestore(): void
    {
        $file = file_get_contents(APPPATH.'config/extra/web/resources/pubdemo.php');
        $editor = $this->editor();
        $before = self::strip(self::page()->body);
        $this->assertSame($before, self::strip(self::page('/pubdemo', ['PAGE_EDITOR' => ''])->body), '게시한 것이 없으면 편집기가 닫힌 것과 같은 HTML');

        $opened = $this->open($editor);
        $this->assertSame([null, 0, false], [$opened['draft_id'], $opened['published_id'], $opened['is_other_stage']]);
        $draft = $this->save($editor, ['title' => '초안제목', 'align' => 'center']);
        $this->assertSame($before, self::strip(self::page()->body), '게시하기 전에는 그대로');
        $this->assertStringContainsString('초안제목', self::page('/pubdemo?draft='.$draft['draft_id'], self::ENV, $editor)->body);
        $this->assertStringNotContainsString('초안제목', self::page('/pubdemo?draft='.$draft['draft_id'])->body);

        $first = $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft, ['memo' => ' 첫 게시 '])), 201);
        $this->assertSame([null, '초안제목'], [$first['draft_id'], $first['screen']['widgets'][0]['settings']['title']]);
        $this->assertSame([0, 1], self::counts(), '초안은 지워진다');
        $this->assertShows('초안제목');
        $fragment = (new ApiClient())->request('GET', '/pubdemo/fragment/index/text001', [], self::ENV);
        $this->assertStringContainsString('초안제목', $fragment->body);
        $doc = json_decode(TestDb::value('SELECT doc FROM tbl_page_publish'), true);
        $this->assertSame(['title' => ['value' => '초안제목', 'base' => '파일제목'], 'align' => ['value' => 'center', 'base' => null]], $doc['widgets']['text001']);

        $second = $this->publish($editor, ['title' => '둘째제목']);
        $this->assertShows('둘째제목');
        $history = $this->ok(self::call($editor, 'GET', 'pagePublishes'));
        $this->assertSame([[$second['published_id'], true, 2, '', '시험'], [$first['published_id'], false, 2, '첫 게시', '시험']], array_map(function ($row) {
            return [$row['publish_id'], $row['is_current'], $row['changes'], $row['memo'], $row['name']];
        }, $history['versions']));
        $this->assertNull($history['next']);

        $draft = $this->save($editor, ['title' => '고치던 것']);
        $restored = $this->ok(self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => $first['published_id'], 'published_id' => $second['published_id']]), 201);
        $this->assertSame([$draft['draft_id'], '고치던 것'], [$restored['draft_id'], $restored['screen']['widgets'][0]['settings']['title']], '고치던 초안은 남는다');
        $this->assertShows('초안제목');
        $original = $this->ok(self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => $restored['published_id'], 'memo' => '처음으로']), 201);
        $this->assertSame($before, self::strip(self::page()->body), '처음 디자인');
        $this->assertSame([1, 4], self::counts(), '이력은 지워지지 않는다');
        $this->assertNull(TestDb::value("SELECT doc FROM tbl_page_publish WHERE publish_id = {$original['published_id']}"));
        $this->assertSame($file, file_get_contents(APPPATH.'config/extra/web/resources/pubdemo.php'));
    }

    /** 답을 잃은 저장을 알아보는 번호는 초안에만 있고 게시한 값에는 들어가지 않는다 */
    public function testSaveIdStaysInTheDraft(): void
    {
        $editor = $this->editor();
        $id = 'abc123def456';
        $draft = $this->ok(self::call($editor, 'PUT', 'pageDrafts', ['save_id' => $id] + self::body($this->open($editor), ['title' => '번호'])));
        $this->assertSame([$id, $id], [$draft['save_id'], $this->open($editor)['save_id']]);
        $published = $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft)), 201);
        $this->assertNull($published['save_id']);
        $this->assertStringNotContainsString($id, TestDb::value('SELECT doc FROM tbl_page_publish ORDER BY publish_id DESC LIMIT 1'));
        $this->assertShows('번호');
    }

    /** 편집기를 닫거나 개발자 단계로 바꾸면 파일 값이 나온다. 행은 남는다 */
    public function testPublishedValuesAreShownOnlyInThePublishStage(): void
    {
        $this->publish($this->editor(), ['title' => '게시제목']);
        $this->assertShows('게시제목');
        foreach (['', 'file', 'PUBLISH'] as $mode) $this->assertShows('파일제목', '/pubdemo', ['PAGE_EDITOR' => $mode]);
        $this->assertShows('파일제목', '/pubdemo/other');
        $this->assertSame([0, 1], self::counts());
    }

    public function testCustomerValueWinsAfterDeploy(): void
    {
        $editor = $this->editor();
        $this->publish($editor, ['title' => '고객제목']);
        $draft = $this->save($editor, ['html' => '<p>고객글</p>']);
        self::deploy('개발자제목');
        $this->assertShows('고객제목');

        // 열어 둔 편집 화면은 새로 읽어야 한다. 초안은 새 파일 위에서 이어진다
        foreach ([self::call($editor, 'PUT', 'pageDrafts', self::body($draft, ['align' => 'end'])), self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft))] as $response) {
            $this->assertSame([409, 'file_changed'], [$response->status, $response->json['errors'][0]['type']], $response->body);
        }
        $opened = $this->open($editor);
        $this->assertSame([$draft['draft_id'], '고객제목', '<p>고객글</p>'], [$opened['draft_id'], $opened['screen']['widgets'][0]['settings']['title'], $opened['screen']['widgets'][0]['settings']['html']]);
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($opened)), 201);
        $doc = json_decode(TestDb::value('SELECT doc FROM tbl_page_publish ORDER BY publish_id DESC LIMIT 1'), true);
        $this->assertSame('파일제목', $doc['widgets']['text001']['title']['base'], '고칠 때의 파일 값');
    }

    private static function choose(ApiClient $client, array $opened, string $id, string $name, string $action, array $more = []): ApiResponse
    {
        return self::call($client, 'PUT', 'pageDrafts', $more + array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash', 'published_id'])) + ['choice' => ['id' => $id, 'name' => $name, 'action' => $action]]);
    }

    private static function driftTypes(array $opened): array
    {
        return array_column($opened['drift'], 'type', 'name');
    }

    private static function latestDoc(): ?array
    {
        return json_decode((string)TestDb::value('SELECT doc FROM tbl_page_publish ORDER BY publish_id DESC LIMIT 1'), true);
    }

    /** 배포로 같은 값이 바뀜 → 알림 → 유지·새 원본 → 게시해야 방문자에게 반영된다 */
    public function testChoosingAfterDeploy(): void
    {
        $editor = $this->editor();
        $published = $this->publish($editor, ['title' => '고객제목', 'align' => 'center']);
        $this->assertSame([], $published['drift']);
        self::deploy('개발자제목');
        $opened = $this->open($editor);
        $this->assertSame([['id' => 'text001', 'name' => 'title', 'type' => 'changed', 'value' => '고객제목', 'base' => '파일제목', 'file' => '개발자제목', 'message' => '']], $opened['drift']);
        $this->assertSame([0, 1], self::counts(), '여는 것만으로는 아무것도 저장하지 않는다');
        $badge = '확인할 값 1개';
        $list = function () use ($editor): string { return self::page('/admin/pageEditor', self::ENV, $editor)->body; };
        $this->assertSame(1, substr_count($list(), $badge));

        // 유지
        $kept = $this->ok(self::choose($editor, $opened, 'text001', 'title', 'keep'));
        $this->assertSame([[], '고객제목', $published['published_id']], [$kept['drift'], $kept['screen']['widgets'][0]['settings']['title'], $kept['published_id']]);
        $this->assertStringNotContainsString($badge, $list());
        $this->assertSame('파일제목', self::latestDoc()['widgets']['text001']['title']['base'], '게시하기 전에는 초안에만');
        $this->assertSame(422, self::choose($editor, $kept, 'text001', 'title', 'keep')->status, '이미 고른 값');
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($kept)), 201);
        $this->assertSame(['value' => '고객제목', 'base' => '개발자제목'], self::latestDoc()['widgets']['text001']['title']);
        $this->assertSame([], $this->open($editor)['drift'], '다시 열어도 나오지 않는다');
        $this->assertShows('고객제목');

        // 새 원본. 초안이 있는 채로 또 배포했다
        $draft = $this->save($editor, ['html' => '<p>고객글</p>']);
        self::deploy('둘째배포');
        $this->assertSame([409, 'file_changed'], [($response = self::choose($editor, $draft, 'text001', 'title', 'discard'))->status, $response->json['errors'][0]['type']]);
        $opened = $this->open($editor);
        $this->assertSame(['title' => 'changed'], self::driftTypes($opened));
        $next = $this->ok(self::choose($editor, $opened, 'text001', 'title', 'discard'));
        $this->assertSame([[], '둘째배포', 'center', '<p>고객글</p>'], [$next['drift'], ...array_values(array_replace(['title' => 0, 'align' => 0, 'html' => 0], array_intersect_key($next['screen']['widgets'][0]['settings'], ['title' => 0, 'align' => 0, 'html' => 0])))]);
        $this->assertShows('고객제목');
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($next)), 201);
        $this->assertShows('둘째배포');
        $this->assertSame(['align', 'html'], array_keys(self::latestDoc()['widgets']['text001']));
    }

    /** 나오지 않는 값은 버릴 때까지 남고, 하나씩 버린다. 모두 버리면 파일 그대로를 게시한 것이 된다 */
    public function testDiscardingValuesThatAreNotShown(): void
    {
        $value = ['value' => '옛 값', 'base' => null];
        self::insert(json_encode(['widgets' => ['gone001' => ['title' => $value], 'text001' => ['level' => ['value' => 'h9', 'base' => null]], 'butt001' => ['name' => $value]]]));
        $editor = $this->editor();
        $opened = $this->open($editor);
        $this->assertSame(['title' => 'gone', 'level' => 'invalid', 'name' => 'closed'], self::driftTypes($opened));
        $draft = $this->save($editor, ['title' => '고침']);
        $this->assertCount(3, $draft['drift'], '다른 값을 고쳐도 저절로 지워지지 않는다');
        foreach ([['gone001', 'title'], ['text001', 'level'], ['butt001', 'name']] as [$id, $name]) {
            $this->assertSame([422, 'choice.action'], [($response = self::choose($editor, $draft, $id, $name, 'keep'))->status, $response->json['errors'][0]['param']]);
        }
        foreach ([['gone001', 'title', 2], ['text001', 'level', 1], ['butt001', 'name', 0]] as [$id, $name, $left]) {
            $draft = $this->ok(self::choose($editor, $draft, $id, $name, 'discard'));
            $this->assertCount($left, $draft['drift']);
        }
        $draft = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::body($draft, ['title' => '파일제목'])));
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft)), 201);
        $this->assertNull(self::latestDoc());
    }

    /** 파일에 적었던 id 를 지웠는데 순서로 붙은 id 와 글자가 같다 */
    public function testIdRemovedFromTheFile(): void
    {
        $file = APPPATH.'config/extra/web/resources/pubdemo.php';
        $write = function (array $id) use ($file): void {
            $config = include $file;
            $config['route']['methods']['index']['widgets'][0] = $id + ['component' => 'block.text', 'settings' => ['title' => '파일제목']];
            file_put_contents($file, "<?php\nreturn ".var_export($config, true).";\n");
        };
        $write(['id' => 'text-1']);
        $editor = $this->editor();
        $this->assertSame([], $this->publish($editor, ['title' => '고객제목'])['drift']);
        $write([]);
        $opened = $this->open($editor);
        $this->assertSame(['title' => 'position'], self::driftTypes($opened));
        $this->assertShows('고객제목');
        $this->assertStringContainsString('확인할 값 1개', self::page('/admin/pageEditor', self::ENV, $editor)->body);
        $this->assertSame(422, self::choose($editor, $opened, 'text-1', 'title', 'keep')->status);
        $this->assertSame([], $this->ok(self::choose($editor, $opened, 'text-1', 'title', 'discard'))['drift']);
    }

    /** 브라우저는 어느 값을 어떻게 할지만 보낸다 */
    public function testWrongChoicesAreRefused(): void
    {
        $editor = $this->editor();
        $this->publish($editor, ['title' => '고객제목', 'align' => 'center']);
        self::deploy('개발자제목');
        $opened = $this->open($editor);
        $refused = function (ApiResponse $response, string $name): void { $this->assertSame(422, $response->status, "$name {$response->body}"); };
        // 어긋나지 않은 값, 고치지 않은 값, 바꿀 수 없는 칸, 없는 블록, 다른 화면에나 있을 이름
        foreach ([['text001', 'align'], ['text001', 'html'], ['text001', 'resource'], ['butt001', 'url'], ['nothing', 'title'], ['', '']] as [$id, $name]) {
            foreach (['keep', 'discard'] as $action) $refused(self::choose($editor, $opened, $id, $name, $action), "$id.$name $action");
        }
        $refused(self::choose($editor, $opened, 'text001', 'title', 'remove'), '모르는 동작');
        $right = ['id' => 'text001', 'name' => 'title', 'action' => 'keep'];
        foreach ([$right + ['base' => 'x'], $right + ['value' => 'x'], ['id' => 1] + $right, ['name' => ['title']] + $right, ['id' => 'text001'], [], 'keep', [$right]] as $choice) $refused(self::choose($editor, $opened, '', '', '', ['choice' => $choice]), json_encode($choice));
        $refused(self::choose($editor, $opened, 'text001', 'title', 'keep', ['screen' => $opened['screen']]), '화면과 함께');
        $refused(self::choose($editor, $opened, 'text001', 'title', 'keep', ['base_hash' => null]), '해시 없음');
        $this->assertSame([0, 1], self::counts());
        // 개발자 단계에는 없다
        $admin = $this->systemAdmin();
        $response = self::call($admin, 'PUT', 'pageDrafts', ['draft_id' => null, 'row_version' => 0, 'base_hash' => $opened['base_hash'], 'choice' => $right], self::SCREEN, ['PAGE_EDITOR' => 'file']);
        $this->assertSame(self::devMode() ? 422 : 404, $response->status, $response->body);
        $this->assertSame([0, 1], self::counts());
    }

    public function testChoosingIsGuardedLikeSaving(): void
    {
        $one = $this->editor();
        $this->publish($one, ['title' => '고객제목']);
        self::deploy('개발자제목');
        $opened = $this->open($one);
        $two = $this->login(self::makeUser(self::EDITOR)[0]);
        $type = function (ApiResponse $response): array { return [$response->status, $response->json['errors'][0]['type'] ?? '']; };
        foreach (['비로그인' => new ApiClient(), '회원' => $this->login(self::makeUser('USR010')[0]), '권한 없는 관리자' => $this->login(self::makeUser('USR002')[0])] as $name => $client) $this->assertSame(404, self::choose($client, $opened, 'text001', 'title', 'keep')->status, $name);
        $body = array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash', 'published_id'])) + ['choice' => ['id' => 'text001', 'name' => 'title', 'action' => 'keep']];
        $this->assertSame(404, self::call($one, 'PUT', 'pageDrafts', $body, '?class=pubdemo&method=closed')->status);
        foreach ([['Content-Type: application/json'], ['Origin: http://evil.example', 'Content-Type: application/json']] as $headers) $this->assertSame(403, self::call($one, 'PUT', 'pageDrafts', $body, self::SCREEN, self::ENV, $headers)->status);
        $this->assertSame([409, 'published'], $type(self::choose($one, $opened, 'text001', 'title', 'keep', ['published_id' => 0])));
        $this->assertSame([0, 1], self::counts());

        $draft = $this->ok(self::choose($two, $opened, 'text001', 'title', 'discard'));
        $this->assertSame([409, 'conflict'], $type(self::choose($one, $opened, 'text001', 'title', 'keep')), '다른 사람이 먼저 골랐다');
        $this->assertSame([409, 'conflict'], $type(self::choose($one, ['row_version' => 9] + $draft, 'text001', 'title', 'keep')));
    }

    /** 배포한 뒤 부르는 명령. 읽기만 한다 */
    public function testOverridesCommand(): void
    {
        $run = function (string $arguments = 'web', array $more = self::ENV): array { return self::cli("page_overrides $arguments", getenv('TEST_CI_ENV') ?: 'development', $more); };
        [$code, $output] = $run();
        $this->assertSame([0, true], [$code, strpos($output, 'OK: nothing to review (0 published screens)') !== false], $output);

        $editor = $this->editor();
        $this->publish($editor, ['title' => "고객제목", 'align' => 'center']);
        $this->publish($editor, ['title' => '다른화면'], '', '?class=pubdemo&method=other');
        $this->assertSame(0, $run()[0]);
        self::deploy('개발자제목');
        [$code, $output] = $run();
        $this->assertSame(2, $code, $output);
        $this->assertStringContainsString('pubdemo/index text001.title [changed]', $output);
        $this->assertStringContainsString('published : "고객제목"', $output);
        $this->assertStringContainsString('file      : "파일제목" -> "개발자제목"', $output);
        $this->assertStringContainsString('1 to review in /admin/pageEditor (2 published screens)', $output);
        $this->assertStringNotContainsString('PAGE_EDITOR is not publish', $output);
        // 초안에서 고른 것은 아직 게시한 것이 아니다
        $this->ok(self::choose($editor, $this->open($editor), 'text001', 'title', 'keep'));
        $before = [TestDb::row('SELECT * FROM tbl_page_draft'), self::counts()];
        $this->assertSame(2, $run()[0]);
        $this->assertSame($before, [TestDb::row('SELECT * FROM tbl_page_draft'), self::counts()]);
        [$code, $output] = $run('web', ['PAGE_EDITOR' => '']);
        $this->assertSame([2, true], [$code, strpos($output, 'PAGE_EDITOR is not publish') !== false], $output);

        // 모든 상황. 마지막 행만 보고, 표의 글자가 터미널을 바꾸거나 줄을 꾸며 내지 못한다
        $evil = "\e[31m빨강\u{202E}\u{9b}\nOK: nothing to review";
        self::insert(json_encode(['widgets' => ["gone\e[2J\n" => ['title' => ['value' => $evil, 'base' => null]], 'text001' => ['level' => ['value' => $evil, 'base' => null]], 'butt001' => ['name' => ['value' => '/b', 'base' => '/about']]]]));
        self::insert('{', 'other');
        self::insert(json_encode(['widgets' => ['text001' => ['title' => ['value' => 'x', 'base' => null]]]]), 'removed');
        [$code, $output] = $run();
        $this->assertSame(2, $code, $output);
        foreach (['[gone]', '[invalid]', '[closed]', 'pubdemo/other [unreadable]', 'note : pubdemo/removed is no longer an editable page - 1 published', '4 to review'] as $text) $this->assertStringContainsString($text, $output);
        $this->assertStringNotContainsString('[changed]', $output);
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x09\x0B-\x1F\x7F]|\x{202E}|\x{9B}/u', $output);
        $this->assertSame(0, preg_match('/^OK/m', $output), $output);

        // 없어진 화면만 남으면 멈추지 않는다. 고를 길이 없다
        TestDb::exec("DELETE FROM tbl_page_publish WHERE method <> 'removed'");
        [$code, $output] = $run();
        $this->assertSame([0, true], [$code, strpos($output, 'no longer an editable page') !== false], $output);
        self::insert('{', 'removed');
        [$code, $output] = $run();
        $this->assertSame([0, true], [$code, strpos($output, 'pubdemo/removed is no longer an editable page - the published values cannot be read') !== false], $output);
    }

    /** 확인하지 못한 것은 "없음"(0)도 "있음"(2)도 아니다 */
    public function testOverridesCommandThatCannotRead(): void
    {
        $env = getenv('TEST_CI_ENV') ?: 'development';
        foreach (['', 'admin', 'x'] as $flag) $this->assertSame(1, self::cli("page_overrides $flag", $env, self::ENV)[0], $flag);
        TestDb::exec('RENAME TABLE tbl_page_publish TO tbl_page_publish_away');
        try {
            [$code, $output] = self::cli('page_overrides web', $env, self::ENV);
        } finally {
            TestDb::exec('RENAME TABLE tbl_page_publish_away TO tbl_page_publish');
        }
        $this->assertSame([1, true], [$code, strpos($output, 'ERROR: the published values cannot be read') !== false], $output);
        [$code, $output] = self::cli('page_overrides web', $env, self::ENV + ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);
        $this->assertNotContains($code, [0, 2], $output);
        $this->assertStringNotContainsString('nothing to review', $output);

        // 분할형과 겹친 통합형은 운영에서 로그만 남기고 빠진다. 그 화면을 없어진 것으로 보고 0 으로 답하지 않는다
        file_put_contents($file = APPPATH.'config/extra/web/resources/notices.php', "<?php\nreturn ['form' => []];\n");
        try {
            [$code, $output] = self::cli('page_overrides web', $env, self::ENV);
        } finally {
            unlink($file);
        }
        $this->assertNotContains($code, [0, 2], $output);
        $this->assertStringNotContainsString('nothing to review', $output);
    }

    public function testConflicts(): void
    {
        $one = $this->editor();
        $two = $this->login(self::makeUser(self::EDITOR)[0]);
        $stale = $this->open($two);
        $first = $this->publish($one, ['title' => '먼저']);
        $type = function (ApiResponse $response): array { return [$response->status, $response->json['errors'][0]['type'] ?? '']; };
        $this->assertSame([409, 'published'], $type(self::call($two, 'PUT', 'pageDrafts', self::body($stale, ['title' => '나중']))));

        $draft = $this->save($two, ['title' => '나중']);
        $this->assertSame([409, 'published'], $type(self::call($two, 'POST', 'pagePublishes', ['published_id' => 0] + self::publishBody($draft))));
        $this->assertSame([409, 'published'], $type(self::call($two, 'PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => 0])));
        $this->assertSame([409, 'conflict'], $type(self::call($two, 'POST', 'pagePublishes', ['row_version' => 9] + self::publishBody($draft))));
        $this->assertSame([409, 'conflict'], $type(self::call($two, 'PUT', 'pageDrafts', self::body(['draft_id' => null, 'row_version' => 0] + $draft))));
        $this->assertSame([422, 'same'], $type(self::call($two, 'PUT', 'pagePublishes', ['publish_id' => $first['published_id'], 'published_id' => $first['published_id']])));
        $same = $this->ok(self::call($two, 'PUT', 'pageDrafts', self::body($draft, ['title' => '먼저'])));
        $this->assertSame([422, 'same'], $type(self::call($two, 'POST', 'pagePublishes', self::publishBody($same))));
        $this->assertSame([1, 1], self::counts());
    }

    public function testHistoryPagesAndOtherScreens(): void
    {
        $editor = $this->editor();
        for ($i = 1; $i <= 23; $i++) self::insert(json_encode(['widgets' => ['text001' => ['title' => ['value' => "제목$i", 'base' => null]]]]));
        self::insert('{"widgets":{}}', 'other');
        $other = (int)TestDb::conn()->insert_id;
        $page = $this->ok(self::call($editor, 'GET', 'pagePublishes'));
        $this->assertCount(20, $page['versions']);
        $rest = $this->ok(self::call($editor, 'GET', 'pagePublishes', [], self::SCREEN.'&before='.$page['next']));
        $this->assertSame([3, null], [count($rest['versions']), $rest['next']]);
        $this->assertNotContains($other, array_column(array_merge($page['versions'], $rest['versions']), 'publish_id'));
        foreach (['x', '-1', '1 OR 1'] as $before) $this->assertSame(422, self::call($editor, 'GET', 'pagePublishes', [], self::SCREEN.'&before='.urlencode($before))->status);

        $latest = $page['versions'][0]['publish_id'];
        foreach ([$other, 999999999, 0, '1', [1]] as $id) $this->assertSame(422, self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => $id, 'published_id' => $latest])->status, json_encode($id));
        foreach ([str_repeat('가', 256), "a\nb", ['x']] as $memo) $this->assertSame(422, self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => $latest, 'memo' => $memo])->status);
        $this->ok(self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => $latest, 'memo' => str_repeat('가', 255)]), 201);
    }

    /* 권한 */

    /** 화면만이 아니라 API 를 바로 불러도 없는 주소와 같고 아무것도 바뀌지 않는다 */
    public function testPeopleWithoutPermissionAreRefused(): void
    {
        $editor = $this->editor();
        $published = $this->publish($editor, ['title' => '게시제목']);
        $draft = $this->save($editor, ['title' => '초안']);
        $clients = ['비로그인' => new ApiClient(), '회원' => $this->login(self::makeUser('USR010')[0]), '메뉴 권한 없는 관리자' => $this->login(self::makeUser('USR002')[0])];
        // 회원 등급에 메뉴 권한이 잘못 들어가도 관리자 화면에 들어갈 수 없는 등급이다
        self::grant('USR010', 'pageEditor', '111111');
        $before = [TestDb::row('SELECT * FROM tbl_page_draft'), self::counts()];
        $check = function (ApiClient $client, string $name) use ($draft, $published, $before) {
            foreach ([
                ['GET', 'pageDrafts', []], ['PUT', 'pageDrafts', self::body($draft, ['title' => '침입'])], ['DELETE', 'pageDrafts', []],
                ['GET', 'pagePublishes', []], ['POST', 'pagePublishes', self::publishBody($draft)], ['PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => $published['published_id']]],
            ] as [$method, $api, $body]) {
                $query = self::SCREEN.($method === 'DELETE' ? "&draft_id={$draft['draft_id']}&row_version={$draft['row_version']}" : '');
                $response = self::call($client, $method, $api, $body, $query);
                $this->assertSame([404, 'API_NOT_EXIST'], [$response->status, $response->json['errors'][0]['type'] ?? ''], "$name $method $api {$response->body}");
            }
            $this->assertNotSame(200, self::page('/admin/pageEditor', self::ENV, $client)->status, $name);
            $this->assertStringNotContainsString('초안', self::page('/pubdemo?draft='.$draft['draft_id'], self::ENV, $client)->body, $name);
            $this->assertSame($before, [TestDb::row('SELECT * FROM tbl_page_draft'), self::counts()], $name);
        };
        foreach ($clients as $name => $client) $check($client, $name);

        // 열어 둔 뒤에 권한이 바뀐 사람. 조회만 있는 권한, 기본 권한에 수정이 없는 메뉴, 숨긴 메뉴, 쓰지 않는 메뉴, 시스템 관리자 전용 메뉴
        $menu = self::menuId('pageEditor');
        foreach ([
            ["UPDATE tbl_menu_auth SET menu_auth = '110111' WHERE menu_id = $menu", "UPDATE tbl_menu_auth SET menu_auth = '001000' WHERE menu_id = $menu"],
            ["UPDATE tbl_menu SET base_auth = '110111' WHERE menu_id = $menu", "UPDATE tbl_menu SET base_auth = '001000' WHERE menu_id = $menu"],
            ["UPDATE tbl_menu_auth SET is_show = 0 WHERE menu_id = $menu", "UPDATE tbl_menu_auth SET is_show = 1 WHERE menu_id = $menu"],
            ["UPDATE tbl_menu SET is_use = 0 WHERE menu_id = $menu", "UPDATE tbl_menu SET is_use = 1 WHERE menu_id = $menu"],
            ["UPDATE tbl_menu SET is_super = 1 WHERE menu_id = $menu", "UPDATE tbl_menu SET is_super = 0 WHERE menu_id = $menu"],
        ] as [$close, $open]) {
            TestDb::exec($close);
            $check($editor, $close);
            TestDb::exec($open);
            $this->assertSame(200, self::call($editor, 'GET')->status, $open);
        }
    }

    public function testOtherSitesCannotPublish(): void
    {
        $editor = $this->editor();
        $draft = $this->save($editor, ['title' => '초안']);
        foreach ([['Content-Type: application/json'], ['Origin: http://evil.example', 'Content-Type: application/json']] as $headers) {
            foreach (['POST' => self::publishBody($draft), 'PUT' => ['publish_id' => null, 'published_id' => 0]] as $method => $body) {
                $this->assertSame(403, self::call($editor, $method, 'pagePublishes', $body, self::SCREEN, self::ENV, $headers)->status);
            }
        }
        $this->assertSame([1, 0], self::counts());
    }

    public function testPublishApiIsClosedInOtherStages(): void
    {
        $admin = $this->systemAdmin();
        foreach (['', 'file', 'PUBLISH', '1'] as $mode) {
            foreach (['GET', 'POST', 'PUT', 'DELETE'] as $method) $this->assertSame(404, self::call($admin, $method, 'pagePublishes', [], self::SCREEN, ['PAGE_EDITOR' => $mode])->status, "$mode $method");
        }
        // 고객사 단계에 없는 것: 사이트 공통 모양, 그 밖의 빌더 주소
        $this->assertSame(404, self::call($admin, 'GET', 'siteDrafts')->status);
        $this->assertSame(404, self::call($admin, 'DELETE', 'pagePublishes')->status);
        $this->assertSame(404, $admin->request('GET', '/api/pagePublishes/1'.self::SCREEN, [], self::ENV)->status);
    }

    /** 여는 등급을 정한 화면은 권한이 있어도 그 등급과 시스템 관리자만 */
    public function testScreensForOtherGradesAreHidden(): void
    {
        $query = '?class=pubdemo&method=closed';
        $editor = $this->editor();
        foreach (['pageDrafts', 'pagePublishes'] as $api) $this->assertSame(404, self::call($editor, 'GET', $api, [], $query)->status);
        $list = self::page('/admin/pageEditor', self::ENV, $editor);
        $this->assertStringContainsString('class=pubdemo&amp;method=index', $list->body);
        $this->assertStringNotContainsString('method=closed', $list->body);
        $this->assertSame(404, self::page('/admin/pageEditor'.$query, self::ENV, $editor)->status);

        $admin = $this->systemAdmin();
        $draft = $this->save($admin, ['title' => '관리자초안'], $query);
        // 지우기도 조회·저장과 같은 404. 설정에서 사라진 화면의 초안은 여는 등급을 알 수 없어 시스템 관리자만 버린다
        $target = "&draft_id={$draft['draft_id']}&row_version={$draft['row_version']}";
        $this->assertSame(404, self::call($editor, 'DELETE', 'pageDrafts', [], $query.$target)->status);
        TestDb::exec("UPDATE tbl_page_draft SET method = 'gone' WHERE draft_id = {$draft['draft_id']}");
        $gone = '?class=pubdemo&method=gone'.$target;
        $this->assertSame(404, self::call($editor, 'DELETE', 'pageDrafts', [], $gone)->status);
        $this->assertSame([1, 0], self::counts());
        $this->assertSame(200, self::call($admin, 'DELETE', 'pageDrafts', [], $gone)->status);
        $draft = $this->save($admin, ['title' => '관리자초안'], $query);
        $this->assertSame(404, self::page('/pubdemo/index?draft='.$draft['draft_id'], self::ENV, $editor)->status);
        $this->assertStringContainsString('method=closed', self::page('/admin/pageEditor', self::ENV, $admin)->body);
    }

    /* 바꿀 수 없는 것 */

    public function testOnlyOverridableValuesAreAccepted(): void
    {
        $editor = $this->editor();
        $opened = $this->open($editor);
        [$text, $button] = $opened['screen']['widgets'];
        $draft = $this->save($editor, ['title' => '초안']);
        $with = function (array $first, array $more = []) use ($button): array { return ['widgets' => array_merge([$first, $button], $more)]; };
        $cases = [
            'seo' => ['seo' => ['title' => 'x']], 'sections' => ['sections' => []],
            '순서' => ['widgets' => [$button, $text]], '지우기' => ['widgets' => [$text]], '더하기' => $with($text, [['id' => 'new0001', 'component' => 'block.text', 'settings' => ['title' => 'x']]]),
            '블록 바꾸기' => $with(['component' => 'block.public-list'] + $text), '숨기기' => $with($text + ['hide' => ['base']]), '폭' => $with($text + ['colspan' => 6]),
            '블록 access' => $with($text + ['access' => 'public']), '화면 access' => ['access' => 'public'], 'public' => ['public' => ['fields' => ['password']]],
            '스크립트 링크' => ['widgets' => [$text, array_replace_recursive($button, ['settings' => ['url' => 'javascript:alert(1)']])]],
            '빈 링크' => ['widgets' => [$text, array_replace_recursive($button, ['settings' => ['url' => '']])]],
            'lock' => $with($text + ['lock' => true]), 'lock 아님' => $with($text + ['lock' => false]),
            '틀린 값' => $with(array_replace_recursive($text, ['settings' => ['level' => 'h9']])),
        ];
        foreach (['resource' => 'users', 'bind' => ['title' => 'name'], 'access' => 'public', 'public' => true, 'api' => 'users', 'nothing' => 1] as $key => $value) {
            $cases["settings.$key"] = $with(array_replace_recursive($text, ['settings' => [$key => $value]]));
        }
        $before = TestDb::row('SELECT * FROM tbl_page_draft');
        foreach ($cases as $name => $screen) {
            $response = self::call($editor, 'PUT', 'pageDrafts', self::body($draft, [], $screen));
            $this->assertSame(422, $response->status, "$name {$response->body}");
        }
        foreach ([['overrides' => []], ['doc' => '{}'], ['access' => 'public']] as $more) $this->assertSame(422, self::call($editor, 'PUT', 'pageDrafts', $more + self::body($draft))->status);
        $this->assertSame(422, self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft, ['screen' => $opened['screen']]))->status);
        $this->assertSame([$before, [1, 0]], [TestDb::row('SELECT * FROM tbl_page_draft'), self::counts()]);

        // 스크립트는 저장할 때 걸러진다
        $clean = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::body($draft, ['html' => '<p onclick="x()">글<script>x()</script></p>'])));
        $this->assertStringNotContainsString('x()', $clean['screen']['widgets'][0]['settings']['html']);
    }

    /** 파일에 적은 id 는 순서로 붙인 id 처럼 생겨도 고칠 수 있다. 순서로 붙인 것은 겹쳐서 -x 가 붙었어도 거절한다 */
    public function testIdsWrittenInTheFile(): void
    {
        $file = APPPATH.'config/extra/web/resources/pubdemo.php';
        $config = include $file;
        $text = function (?string $id): array { return ($id === null ? [] : ['id' => $id]) + ['component' => 'block.text', 'settings' => ['title' => '파일']]; };
        // 넷째와 다섯째에는 id 가 없다: 넷째는 text-4, 다섯째는 앞에서 쓴 text-5 와 겹쳐 text-5-x
        $config['route']['methods']['index']['widgets'] = [$text('text-10'), $text('text-2-heading'), $text('text-5'), $text(null), $text(null), $text('text-6')];
        file_put_contents($file, "<?php\nreturn ".var_export($config, true).";\n");

        $editor = $this->editor();
        $opened = $this->open($editor);
        $this->assertSame(['text-10', 'text-2-heading', 'text-5', 'text-4', 'text-5-x', 'text-6'], array_column($opened['screen']['widgets'], 'id'));
        foreach ($opened['screen']['widgets'] as $widget) $this->assertEqualsCanonicalizing(['id', 'component', 'settings'], array_keys($widget), '붙였다는 표시가 섞이지 않는다');
        $this->assertSame(Page_draft::hash($config['route']['methods']['index']), $opened['base_hash']);
        foreach ([3, 4] as $index) {
            $screen = $opened['screen'];
            $screen['widgets'][$index]['settings']['title'] = '고침';
            $response = self::call($editor, 'PUT', 'pageDrafts', self::body($opened, [], $screen));
            $this->assertSame([422, "widgets[$index].settings.title"], [$response->status, $response->json['errors'][0]['param']], $response->body);
        }
        $screen = $opened['screen'];
        foreach ([0, 1, 2, 5] as $index) $screen['widgets'][$index]['settings']['title'] = "고침$index";
        $draft = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::body($opened, [], $screen)));
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft)), 201);
        $this->assertSame(['text-10', 'text-2-heading', 'text-5', 'text-6'], array_keys(json_decode(TestDb::value('SELECT doc FROM tbl_page_publish'), true)['widgets']));
        $this->assertShows('고침1');
    }

    /** 표에 무엇이 들어 있든 그릴 때 정의로 다시 본다 */
    public function testWrongRowsFallBackToTheFile(): void
    {
        $title = ['title' => ['value' => '게시제목', 'base' => '파일제목']];
        self::insert(json_encode(['widgets' => [
            'text001' => $title + ['level' => ['value' => 'h9'], 'resource' => ['value' => 'users'], 'nothing' => ['value' => 1], 'html' => ['value' => ['x']]],
            'butt001' => ['url' => ['value' => 'javascript:evil()'], 'text' => ['value' => ['x']], 'new_tab' => ['value' => 'x']], 'gone001' => $title,
        ]]));
        $this->assertShows('게시제목');
        $page = self::page()->body;
        $this->assertStringContainsString('파일글', $page);
        $this->assertStringContainsString('파일버튼', $page);
        $this->assertStringNotContainsString('evil()', $page);
        $this->assertMatchesRegularExpression('~href="[^"]*/about"~', $page);
        foreach (['{', '1', '{"widgets":1}', '{"widgets":{"text001":{"title":"x"}}}'] as $doc) {
            self::insert($doc);
            $this->assertShows('파일제목');
        }
        // 개발자가 넣은 표의 HTML 도 걸러서 그린다
        self::insert(json_encode(['widgets' => ['text001' => ['html' => ['value' => '<p>글<img src=x onerror=hack()></p>']]]]));
        $this->assertStringNotContainsString('hack()', self::page()->body);
    }

    /* 이미지·링크·카드 (빌더-300) */

    /** 올리고 넣어 게시하면 로그인하지 않은 방문자에게 이미지까지 보인다. 파일로 옮기는 과정은 없다 */
    public function testImagesLinksAndCards(): void
    {
        self::addImageBlocks();
        $editor = $this->editor();
        $image = $this->ok(self::upload($editor), 201);
        $cards = [['title' => '고객카드 <b>', 'text' => "줄1\n<script>evil()</script>", 'image' => $image['url'], 'alt' => '', 'url' => '/about'], ['title' => '둘째카드']];
        $change = [1 => ['url' => 'https://customer.example/a?b=1&c="', 'new_tab' => true], 2 => ['src' => $image['url'], 'alt' => '고객그림', 'link' => '/home', 'width' => $image['width'], 'height' => $image['height']], 3 => ['items' => $cards]];
        $draft = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::change($this->open($editor), $change)));
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft)), 201);

        $page = self::page();
        $this->assertSame(200, $page->status);
        $this->assertStringNotContainsString('A PHP Error', $page->body);
        // 운영 환경의 시험은 https 로 온 요청으로 돈다(router.php)
        $this->assertSame(2, preg_match_all('~src="https?://'.preg_quote(substr(ApiClient::base(), 7).$image['url'], '~').'"~', $page->body));
        foreach (['href="https://customer.example/a?b=1&amp;c=&quot;"', 'alt="고객그림"', '고객카드 &lt;b&gt;', '둘째카드'] as $part) $this->assertStringContainsString($part, $page->body);
        $this->assertStringNotContainsString('<script>evil()', $page->body);
        $this->assertStringNotContainsString('파일카드', $page->body);
        $file = (new ApiClient())->request('GET', $image['url']);
        $this->assertSame([200, 1], [$file->status, count(preg_grep('#^Content-Type: image/png#i', $file->headers))]);

        // 카드를 모두 빼면 카드가 없는 화면이고, 되돌리면 다시 나온다
        $empty = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::change($this->open($editor), [3 => ['items' => []]])));
        $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($empty)), 201);
        $this->assertStringNotContainsString('둘째카드', self::page()->body);
    }

    public function testWrongAddressesAndCardsAreRefused(): void
    {
        self::addImageBlocks();
        $editor = $this->editor();
        $opened = $this->open($editor);
        $item = ['title' => '카드'];
        $script = 'javascript:evil()';
        foreach ([
            'widgets[2].settings.src' => [2 => ['src' => $script]], 'widgets[2].settings.link' => [2 => ['link' => $script]], 'widgets[2].settings.src ' => [2 => ['src' => '']],
            'widgets[3].settings.items[0].url' => [3 => ['items' => [$item + ['url' => $script]]]], 'widgets[3].settings.items[1].image' => [3 => ['items' => [$item, $item + ['image' => 'data:image/svg+xml,x', 'alt' => '']]]],
            'widgets[3].settings.items[0].onclick' => [3 => ['items' => [$item + ['onclick' => 'x']]]], 'widgets[3].settings.items[0].title' => [3 => ['items' => [['title' => ['x']]]]],
            'widgets[3].settings.resource' => [3 => ['resource' => 'users']], 'widgets[3].settings.limit' => [3 => ['limit' => 3]],
        ] as $path => $change) {
            $response = self::call($editor, 'PUT', 'pageDrafts', self::change($opened, $change));
            $this->assertSame([422, trim($path)], [$response->status, $response->json['errors'][0]['param'] ?? ''], $path.$response->body);
        }
        $this->assertSame([0, 0], self::counts());

        // 표에 바로 넣은 틀린 값은 그리지 않고 화면은 열린다
        foreach ([[['title' => 'x', 'url' => $script]], [['title' => 'x', 'image' => $script, 'alt' => '']], ['x'], 'x', [[['title' => 'x']]], [['title' => null]]] as $items) {
            self::insert(json_encode(['widgets' => ['card001' => ['items' => ['value' => $items]], 'imag001' => ['src' => ['value' => $script], 'link' => ['value' => [$script]], 'width' => ['value' => 'x']]]]));
            $page = self::page();
            $this->assertSame(200, $page->status);
            foreach (['A PHP Error', 'evil()'] as $wrong) $this->assertStringNotContainsString($wrong, $page->body);
            foreach (['파일카드', '파일그림'] as $right) $this->assertStringContainsString($right, $page->body);
        }
    }

    /** 이미지 API 도 화면을 고칠 수 있는 사람에게만 열리고, 관리자는 자기가 올린 것만 본다 */
    public function testImagesOfOthersAreHidden(): void
    {
        $admin = $this->systemAdmin();
        $editor = $this->editor();
        $closed = '?class=pubdemo&method=closed';
        $this->ok(self::upload($admin, $closed, 'admin.png'), 201);
        $this->ok(self::upload($editor, self::SCREEN, 'editor.png'), 201);
        $names = function (ApiClient $client): array { return array_column($this->ok(self::call($client, 'GET', 'pageImages'))['images'], 'name'); };
        $this->assertSame([['editor.png'], ['editor.png', 'admin.png']], [$names($editor), $names($admin)]);
        $this->assertSame([], $names($this->login(self::makeUser(self::EDITOR)[0])), '같은 등급의 다른 사람');

        $count = TestDb::value('SELECT COUNT(*) FROM tbl_file');
        foreach ([$closed, '?class=pubdemo&method=gone', '?class=nothing&method=index', '?class=pubdemo'] as $query) {
            $this->assertSame([404, 404], [self::call($editor, 'GET', 'pageImages', [], $query)->status, self::upload($editor, $query)->status], $query);
        }
        foreach (['비로그인' => new ApiClient(), '회원' => $this->login(self::makeUser('USR010')[0]), '메뉴 권한 없는 관리자' => $this->login(self::makeUser('USR002')[0])] as $name => $client) {
            $this->assertSame([404, 404], [self::call($client, 'GET', 'pageImages')->status, self::upload($client)->status], $name);
        }
        $this->assertSame($count, TestDb::value('SELECT COUNT(*) FROM tbl_file'));
    }

    /** 게시한 뒤에 잠그면 파일 값이 나오고, 저장·게시·되돌리기로도 바뀌지 않는다. lock 을 빼면 게시한 값이 다시 나온다 */
    public function testLockedBlock(): void
    {
        $editor = $this->editor();
        $first = $this->publish($editor, ['title' => '게시제목']);
        $before = $this->save($editor, ['title' => '잠그기 전 초안']);
        $lock = function (bool $isOn): void {
            self::deployWidgets(function (array $widgets) use ($isOn): array {
                unset($widgets[0]['lock']);
                if($isOn) $widgets[0]['lock'] = true;
                return $widgets;
            });
        };
        $lock(true);
        $this->assertShows('파일제목');
        $opened = $this->open($editor);
        $this->assertSame([['text001' => 'lock'], '파일제목', true], [$opened['closed'], $opened['screen']['widgets'][0]['settings']['title'], $opened['screen']['widgets'][0]['lock']]);
        $this->assertSame([['text001', 'title', 'closed', '잠그기 전 초안']], array_map(function (array $item): array { return [$item['id'], $item['name'], $item['type'], $item['value']]; }, $opened['drift']));
        $this->assertStringNotContainsString('잠그기 전 초안', self::page('/pubdemo?draft='.$opened['draft_id'], self::ENV, $editor)->body);

        $screen = $opened['screen'];
        unset($screen['widgets'][0]['lock']);
        foreach ([self::body($opened, ['title' => '고침']), self::body($opened, [], $screen), self::body(['screen' => $screen] + $opened, ['title' => '고침'])] as $body) {
            $response = self::call($editor, 'PUT', 'pageDrafts', $body);
            $this->assertSame([422, 'widgets[0]'], [$response->status, $response->json['errors'][0]['param']], $response->body);
        }
        $this->assertSame($before['row_version'], $this->open($editor)['row_version']);

        $draft = $this->ok(self::call($editor, 'PUT', 'pageDrafts', self::change($opened, [1 => ['text' => '다른버튼']])));
        $second = $this->ok(self::call($editor, 'POST', 'pagePublishes', self::publishBody($draft)), 201);
        $this->assertShows('파일제목');
        $this->assertStringContainsString('다른버튼', self::page()->body);
        $this->ok(self::call($editor, 'PUT', 'pagePublishes', ['publish_id' => $first['published_id'], 'published_id' => $second['published_id']]), 201);
        $this->assertShows('파일제목');
        $lock(false);
        $this->assertShows('게시제목');
    }

    /** 개발자 단계의 초안(운영으로 옮긴 DB)은 이어 쓰거나 게시하지 못하고, 버리면 시작할 수 있다 */
    public function testDeveloperDraft(): void
    {
        $editor = $this->editor();
        $screen = ['widgets' => [['id' => 'dev0001', 'component' => 'block.text', 'settings' => ['title' => '개발자초안']]]] + $this->open($editor)['screen'];
        TestDb::exec("INSERT INTO tbl_page_draft (platform, class, method, doc, base_hash, created_id) VALUES ('web', 'pubdemo', 'index', '".TestDb::esc(Page_draft::encode($screen, 'web'))."', 'x', 1)");
        $opened = $this->open($editor);
        $this->assertTrue($opened['is_other_stage']);
        $this->assertStringNotContainsString('개발자초안', json_encode($opened, JSON_UNESCAPED_UNICODE));
        foreach ([self::call($editor, 'PUT', 'pageDrafts', self::body($opened, ['title' => 'x'])), self::call($editor, 'POST', 'pagePublishes', self::publishBody($opened))] as $response) {
            $this->assertSame([409, 'other_stage'], [$response->status, $response->json['errors'][0]['type']]);
        }
        $this->assertSame(404, self::page('/pubdemo?draft='.$opened['draft_id'], self::ENV, $editor)->status);
        $this->assertSame(200, self::call($editor, 'DELETE', 'pageDrafts', [], self::SCREEN."&draft_id={$opened['draft_id']}&row_version={$opened['row_version']}")->status);
        $this->save($editor, ['title' => '이제 된다']);
    }

    /* 표와 메뉴 */

    /** 표가 없으면(migration 전) 방문자 화면은 파일 값으로 열린다. 게시는 성공으로 답하지 않는다 */
    public function testWorksWithoutTheTable(): void
    {
        $editor = $this->editor();
        $draft = $this->save($editor, ['title' => '초안']);
        TestDb::exec('RENAME TABLE tbl_page_publish TO tbl_page_publish_away');
        try {
            $this->assertShows('파일제목');
            $this->assertSame(200, self::page('/home')->status);
            foreach ([['GET', 'pagePublishes', []], ['POST', 'pagePublishes', self::publishBody($draft)], ['PUT', 'pagePublishes', ['publish_id' => null, 'published_id' => 0]], ['GET', 'pageDrafts', []], ['PUT', 'pageDrafts', self::body($draft, ['title' => 'x'])]] as [$method, $api, $body]) {
                $response = self::call($editor, $method, $api, $body);
                $this->assertSame(500, $response->status, "$method $api {$response->body}");
            }
            $this->assertSame('1', (string)TestDb::value('SELECT row_version FROM tbl_page_draft'), '저장하지 않은 것이다');
        } finally {
            TestDb::exec('RENAME TABLE tbl_page_publish_away TO tbl_page_publish');
        }
    }

    /** 화면 하나는 색인으로 그 화면의 마지막 행 하나만 읽는다 (Model_Page_Publish::findLatest 의 조건) */
    public function testReadsOnlyTheRowsOfTheScreen(): void
    {
        self::insert('{"widgets":{}}');
        self::insert('{"widgets":{}}', 'other');
        $plan = TestDb::row("EXPLAIN SELECT * FROM tbl_page_publish WHERE platform = 'web' AND BINARY platform = 'web' AND class = 'pubdemo' AND BINARY class = 'pubdemo' AND method = 'index' AND BINARY method = 'index' ORDER BY publish_id DESC LIMIT 1");
        $this->assertSame('idx_page_publish_screen', $plan['key']);
        $this->assertStringNotContainsString('filesort', (string)$plan['Extra']);
    }

    public function testMigrations(): void
    {
        $clean = function (): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row('SHOW CREATE TABLE tbl_page_publish')['Create Table']); };
        $schema = $clean();
        TestDb::exec('DROP TABLE tbl_page_publish');
        $this->runSql(self::TABLE_SQL);
        $this->assertSame($schema, $clean());
        self::insert('{"widgets":{}}');
        $this->runSql(self::TABLE_SQL);
        $this->assertSame([0, 1], self::counts());

        TestDb::exec("DELETE FROM tbl_menu WHERE class = 'pageEditor'");
        $this->runSql(self::MENU_SQL);
        $this->runSql(self::MENU_SQL);
        $row = TestDb::row("SELECT COUNT(*) AS n, MAX(base_auth) AS auth, MAX(method) AS method, MAX(is_super) AS super, MAX(attr) AS attr, MAX(params) AS params, MAX(auth_params) AS auth_params FROM tbl_menu WHERE class = 'pageEditor'");
        $this->assertSame(['1', '001000', 'index', '0'], [$row['n'], $row['auth'], $row['method'], $row['super']]);
        foreach (['attr', 'params', 'auth_params'] as $name) $this->assertIsArray(unserialize($row[$name]), $name);
    }

    public function testMenuAndEditorPage(): void
    {
        $editor = $this->editor();
        $dashboard = self::page('/admin/dashboard', self::ENV, $editor)->body;
        $this->assertSame(1, preg_match_all('~href="[^"]*/admin/pageEditor[^"]*"~', $dashboard));
        $this->assertStringNotContainsStringIgnoringCase('pageEditor', self::page('/admin/dashboard', ['PAGE_EDITOR' => ''], $editor)->body, '닫히면 메뉴 행이 있어도 보이지 않는다');
        $other = $this->login(self::makeUser('USR002')[0]);
        $this->assertStringNotContainsStringIgnoringCase('/admin/pageEditor', self::page('/admin/dashboard', self::ENV, $other)->body);

        $this->publish($editor, ['title' => '게시제목']);
        $list = self::page('/admin/pageEditor', self::ENV, $editor);
        $this->assertSame(200, $list->status);
        $this->assertStringContainsString('게시 '.date('Y-m-d'), $list->body);
        $this->assertStringNotContainsString('platform=site', $list->body);

        $page = self::page('/admin/pageEditor'.self::SCREEN, self::ENV, $editor);
        $this->assertSame(200, $page->status, $page->body);
        $this->assertStringNotContainsString('A PHP Error', $page->body);
        $this->assertSame(1, substr_count($page->body, '/js/editor/EditorPublish.js'));
        foreach (['publish', 'versions', 'discard', 'undo'] as $name) $this->assertStringContainsString("data-editor=\"$name\"", $page->body);
        foreach (['apply', 'download', 'up', 'remove', 'duplicate'] as $name) $this->assertStringNotContainsString("data-editor=\"$name\"", $page->body);
        $this->assertSame(1, preg_match('~"blocks":(\{.*?\}),"fields"~s', $page->body, $m));
        $blocks = json_decode($m[1], true);
        $this->assertSame(['text', 'url', 'style', 'align', 'new_tab'], array_keys($blocks['block.button']['props']));
        $this->assertSame(['items', 'card', 'columns', 'level', 'ratio'], array_keys($blocks['block.repeat']['props']));
        $this->assertSame([], array_filter(array_column($blocks, 'sample')));
        // 고를 페이지는 방문자가 여는 것만. 자료의 이름은 보내지 않는다
        $this->assertSame(1, preg_match('~"choices":\{"pages":(\[.*?\]),"resources":\{\}\}~s', $page->body, $m));
        $paths = array_column(json_decode($m[1], true), 'path');
        $this->assertContains('/about', $paths);
        $this->assertNotContains('/pubdemo/closed', $paths);
    }
}
