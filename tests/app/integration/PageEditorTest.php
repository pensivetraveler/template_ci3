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
        $values = ['', 'PUBLISH', 'FILE', 'true', 'file,publish'];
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
        self::assertSame(1, preg_match('~"blocks":(\{.*?\}),"fields":\{"seo"~s', self::get($admin, self::EDITOR)->body, $m));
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
        $this->assertSame(['articles', 'boards', 'categories', 'demoopen', 'demosplit', 'products'], array_keys($resources));
        // 가격은 옵션의 차이를 더해 보이므로 칸으로 잇지 못한다
        $this->assertSame(['product_id', 'category_id', 'product_name', 'content', 'thumbnail', 'thumbnail_alt'], array_column($resources['products']['fields'], 'name'));
        $this->assertSame(['title' => '게시글', 'fields' => [['name' => 'subject', 'label' => '제목'], ['name' => 'created_dt', 'label' => '등록일자']], 'key' => '', 'links' => []], $resources['demoopen']);
        $this->assertSame([['name' => 'article_id', 'label' => '게시글 번호'], 'article_id', ['/board/article']], [$resources['articles']['fields'][0], $resources['articles']['key'], array_column($resources['articles']['links'], 'path')]);
        foreach (['Model_', 'open_yn', 'read_access', 'sale_status', 'cost_price', 'where', 'user_email', 'demohidden', 'demobad'] as $text) $this->assertStringNotContainsStringIgnoringCase($text, $json);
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
        $this->assertSame(['/demopage' => 'public', '/demopage/member' => 'member', '/demopage/grade' => 'grade', '/demopage/admin' => 'closed', '/demopage/nobody' => 'closed'], array_column(array_filter($pages, function ($page) { return strpos($page['path'], '/demopage') === 0; }), 'access', 'path'));
        $this->assertSame(['시험 화면', '/demopage/admin (닫힘)', '홈', '/'], [$pages['/demopage']['title'], $pages['/demopage/admin']['title'], $pages['/home']['title'], $pages['/home']['alias']]);
        // 번호가 있어야 열리는 화면과, 로그인을 쓰지 않을 때의 로그인·내 정보 화면은 없다
        $this->assertSame([], preg_grep('~^/(board|auth|myinfo)~', array_keys($pages)));

        // 상품은 로그인을 쓰지 않아도 열려 있다
        $this->assertArrayHasKey('/shop', $pages);

        // 설정에 따라 열리는 화면은 열려 있을 때만
        $optional = ['/auth/signup', '/auth/findId', '/auth/findPassword', '/auth/resetPassword', '/cart', '/order', '/orders'];
        $closed = ['WEB_AUTH_API' => 'true', 'SIGNUP_USER_CD' => '', 'MAIL_HOST' => '', 'WEB_ORDER' => ''];
        $pages = array_column(self::choices($admin, $closed)['pages'], 'access', 'path');
        $this->assertSame(['guest', 'member'], [$pages['/auth/login'], $pages['/myinfo']]);
        $this->assertSame(['/cart'], array_values(array_intersect($optional, array_keys($pages))));
        $open = ['WEB_AUTH_API' => 'true', 'SIGNUP_USER_CD' => 'USR010', 'MAIL_HOST' => '127.0.0.1', 'APP_URL' => 'https://app.example.test', 'WEB_ORDER' => 'true'];
        $pages = array_column(self::choices($admin, $open)['pages'], 'access', 'path');
        $this->assertSame(array_values(array_diff($optional, ['/auth/resetPassword'])), array_values(array_intersect($optional, array_keys($pages))));
        // 목록에 있는 것은 실제로 열린다
        foreach (['/auth/signup', '/auth/findId', '/auth/findPassword', '/shop'] as $path) {
            $this->assertSame(200, (new ApiClient())->request('GET', $path, [], $open, ['X-Requested-With: none'])->status, $path);
        }

        // 상품 표가 하나라도 없으면 상품·장바구니·주문이 모두 닫히고 목록에서도 빠진다
        TestDb::exec('RENAME TABLE tbl_product_image TO tbl_product_image_off');
        try {
            $paths = array_column(self::choices($admin, $open)['pages'], 'path');
        } finally {
            TestDb::exec('RENAME TABLE tbl_product_image_off TO tbl_product_image');
        }
        $this->assertSame([], array_values(array_intersect(['/shop', '/cart', '/order', '/orders'], $paths)));
    }

    /** 닫힌 화면은 개발자 단계에서만 고를 수 있다. 고객사 단계에는 이름도 주소도 보내지 않는다 */
    public function testClosedPagesAreOnlyForDevelopers(): void
    {
        $record = function (string $title): array { return ['category' => 'blank', 'access' => ['USR000'], 'seo' => ['title' => $title], 'widgets' => [['id' => 'a', 'component' => 'block.record', 'settings' => ['resource' => 'articles', 'bind' => ['title' => 'subject']]]]]; };
        self::makeDemo('demoshut', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => ['category' => 'blank', 'access' => ['USR000'], 'seo' => ['title' => '비밀 화면'], 'widgets' => []], 'item' => $record('비밀 한 건')]]], 'public function index() {}', 'web');
        $admin = $this->systemAdmin();
        if (self::devMode()) {
            $choices = self::choices($admin);
            $pages = array_column($choices['pages'], null, 'path');
            $this->assertSame(['path' => '/demoshut', 'title' => '비밀 화면 (닫힘)', 'access' => 'closed'], $pages['/demoshut']);
            $this->assertContains(['path' => '/demoshut/item', 'title' => '비밀 한 건 (닫힘)'], $choices['resources']['articles']['links']);
        }
        $choices = self::choices($admin, ['PAGE_EDITOR' => 'publish']);
        $this->assertContains('/home', array_column($choices['pages'], 'path'));
        foreach (['demoshut', '비밀', 'closed', '닫힘'] as $text) $this->assertStringNotContainsString(trim(json_encode($text), '"'), $choices['json']);
        $this->assertStringNotContainsString('비밀', $choices['json']);
    }

    /** 언어 줄이 없는 자료는 관리자 설정의 이름으로 부른다 (resource_create 로 만든 것) */
    public function testNamesComeFromTheAdminConfig(): void
    {
        self::needsOpenEditor();
        $public = ['model' => 'Model_Demo_Lesson', 'where' => ['open_yn' => 'Y'], 'fields' => ['article_id', 'subject', 'open_yn', 'view_count', 'link']];
        self::writeDemo('models/Model_Demo_Lesson.php', "<?php\nrequire_once APPPATH.'models/Model_Article.php';\nclass Model_Demo_Lesson extends Model_Article {}\n");
        self::makeDemo('demoLesson', ['public' => $public], '', 'web');
        self::makeDemo('demoLesson', [
            'nav' => ['title' => '강좌 관리', 'icon' => 'ri-book-line'],
            'form' => [['field' => 'subject', 'label' => '강좌명'], ['field' => 'open_yn', 'label' => 'lang:no.such_line']],
            'list' => [['field' => 'open_yn', 'label' => '공개 여부'], ['field' => 'article_id', 'label' => '순번']],
        ]);
        $lesson = self::choices($this->systemAdmin())['resources']['demoLesson'];
        $this->assertSame('강좌 관리', $lesson['title']);
        $labels = array_column($lesson['fields'], 'label', 'name');
        // 언어 줄이 있는 칸은 그 이름이 먼저다
        $this->assertSame(['게시글 번호', '강좌명', '공개 여부', 'view_count'], [$labels['article_id'], $labels['subject'], $labels['open_yn'], $labels['view_count']]);
    }

    /** 목록과 위 막대의 이름. 번역 이름('lang:…')이나 class/method 를 그대로 보이지 않는다 */
    public function testScreensHaveReadableNames(): void
    {
        self::needsOpenEditor();
        $widgets = ['category' => 'blank', 'access' => 'public', 'widgets' => []];
        self::makeDemo('demoname', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
            'index' => $widgets, 'gone' => ['seo' => ['title' => 'lang:nothing.here']] + $widgets, 'odd' => ['seo' => ['title' => ['x']]] + $widgets,
        ]]], '', 'web');
        $admin = $this->systemAdmin();
        $list = self::get($admin, '/admin/pageEditor')->body;
        preg_match_all('~<a class="fw-medium" href="[^"]*">([^<]*)</a>\s*<span[^>]*>([^<]*)</span>~', $list, $m);
        $names = array_combine($m[2], $m[1]);
        $this->assertSame(['게시판', '게시글', '소개', '홈', '상품'], [$names['/board'], $names['/board/article'], $names['/about'], $names['/home'], $names['/shop']]);
        $this->assertSame(['제목 없음', '제목 없음', '제목 없음'], [$names['/demoname'], $names['/demoname/gone'], $names['/demoname/odd']]);
        $this->assertSame([], preg_grep('~lang:|/~', $names));
        $this->assertMatchesRegularExpression('~<h1 class="editor-title">게시글 <small>/board/article</small>~', self::get($admin, '/admin/pageEditor?class=board&method=article')->body);
    }

    /** 미리보기에 쓸 번호. 서버만 고른다 */
    private static function sample(ApiClient $admin, string $class, string $method = 'index', string $more = ''): ?array
    {
        $page = self::get($admin, "/admin/pageEditor?class=$class&method=$method$more");
        self::assertSame(200, $page->status, $page->body);
        self::assertStringNotContainsString('A PHP Error', $page->body);
        self::assertSame(1, preg_match('~"sample":(null|\{[^{}]*\}),"isPublic"~', $page->body, $m));
        return json_decode($m[1], true);
    }

    /** 게시판과 글을 비우고 시험 자료만 둔다. 끝나면 되돌린다 */
    private static function withBoards(callable $run): void
    {
        foreach (['tbl_board', 'tbl_article'] as $table) {
            TestDb::exec("CREATE TABLE {$table}_kept LIKE $table");
            TestDb::exec("INSERT INTO {$table}_kept SELECT * FROM $table");
            TestDb::exec("DELETE FROM $table");
        }
        try {
            $run();
        } finally {
            foreach (['tbl_board', 'tbl_article'] as $table) {
                TestDb::exec("DELETE FROM $table");
                TestDb::exec("INSERT INTO $table SELECT * FROM {$table}_kept");
                TestDb::exec("DROP TABLE {$table}_kept");
            }
        }
    }

    private static function board(string $access): int
    {
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, read_access, created_id) VALUES ('견본-$access', 'BRD001', '$access', 1)");
        return (int)TestDb::conn()->insert_id;
    }

    private static function article(int $board, string $open = 'Y', string $deleted = 'N'): int
    {
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_id) VALUES ($board, '견본 글', 'x', '$open', '$deleted', 1)");
        return (int)TestDb::conn()->insert_id;
    }

    /** 방문자가 로그인하지 않고 여는 자료만 견본이 된다. 편집자는 관리자로 로그인해 있다 */
    public function testPreviewSampleIsWhatVisitorsCanOpen(): void
    {
        self::needsOpenEditor();
        $admin = $this->systemAdmin();
        $this->assertNull(self::sample($admin, 'about'), '번호 없이 열리는 화면');
        self::withBoards(function () use ($admin) {
            $none = ['index' => ['key' => null, 'name' => '게시판'], 'article' => ['key' => null, 'name' => '게시글']];
            $this->assertSame($none['index'], self::sample($admin, 'board'), '자료가 없어도 편집 화면은 열린다');
            $member = self::board('member');
            $closed = self::board('none');
            $memberArticle = self::article($member);
            self::article($closed);
            $this->assertSame($none, ['index' => self::sample($admin, 'board'), 'article' => self::sample($admin, 'board', 'article')]);

            $open = self::board('public');
            $empty = self::board('public');
            self::article($open, 'N');
            self::article($open, 'Y', 'Y');
            $this->assertNull(self::sample($admin, 'board', 'article')['key'], '닫힌 글과 지운 글');
            $this->assertSame((string)$empty, self::sample($admin, 'board')['key'], '열린 글이 없으면 어느 열린 게시판이든');
            $first = self::article($open);
            $second = self::article($open);
            $this->assertSame((string)$open, self::sample($admin, 'board')['key'], '글이 있는 게시판을 먼저');
            $key = self::sample($admin, 'board', 'article')['key'];
            $this->assertSame((string)$second, $key);
            // 번호는 보낼 수 없다
            foreach (["&key=$memberArticle", "&sample=$memberArticle", "&sample[key]=$memberArticle"] as $more) $this->assertSame($key, self::sample($admin, 'board', 'article', $more)['key'], $more);

            // 견본은 비로그인 방문자에게도 열리는 주소다
            $this->assertSame(200, self::get(new ApiClient(), "/board/article/$key")->status);
            $this->assertSame(200, self::get(new ApiClient(), "/board/index/$open")->status);
            // 지우면 다음에 열 때 다른 것을, 게시판을 닫으면 없음을
            TestDb::exec("UPDATE tbl_article SET del_yn = 'Y' WHERE article_id = $second");
            $this->assertSame((string)$first, self::sample($admin, 'board', 'article')['key']);
            TestDb::exec("UPDATE tbl_board SET read_access = 'member' WHERE board_id IN ($open, $empty)");
            $this->assertSame($none, ['index' => self::sample($admin, 'board'), 'article' => self::sample($admin, 'board', 'article')]);
        });
    }

    /** 화면 이름이 아니라 블록의 설정에서 안다: 파생 프로젝트의 상품 화면, 회원 화면, 여러 자료, 조회할 수 없는 자료 */
    public function testPreviewSampleOfProjectScreens(): void
    {
        self::needsOpenEditor();
        $public = ['model' => 'Model_Article', 'where' => ['open_yn' => 'Y', 'board_id' => 7601], 'fields' => ['article_id', 'subject']];
        $record = function (string $resource): array { return ['id' => "r$resource", 'component' => 'block.record', 'settings' => ['resource' => $resource, 'bind' => ['title' => 'subject']]]; };
        $list = function (string $resource, string $filter): array { return ['id' => "l$resource", 'component' => 'block.repeat', 'settings' => ['resource' => $resource, 'filter' => $filter, 'bind' => ['title' => 'subject']]]; };
        $screen = function (array $widgets, $access = 'public'): array { return ['category' => 'blank', 'access' => $access, 'widgets' => $widgets]; };
        self::writeDemo('models/Model_Demo_Lost.php', "<?php\nrequire_once __DIR__.'/Model_Article.php';\nclass Model_Demo_Lost extends Model_Article { public string \$table = 'demo_lost'; }\n");
        self::makeDemo('demoItems', ['public' => $public, 'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
            'item' => $screen([$record('demoItems')]), 'member' => $screen([$record('demoItems')], 'member'), 'filtered' => $screen([$list('demoItems', 'subject')]),
            'both' => $screen([$record('demoItems'), $record('demolater')]), 'never' => $screen([$record('demoItems'), $record('demoother')]),
            'closed' => $screen([$record('nothing')]), 'badfilter' => $screen([$list('demoItems', 'content')]), 'broken' => $screen([$record('demolost')]),
        ]]], '', 'web');
        self::makeDemo('demoother', ['public' => ['where' => ['board_id' => 7602]] + $public], '', 'web');
        self::makeDemo('demolost', ['public' => ['model' => 'Model_Demo_Lost', 'where' => []] + $public], '', 'web');
        $admin = $this->systemAdmin();
        try {
            $first = self::article(7601);
            self::article(7602);
            $second = self::article(7601);
            // 둘 다 열리는 번호는 앞의 글뿐이다
            self::makeDemo('demolater', ['public' => ['where' => ['article_id' => $first]] + $public], '', 'web');
            $keys = [];
            foreach (['item', 'member', 'filtered', 'both', 'never', 'closed', 'badfilter', 'broken'] as $method) $keys[$method] = self::sample($admin, 'demoItems', $method)['key'];
            $this->assertSame(['item' => (string)$second, 'member' => (string)$second, 'filtered' => '견본 글', 'both' => (string)$first, 'never' => null, 'closed' => null, 'badfilter' => null, 'broken' => null], $keys);
        } finally {
            TestDb::exec('DELETE FROM tbl_article WHERE board_id IN (7601, 7602)');
        }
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
