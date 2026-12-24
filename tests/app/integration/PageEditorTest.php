<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 시각 빌더의 편집 화면 /admin/pageEditor (빌더-220, docs/builder/v6-visual-builder.md 3-9).
 * 열 수 없는 사람에게는 없는 주소와 같은 404 여야 한다. 초안의 저장은 PageDraftApiTest, 브라우저의 저장 순서는 tests/js/editor-draft.test.js
 */
class PageEditorTest extends ApiTestCase
{
    private const ENV = ['PAGE_EDITOR' => 'file'];
    private const EDITOR = '/admin/pageEditor?class=about&method=index';

    protected function tearDown(): void
    {
        TestDb::exec('DELETE FROM tbl_page_draft');
        parent::tearDown();
    }

    private static function get(ApiClient $client, string $path, array $env = self::ENV): ApiResponse
    {
        return $client->request('GET', $path, [], $env, ['X-Requested-With: none']);
    }

    private static function needsOpenEditor(): void
    {
        if (!self::devMode()) self::markTestSkipped('운영에서는 닫혀 있다');
    }

    /** 없는 주소의 응답과 견준다. 헤더는 날짜만 뺀다 */
    private function assertMissing(ApiClient $client, string $path, array $env, string $message): void
    {
        $shape = function (ApiResponse $response): array {
            return [$response->status, array_values(preg_grep('/^(Date|Set-Cookie):/i', $response->headers, PREG_GREP_INVERT)), $response->body];
        };
        $missing = self::get(clone $client, '/admin/nothing', $env);
        $response = self::get(clone $client, $path, $env);
        $this->assertSame(404, $response->status, $message);
        $this->assertSame($missing->body, $response->body, $message);
        // 쿠키가 있으면 이미 있는 세션을 읽어야 권한을 안다. 처음 온 사람의 응답은 헤더까지 같다
        if ($client->cookies) return;
        $this->assertSame($shape($missing), $shape($response), $message);
        $this->assertSame([], preg_grep('/^Set-Cookie:/i', $response->headers), $message);
    }

    public function testLooksMissingToEveryoneElse(): void
    {
        $clients = ['비로그인' => new ApiClient()];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $clients[$grade] = $this->login(self::makeUser($grade)[0]);
        foreach ($clients as $name => $client) {
            foreach (['/admin/pageEditor', self::EDITOR, '/admin/PageEditor/index', '/admin/pageEditor?class=nowhere&method=index'] as $path) {
                $this->assertMissing($client, $path, self::ENV, "$name $path");
            }
        }
    }

    public function testClosedByDefaultAndInProduction(): void
    {
        $admin = $this->systemAdmin();
        $values = ['', 'publish', 'FILE', 'true', 'file,publish'];
        if (!self::devMode()) $values[] = 'file';
        foreach ($values as $value) {
            $env = ['PAGE_EDITOR' => $value];
            foreach (['/admin/pageEditor', self::EDITOR] as $path) $this->assertMissing($admin, $path, $env, "$value $path");
            // 메뉴와 메뉴 관리의 클래스 목록에도 이름이 없다
            foreach (['/admin/dashboard', '/admin/system/menuList'] as $path) {
                $page = self::get($admin, $path, $env);
                $this->assertSame(200, $page->status, $path);
                $this->assertStringNotContainsStringIgnoringCase('pageEditor', $page->body, "$value $path");
                $this->assertStringNotContainsString('페이지 편집', $page->body, "$value $path");
            }
        }
    }

    public function testUnknownScreensAndPathsAreMissing(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        foreach (['?class=nowhere&method=index', '?class=about', '?method=index', '?class[]=about&method=index', '?class=about&method=nothing', '?class=board&method=index', '?class=../about&method=index', '/index/1', '/view', '/fragment/index', '/loadConfigs'] as $path) {
            $this->assertMissing($admin, '/admin/pageEditor'.$path, self::ENV, $path);
        }
    }

    public function testMenuIsShownOnlyToEditors(): void
    {
        self::needsOpenEditor();
        $this->assertStringContainsString('/admin/pageEditor', self::get($this->systemAdmin(), '/admin/dashboard')->body);
        $member = self::get($this->login(self::makeUser('USR001')[0]), '/admin/dashboard');
        $this->assertSame(200, $member->status);
        $this->assertStringNotContainsStringIgnoringCase('pageEditor', $member->body);
        $menuList = self::get($this->systemAdmin(), '/admin/system/menuList')->body;
        $this->assertMatchesRegularExpression('~<option[^>]*value="dashboard"~', $menuList);
        $this->assertDoesNotMatchRegularExpression('~<option[^>]*value="pageEditor"~', $menuList, '메뉴 관리에서 고를 클래스가 아니다');
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE class = 'pageEditor'"));
    }

    public function testListAndEditor(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        $list = self::get($admin, '/admin/pageEditor');
        $this->assertSame(200, $list->status, $list->body);
        $this->assertStringContainsString('class=about&amp;method=index', $list->body);
        $this->assertStringNotContainsString('A PHP Error', $list->body);
        $this->assertStringNotContainsString('js/editor/', $list->body);

        $page = self::get($admin, self::EDITOR);
        $this->assertSame(200, $page->status, $page->body);
        $this->assertStringNotContainsString('A PHP Error', $page->body);
        foreach (['EditorDraft', 'EditorTree', 'EditorPreview', 'EditorPanel'] as $name) $this->assertSame(1, substr_count($page->body, "/js/editor/$name.js"), $name);
        // CSP 차단 모드에서도 움직이게: 인라인 스크립트에는 nonce 가 있고, 인라인 이벤트는 없다
        $this->assertSame(0, preg_match('~<script(?![^>]*\b(?:src|nonce)=)[^>]*>~i', $page->body));
        $editor = substr($page->body, strpos($page->body, 'id="page-editor"'), strpos($page->body, '</dialog>') - strpos($page->body, 'id="page-editor"'));
        $this->assertSame(0, preg_match('~\s(on\w+|style)=~i', $editor));
        $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'), '여는 것만으로는 초안이 생기지 않는다');
    }

    /** 넣을 블록의 처음 값은 필수 칸이 차 있어 바로 저장된다 */
    public function testNewBlocksCanBeSavedAsTheyAre(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        $this->assertSame(1, preg_match('~"newBlocks":(\{.*?\}),"fields"~s', self::get($admin, self::EDITOR)->body, $m));
        $blocks = json_decode($m[1], true);
        $this->assertSame(['block.text', 'block.image', 'block.button', 'block.repeat'], array_keys($blocks));

        $headers = ['Origin: '.ApiClient::base(), 'Content-Type: application/json'];
        $api = '/api/pageDrafts?class=about&method=index';
        $opened = $admin->request('GET', $api, [], self::ENV)->json['data'][0];
        $screen = $opened['screen'];
        $section = $screen['sections'][0]['id'];
        foreach ($blocks as $name => $settings) $screen['widgets'][] = ['id' => 'new'.count($screen['widgets']), 'component' => $name, 'section' => $section, 'settings' => $settings];
        $saved = $admin->request('PUT', $api, ['screen' => $screen] + array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash'])), self::ENV, $headers);
        $this->assertSame(200, $saved->status, $saved->body);
        $this->assertCount(count($screen['widgets']), $saved->json['data'][0]['screen']['widgets']);
        $this->assertFileExists(FCPATH.'public/assets/web/img/sample.svg');
    }

    public function testBothLanguagesHaveTheSameKeys(): void
    {
        $keys = [];
        foreach (['korean', 'english'] as $language) {
            $lang = [];
            include APPPATH."language/$language/builder/editor_lang.php";
            $flat = [];
            array_walk_recursive($lang['editor'], function ($value, $key) use (&$flat) { $flat[] = $key; });
            sort($flat);
            $keys[$language] = $flat;
        }
        $this->assertSame($keys['korean'], $keys['english']);
    }
}
