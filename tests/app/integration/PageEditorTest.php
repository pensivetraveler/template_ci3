<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';
require_once APPPATH.'libraries/Resource_checker.php';

/**
 * 시각 빌더의 편집 화면 /admin/pageEditor (빌더-220, docs/builder/v6-visual-builder.md 3-9).
 * 열 수 없는 사람에게는 없는 주소와 같은 404 여야 한다. 초안의 저장은 PageDraftApiTest, 브라우저의 저장 순서는 tests/js/editor-draft.test.js
 */
class PageEditorTest extends ApiTestCase
{
    use DemoResource;

    private const ENV = ['PAGE_EDITOR' => 'file'];
    private const EDITOR = '/admin/pageEditor?class=about&method=index';

    protected function tearDown(): void
    {
        self::removeDemo();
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
        foreach (['?class=nowhere&method=index', '?class=about', '?method=index', '?class[]=about&method=index', '?class=about&method=nothing', '?class=board&method=file', '?class=../about&method=index', '/index/1', '/view', '/fragment/index', '/loadConfigs'] as $path) {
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
        foreach (['EditorDraft', 'EditorTree', 'EditorPreview', 'EditorDrag', 'EditorImage', 'EditorList', 'EditorRichText', 'EditorLink', 'EditorData', 'EditorPanel'] as $name) $this->assertSame(1, substr_count($page->body, "/js/editor/$name.js"), $name);
        $this->assertSame(1, substr_count($page->body, '/quill/quill.js'));
        // CSP 차단 모드에서도 움직이게: 인라인 스크립트에는 nonce 가 있고, 인라인 이벤트는 없다
        $this->assertSame(0, preg_match('~<script(?![^>]*\b(?:src|nonce)=)[^>]*>~i', $page->body));
        $editor = substr($page->body, strpos($page->body, 'id="page-editor"'), strpos($page->body, '</dialog>') - strpos($page->body, 'id="page-editor"'));
        $this->assertSame(0, preg_match('~\s(on\w+|style)=~i', $editor));
        $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'), '여는 것만으로는 초안이 생기지 않는다');
    }

    /** 편집 화면이 받는 블록 정의 */
    private static function blocks(ApiClient $admin): array
    {
        self::assertSame(1, preg_match('~"blocks":(\{.*?\}),"fields"~s', self::get($admin, self::EDITOR)->body, $m));
        return json_decode($m[1], true);
    }

    /** 고를 페이지와 공개 자료. 공개하지 않은 것은 이름도 보내지 않는다 */
    private static function choices(ApiClient $admin, array $env = []): array
    {
        $body = self::get($admin, self::EDITOR, $env + self::ENV)->body;
        self::assertSame(1, preg_match('~"choices":(\{"pages":.*?,"resources":\{.*?\}\})\}[;,]~s', $body, $m), 'choices 는 EDITOR 의 마지막 값');
        return json_decode($m[1], true) + ['json' => $m[1]];
    }

    public function testOnlyPublicResourcesAndFieldsAreSent(): void
    {
        self::needsOpenEditor();
        $public = ['model' => 'Model_Article', 'where' => ['open_yn' => 'Y'], 'fields' => ['subject', 'created_dt']];
        self::makeDemo('demoopen', ['public' => $public], '', 'web');
        self::makeDemo('demohidden', ['list' => []], '', 'web');
        // 검사를 지나지 못한 섹션은 방문자에게도 닫혀 있다
        self::makeDemo('demobad', ['public' => ['fields' => ['subject', 'user_email']] + $public], '', 'web');
        self::makeDemo('demogone', ['public' => ['fields' => ['subject', 'nothing']] + $public], '', 'web');
        self::writeDemo('config/extra/web/web_demosplit_config.php', "<?php\n\$config['public_demosplit_config'] = ".var_export($public, true).';');

        ['resources' => $resources, 'json' => $json] = self::choices($this->systemAdmin());
        $this->assertSame(['articles', 'boards', 'demoopen', 'demosplit'], array_keys($resources));
        $this->assertSame(['title' => '게시글', 'fields' => [['name' => 'subject', 'label' => '제목'], ['name' => 'created_dt', 'label' => '등록일자']], 'key' => '', 'links' => []], $resources['demoopen']);
        $this->assertSame([['name' => 'article_id', 'label' => '게시글 번호'], 'article_id', ['/board/article']], [$resources['articles']['fields'][0], $resources['articles']['key'], array_column($resources['articles']['links'], 'path')]);
        foreach (['Model_', 'open_yn', 'read_access', 'where', 'user_email', 'demohidden', 'demobad'] as $text) $this->assertStringNotContainsStringIgnoringCase($text, $json);
    }

    public function testLinkPagesAreThoseVisitorsCanOpen(): void
    {
        self::needsOpenEditor();
        $screen = function ($access, array $more = []): array { return ['category' => 'blank', 'access' => $access] + $more; };
        self::makeDemo('demopage', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
            'index' => $screen('public', ['seo' => ['title' => '시험 화면']]), 'member' => $screen('member'), 'grade' => $screen(['USR001', 'USR010']),
            'admin' => $screen(['USR000', 'USR001']), 'nobody' => $screen('oops'), 'item' => $screen('public'), 'missing' => $screen('public'),
            'filtered' => $screen('public', ['widgets' => [['id' => 'a', 'component' => 'block.repeat', 'settings' => ['resource' => 'articles', 'filter' => 'board_id']]]]),
        ]]], 'public function index() {} public function member() {} public function grade() {} public function admin() {} public function nobody() {} public function item($id = 0) {}', 'web');

        $admin = $this->systemAdmin();
        $pages = array_column(self::choices($admin, ['WEB_AUTH_API' => 'false'])['pages'], null, 'path');
        $this->assertSame(['/demopage' => 'public', '/demopage/member' => 'member', '/demopage/grade' => 'grade'], array_column(array_filter($pages, function ($page) { return strpos($page['path'], '/demopage') === 0; }), 'access', 'path'));
        $this->assertSame(['시험 화면', '홈', '/'], [$pages['/demopage']['title'], $pages['/home']['title'], $pages['/home']['alias']]);
        // 번호가 있어야 열리는 화면과, 로그인을 쓰지 않을 때의 로그인·내 정보 화면은 없다
        $this->assertSame([], preg_grep('~^/(board|auth|myinfo)~', array_keys($pages)));

        $pages = array_column(self::choices($admin, ['WEB_AUTH_API' => 'true'])['pages'], 'access', 'path');
        $this->assertSame(['guest', 'member'], [$pages['/auth/login'], $pages['/myinfo']]);
        $this->assertArrayNotHasKey('/auth/findId', $pages, '함수가 없는 화면');
    }

    /** 넣을 블록의 처음 값은 필수 칸이 차 있어 바로 저장된다. controls 가 있는 블록만 넣을 수 있다 */
    public function testNewBlocksCanBeSavedAsTheyAre(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        $blocks = self::blocks($admin);
        $samples = array_filter(array_map(function ($block) { return $block['sample']; }, $blocks), 'is_array');
        $this->assertSame(['block.text', 'block.image', 'block.button', 'block.repeat'], array_keys($samples));
        $this->assertSame(['새 제목', 3], [$samples['block.text']['title'], $samples['block.repeat']['columns']], '이 언어의 글과 정의의 값');
        $this->assertNull($blocks['block.record']['controls']);
        $this->assertSame('자료 한 건', $blocks['block.record']['title'], '넣을 수 없는 블록도 이름은 한국어다');

        $headers = ['Origin: '.ApiClient::base(), 'Content-Type: application/json'];
        $api = '/api/pageDrafts?class=about&method=index';
        $opened = $admin->request('GET', $api, [], self::ENV)->json['data'][0];
        $screen = $opened['screen'];
        $section = $screen['sections'][0]['id'];
        $count = count($screen['widgets']);
        foreach ($samples as $name => $settings) $screen['widgets'][] = ['id' => 'new'.count($screen['widgets']), 'component' => $name, 'section' => $section, 'settings' => $settings];
        $saved = $admin->request('PUT', $api, ['screen' => $screen] + array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash'])), self::ENV, $headers);
        $this->assertSame(200, $saved->status, $saved->body);
        $this->assertSame(array_values($samples), array_column(array_slice($saved->json['data'][0]['screen']['widgets'], $count), 'settings'), '견본이 저장되면서 바뀌지 않는다');
        $this->assertFileExists(FCPATH.'public/assets/web/img/sample.svg');
    }

    /** 파생 프로젝트가 더한 블록: 이름은 component_web_lang.php, 없으면 정의의 영어 이름. 템플릿 블록의 이름도 칸마다 덮는다 */
    public function testProjectBlocksAndNames(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        $notice = APPPATH.'config/extra/web/components/block.notice.php';
        $names = APPPATH.'language/korean/builder/component_web_lang.php';
        try {
            $this->write($notice, ['name' => 'block.notice', 'title' => 'Notice', 'description' => 'One line.', 'category' => 'text', 'version' => 1, 'kind' => 'static',
                'props' => ['title' => ['type' => 'lang', 'required' => true]], 'render' => ['path' => 'block', 'view' => 'block_text'], 'save' => [],
                'controls' => ['groups' => ['content' => ['title']], 'sample' => ['title' => 'Hello']]]);
            $blocks = self::blocks($admin);
            $this->assertSame(['Notice', 'One line.', [], ['title' => 'Hello']], [$blocks['block.notice']['title'], $blocks['block.notice']['description'], $blocks['block.notice']['labels'], $blocks['block.notice']['sample']]);

            file_put_contents($names, "<?php\n\$lang['component'] = ".var_export(['block.notice' => ['title' => '알림', 'props' => ['title' => ['label' => '알릴 글']], 'sample' => ['title' => '안녕하세요']], 'block.text' => ['title' => '문단']], true).';');
            $blocks = self::blocks($admin);
            $this->assertSame(['알림', '알릴 글', '안녕하세요'], [$blocks['block.notice']['title'], $blocks['block.notice']['labels']['title']['label'], $blocks['block.notice']['sample']['title']]);
            $this->assertSame(['문단', '본문'], [$blocks['block.text']['title'], $blocks['block.text']['labels']['html']['label']]);
        } finally {
            @unlink($notice);
            @unlink($names);
        }
    }

    private function write(string $file, array $definition): void
    {
        file_put_contents($file, '<?php return '.var_export($definition, true).';');
    }

    /** controls 와 이름은 편집 화면만 읽는다 */
    public function testVisitorsDoNotGetControls(): void
    {
        $page = self::get(new ApiClient(), '/about');
        $this->assertSame(200, $page->status);
        foreach (['show_if', '이미지 설명', 'component_lang', 'EDITOR'] as $text) $this->assertStringNotContainsString($text, $page->body);
    }

    public function testBothLanguagesHaveTheSameKeys(): void
    {
        foreach (['editor', 'component'] as $file) {
            $keys = [];
            foreach (['korean', 'english'] as $language) $keys[$language] = self::paths(self::lang($language, $file));
            $this->assertNotEmpty($keys['korean']);
            $this->assertSame($keys['korean'], $keys['english'], $file);
        }
    }

    private static function lang(string $language, string $file): array
    {
        $lang = [];
        include APPPATH."language/$language/builder/{$file}_lang.php";
        return $lang[$file];
    }

    private static function paths(array $value, string $prefix = ''): array
    {
        $paths = [];
        foreach ($value as $key => $item) $paths = array_merge($paths, is_array($item) ? self::paths($item, "$prefix$key/") : ["$prefix$key"]);
        return $paths;
    }

    /** 이름은 있는 prop 과 값에만 붙고, 넣을 수 있는 블록에는 빠진 이름이 없다 */
    public function testNamesMatchDefinitions(): void
    {
        $files = Resource_checker::readDefinitionFiles(array_merge(Resource_checker::componentDirs('web'), Resource_checker::componentDirs('admin')));
        $labels = self::lang('korean', 'component');
        foreach ($files as $name => $definition) {
            if (strpos($name, 'block.') !== 0 || $name === 'block._base') continue;
            $this->assertNotEmpty($labels[$name]['title'] ?? '', $name);
            $props = $definition['props'] + ($files[$definition['extends'] ?? '']['props'] ?? []);
            $named = $labels[$name]['props'] ?? [];
            $this->assertSame([], array_keys(array_diff_key($named, $props)), $name);
            $this->assertSame([], array_diff_key($labels[$name]['sample'] ?? [], $definition['controls']['sample'] ?? []), $name);
            if (isset($definition['controls'])) $this->assertSame([], array_keys(array_diff_key($props, $named)), "$name: 이름 없는 칸");
            // 넣을 수 있는 블록은 목록 항목과 묶음 값 안의 칸에도 이름이 있다
            foreach (isset($definition['controls']) ? $props : [] as $prop => $schema) {
                $inside = $schema['items']['props'] ?? $schema['props'] ?? null;
                if (is_array($inside)) $this->assertSame(array_keys($inside), array_keys($named[$prop]['props'] ?? []), "$name.$prop");
            }
            foreach ($named as $prop => $label) $this->assertEqualsCanonicalizing($props[$prop]['enum'] ?? [], array_keys($label['options'] ?? []), "$name.$prop");
        }
        $this->assertSame([], array_diff_key($labels, $files));

        $groups = (include APPPATH.'config/extra/builder/schemas/controls.php')['root']['props']['groups']['props'];
        $this->assertSame(array_keys($groups), array_keys(self::lang('korean', 'editor')['groups']));
    }
}
