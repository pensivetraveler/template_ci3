<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';
require_once APPPATH.'libraries/Page_draft.php';

/**
 * ?draft={번호}: 초안으로 그린 화면과 블록 조각 (빌더-216, docs/builder/v6-visual-builder.md 3-3).
 * 초안 행은 표에 바로 넣는다 — 저장한 뒤 설정이 바뀌어 지금은 틀린 초안도 있다. 저장할 때의 검사는 PageDraftApiTest
 */
class PageDraftViewTest extends ApiTestCase
{
    use DemoResource;

    private const BOARD = 7501;
    private const ENV = ['PAGE_EDITOR' => 'file', 'APP_URL' => 'https://site.example.test'];
    private const ABOUT = ['about', 'index'];
    private const ROWS = ['resource' => 'drafty', 'bind' => ['title' => 'subject'], 'limit' => 1, 'paging' => true];

    /** @var array [이름 => article_id] */
    private static array $ids = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $page = function ($access, array $more = []): array {
            return $more + ['category' => 'blank', 'access' => $access, 'widgets' => [self::text('file1', '파일값')]];
        };
        self::makeDemo('drafty', [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
                'index' => $page('public'),
                'member' => $page('member'),
                'guest' => $page('guest'),
                'grade' => $page(['USR010']),
                'admin' => $page(['USR000']),
                'nobody' => $page('wrong'),
                'fresh' => ['widgets' => []] + $page('public'),
                'table' => $page('public', ['category' => 'list', 'type' => 'table']),
                'plain' => ['category' => 'blank', 'access' => 'public', 'redirectUri' => 'home'],
                'rows' => ['widgets' => [self::widget('rows111', 'repeat', self::ROWS)]] + $page('public'),
            ]],
            'public' => [
                'model' => 'Model_Article', 'where' => ['open_yn' => 'Y', 'board_id' => self::BOARD],
                'fields' => ['article_id', 'subject'], 'sort' => ['subject' => 'asc'], 'search' => ['subject'],
            ],
        ], '', 'web');
        self::makeDemo('draftymove', ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['noIndex' => true, 'baseMethod' => 'main'], 'methods' => ['main' => $page('public')],
        ]], '', 'web');
        self::writeDemo('models/Model_Draft_Missing.php', "<?php\nrequire_once __DIR__.'/Model_Article.php';\nclass Model_Draft_Missing extends Model_Article { public string \$table = 'draft_missing'; }\n");
        self::writeDemo('config/extra/web/web_public_config.php', "<?php\n\$config['public_draftmissing_config'] = ['model' => 'Model_Draft_Missing', 'fields' => ['article_id', 'subject']];\n");
        self::writeDemo('config/extra/web/components/block.draft-broken.php', "<?php\nreturn ['name' => 'block.draft-broken', 'version' => 1, 'kind' => 'static', 'platforms' => ['web'], 'props' => ['how' => ['type' => 'string']], 'render' => ['path' => 'block', 'view' => 'block_draft_broken'], 'save' => []];\n");
        self::writeDemo('views/web/layout/block_draft_broken.php', "<?php\necho 'HALF';\nif(\$settings['how'] === 'warning') { \$a = []; echo \$a['none']; }\nelse throw new RuntimeException('secret-detail');\n");
        foreach (['open' => ['열린글', 'Y'], 'closed' => ['닫힌글', 'N']] as $name => [$subject, $open]) {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, created_id) VALUES ('.self::BOARD.", '$subject', 'x', '$open', 1)");
            self::$ids[$name] = (int)TestDb::conn()->insert_id;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        @unlink(APPPATH.'cache/sitemap_xml');
        TestDb::exec('DELETE FROM tbl_article WHERE board_id = '.self::BOARD);
        TestDb::exec('DELETE FROM tbl_page_draft');
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    private function needsOpenEditor(): void
    {
        if (!self::devMode()) $this->markTestSkipped('운영에서는 닫혀 있다');
    }

    private static function widget(string $id, string $component, array $settings, array $more = []): array
    {
        return $more + ['id' => $id, 'component' => "block.$component", 'settings' => $settings];
    }

    private static function text(string $id, string $title, array $more = []): array
    {
        return self::widget($id, 'text', ['title' => $title], $more);
    }

    /** 초안 행을 만들고 번호를 돌려준다 */
    private static function draft(array $screen, array $target = self::ABOUT, array $more = []): int
    {
        $doc = json_encode($screen + ['seo' => [], 'sections' => [], 'widgets' => []] + $more, JSON_UNESCAPED_UNICODE);
        TestDb::exec("INSERT INTO tbl_page_draft (platform, class, method, doc, base_hash, created_dt, created_id) VALUES ('web', '$target[0]', '$target[1]', '".TestDb::esc($doc)."', '".str_repeat('a', 64)."', NOW(), 1)");
        return (int)TestDb::conn()->insert_id;
    }

    private static function get(ApiClient $client, string $path, array $env = self::ENV): ApiResponse
    {
        return $client->request('GET', $path, [], $env, ['X-Requested-With: none']);
    }

    private function open(string $path, ?ApiClient $client = null): ApiResponse
    {
        $page = self::get($client ?? $this->systemAdmin(), $path);
        $this->assertSame(200, $page->status, $path.substr($page->body, 0, 500));
        foreach (['A PHP Error', '파일값', '닫힌글', 'secret-detail', 'HALF'] as $word) $this->assertStringNotContainsString($word, $page->body, "$path $word");
        return $page;
    }

    private static function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.preg_replace('~<div class="alert [^>]*data-config-issues.*?</ul>\s*</div>~s', '', $html));
        return new DOMXPath($dom);
    }

    private static function values(string $html, string $query): array
    {
        $values = [];
        foreach (self::xpath($html)->query($query) as $node) $values[] = trim($node->nodeValue);
        return $values;
    }

    /** 블록 칸 [id => 자리 표시의 종류, 그려졌으면 ''] */
    private static function blocks(ApiResponse $page): array
    {
        $xpath = self::xpath($page->body);
        $blocks = [];
        foreach ($xpath->query('//main//*[@data-block-id]') as $node) $blocks[$node->getAttribute('data-block-id')] = $xpath->evaluate('string(.//@data-draft-notice)', $node);
        return $blocks;
    }

    private static function header(ApiResponse $response, string $name): string
    {
        return implode(', ', preg_replace('/^[^:]+:\s*/', '', preg_grep('/^'.$name.':/i', $response->headers)));
    }

    private static function strip(string $body): string
    {
        return preg_replace('~nonce="[^"]*"~', '', $body);
    }

    public function testPageIsDrawnFromTheDraft(): void
    {
        $this->needsOpenEditor();
        $visitor = new ApiClient();
        $before = self::strip(self::get($visitor, '/about')->body);
        $id = self::draft([
            'seo' => ['title' => '새 제목'], 'sections' => [['id' => 'two', 'background' => 'muted'], ['id' => 'one']],
            'widgets' => [self::text('aaa1111', '초안 하나', ['section' => 'one', 'colspan' => 6]), self::text('bbb2222', '초안 둘', ['section' => 'two'])],
        ]);

        $page = $this->open("/about?draft=$id");
        $this->assertSame(['초안 둘', '초안 하나'], self::values($page->body, '//main//h2'));
        $this->assertSame(['bbb2222' => '', 'aaa1111' => ''], self::blocks($page));
        $this->assertStringContainsString('<div class="col-md-6" data-block-id="aaa1111">', $page->body);
        $this->assertStringStartsWith('새 제목', self::values($page->body, '//title')[0]);

        // 검색·캐시에 남지 않는다. 같은 사이트의 iframe 은 지금 헤더가 허용한다
        $this->assertSame([['noindex'], 0, 0], [self::values($page->body, '//meta[@name="robots"]/@content'), substr_count($page->body, 'rel="canonical"'), substr_count($page->body, 'property="og:')]);
        $this->assertStringContainsString('no-store', self::header($page, 'Cache-Control'));
        $this->assertStringNotContainsString('public', self::header($page, 'Cache-Control'));
        $this->assertStringContainsString('noindex', self::header($page, 'X-Robots-Tag'));
        $this->assertSame('SAMEORIGIN', self::header($page, 'X-Frame-Options'));

        // 다른 사람의 화면·편집자가 연 보통 화면·사이트맵은 그대로다
        $after = self::get($visitor, '/about');
        $this->assertSame($before, self::strip($after->body));
        $this->assertSame('', self::header($after, 'X-Robots-Tag'));
        foreach (['data-block-id', '초안 하나'] as $word) $this->assertStringNotContainsString($word, self::get($this->systemAdmin(), '/about')->body);
        $this->assertStringNotContainsString('draft=', self::get($visitor, '/sitemap.xml')->body);
        // 첫 주소는 쿼리를 그대로 붙여 옮긴다
        $this->assertStringEndsWith("/home?draft=$id", self::header(self::get($this->systemAdmin(), "/?draft=$id"), 'Location'));
    }

    public function testFragmentIsDrawnFromTheDraft(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $id = self::draft(['widgets' => [self::text('new1111', '새 블록'), self::text('hollow1', '')]]);

        $response = $admin->request('GET', "/about/fragment/index/new1111?draft=$id", [], self::ENV);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame(['새 블록'], self::values($response->json['html'], '//h2'));
        $this->assertSame(['new1111', ['new1111' => ['component' => 'block.text']]], [$response->json['main'], $response->json['widgets']]);
        $this->assertStringContainsString('no-store', self::header($response, 'Cache-Control'));
        $this->assertStringContainsString('noindex', self::header($response, 'X-Robots-Tag'));

        $response = $admin->request('GET', "/about/fragment/index/hollow1?draft=$id", [], self::ENV);
        $this->assertSame([200, ['empty']], [$response->status, self::values($response->json['html'], '//@data-draft-notice')]);

        // 파일에는 없는 블록, 초안에는 없는 블록
        $this->assertSame(404, $admin->request('GET', '/about/fragment/index/new1111', [], self::ENV)->status);
        $this->assertSame(404, $admin->request('GET', "/about/fragment/index/a5k1t9w?draft=$id", [], self::ENV)->status);
        $this->assertSame(200, $admin->request('GET', '/about/fragment/index/a5k1t9w', [], self::ENV)->status);
    }

    /** 까닭이 무엇이든 같은 404 이고, 없는 화면의 404 와도 같다 */
    public function testEveryRefusalIsTheSame404(): void
    {
        $id = self::draft(['widgets' => [self::text('new1111', '초안값')]]);
        $other = self::draft(['widgets' => [self::text('new1111', '초안값')]], ['home', 'index']);
        $broken = self::draft([], ['drafty', 'index']);
        TestDb::exec("UPDATE tbl_page_draft SET doc = '{' WHERE draft_id = $broken");
        $noScreen = self::draft(['widgets' => [self::text('new1111', '초안값')]], ['drafty', 'plain']);

        $visitor = new ApiClient();
        $page = self::strip(self::get($visitor, '/about/nothing')->body);
        $fragment = $visitor->request('GET', '/about/fragment/index/none', [], self::ENV)->body;
        $check = function (ApiClient $client, string $query, string $name, array $env = self::ENV, string $path = '/about') use ($page, $fragment): void {
            $response = self::get($client, $path.$query, $env);
            $this->assertSame([404, $page], [$response->status, self::strip($response->body)], "$name $path$query");
            $this->assertStringContainsString('no-store', self::header($response, 'Cache-Control'));
            [, $class, $method] = explode('/', "$path/index");
            $response = $client->request('GET', "/$class/fragment/$method/new1111$query", [], $env);
            $this->assertSame([404, $fragment], [$response->status, $response->body], "$name $path$query fragment");
        };

        $clients = ['비로그인' => $visitor];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $clients[$grade] = $this->login(self::makeUser($grade)[0]);
        foreach ($clients as $name => $client) {
            foreach (["?draft=$id", '?draft=999999999', '?draft=x'] as $query) $check($client, $query, $name);
            // 회원만 여는 화면도 로그인 화면으로 보내지 않는다
            $check($client, "?draft=$id", $name, self::ENV, '/drafty/member');
        }

        $admin = $this->systemAdmin();
        foreach (['', 'publish', '1'] as $value) $check($admin, "?draft=$id", "PAGE_EDITOR=$value", ['PAGE_EDITOR' => $value] + self::ENV);
        if (!self::devMode()) {
            $check($admin, "?draft=$id", '운영');
            return;
        }

        foreach (['', '0', '-1', "0$id", "{$id}x", "$id%20", "%20$id", '1e3', '99999999999999999999', '999999999', (string)$other] as $value) $check($admin, "?draft=$value", 'admin');
        foreach (['?draft', "?draft[]=$id", "?draft[a]=$id"] as $query) $check($admin, $query, 'admin');
        $check($admin, "?draft=$id", '다른 화면', self::ENV, '/home');
        $check($admin, "?draft=$broken", '읽을 수 없는 초안', self::ENV, '/drafty');
        $check($admin, "?draft=$noScreen", 'widgets 가 없는 화면', self::ENV, '/drafty/plain');
        $check($admin, "?draft=$id", '없는 화면', self::ENV, '/about/nothing');

        [$login, $userId] = self::makeUser('USR000');
        $revoked = $this->login($login);
        $this->assertSame(200, self::get($revoked, "/about?draft=$id")->status);
        TestDb::exec("UPDATE tbl_user SET user_cd = 'USR001' WHERE user_id = $userId");
        $check($revoked, "?draft=$id", '강등된 관리자');
        TestDb::exec("UPDATE tbl_user SET user_cd = 'USR000' WHERE user_id = $userId");
        $this->login($login);
        $check($revoked, "?draft=$id", '다른 곳에서 로그인');
    }

    /** 세 키 밖의 값은 표에 들어 있어도 쓰지 않는다 */
    public function testDraftCannotChangeOtherKeys(): void
    {
        $this->needsOpenEditor();
        $id = self::draft(['widgets' => [self::text('new1111', '초안값')]], ['drafty', 'member'], ['access' => 'public', 'category' => 'list', 'public' => ['x' => 1], 'layout' => ['menu' => false], 'properties' => ['redirectUri' => 'home']]);
        $page = $this->open("/drafty/member?draft=$id");
        $this->assertSame([['초안값'], 1], [self::values($page->body, '//main//h2'), count(self::values($page->body, '//header'))]);
        $this->assertSame(401, self::get(new ApiClient(), '/drafty/member')->status);
    }

    /** 화면의 access 대신 편집 권한으로 연다. 초안이 아니면 전과 같다 */
    public function testEditorOpensScreensOfEveryAccess(): void
    {
        $this->needsOpenEditor();
        foreach (['member', 'guest', 'grade', 'admin', 'nobody'] as $method) {
            $id = self::draft(['widgets' => [self::text('new1111', "초안 $method")]], ['drafty', $method]);
            $this->assertSame(["초안 $method"], self::values($this->open("/drafty/$method?draft=$id")->body, '//main//h2'));
        }
        foreach (['grade', 'nobody'] as $method) $this->assertSame(403, self::get($this->systemAdmin(), "/drafty/$method")->status, $method);
    }

    /** 편집자가 아니라 그 화면의 방문자가 볼 것만 보인다 */
    public function testPreviewShowsOnlyWhatVisitorsCanSee(): void
    {
        $this->needsOpenEditor();
        $trigger = function (string $id, string $source): array { return self::widget($id, 'modal-trigger', ['label' => "버튼 $id", 'source' => $source]); };
        $repeat = ['resource' => 'drafty', 'bind' => ['title' => 'subject', 'key' => 'article_id'], 'link' => '/drafty/index'];
        $widgets = [
            self::widget('list111', 'list', ['resource' => 'drafty', 'method' => 'table']),
            self::widget('stat111', 'stat', ['resource' => 'drafty']),
            $trigger('toadmin', 'drafty/admin'), $trigger('tomembr', 'drafty/member'), $trigger('toopen1', 'drafty/index'),
            self::widget('rows111', 'repeat', $repeat),
            self::widget('secret1', 'repeat', ['resource' => 'companies'] + $repeat),
            self::widget('record1', 'record', ['resource' => 'drafty', 'bind' => ['title' => 'subject']]),
            self::widget('menu111', 'site-menu', ['links' => [['text' => '관리자만', 'url' => '/drafty/admin'], ['text' => '회원만', 'url' => '/drafty/member'], ['text' => '누구나', 'url' => '/drafty']]]),
        ];

        $id = self::draft(['widgets' => $widgets], ['drafty', 'index']);
        $page = $this->open("/drafty/index/".self::$ids['closed']."?draft=$id");
        $blocks = self::blocks($page);
        $this->assertContains($blocks['list111'], ['data', 'error']);
        $this->assertContains($blocks['stat111'], ['data', 'error']);
        $this->assertSame(['hidden', 'hidden', '', '', 'error', 'error', ''], array_values(array_slice($blocks, 2)));
        $this->assertSame(['열린글'], self::values($page->body, '//*[@data-block-id="rows111"]//h3'));
        foreach (['버튼 toadmin', '관리자만', '회원만', 'common.WIDGETS = {"list111":{"component":"block.list"'] as $word) $this->assertStringNotContainsString($word, $page->body, $word);
        $this->assertStringContainsString('누구나', $page->body);
        $this->assertSame(['열린글'], self::values($this->open('/drafty/index/'.self::$ids['open']."?draft=$id")->body, '//*[@data-block-id="record1"]//h1'));
        foreach (['closed' => ['error'], 'open' => []] as $name => $notice) {
            $response = $this->systemAdmin()->request('GET', '/drafty/fragment/index/record1?key='.self::$ids[$name]."&draft=$id", [], self::ENV);
            $this->assertSame([200, $notice], [$response->status, self::values($response->json['html'], '//@data-draft-notice')], $response->body);
        }

        // 회원 화면에서는 회원이 여는 것까지
        $id = self::draft(['widgets' => array_slice($widgets, 2, 3)], ['drafty', 'member']);
        $this->assertSame(['toadmin' => 'hidden', 'tomembr' => '', 'toopen1' => ''], self::blocks($this->open("/drafty/member?draft=$id")));
        $id = self::draft(['widgets' => array_slice($widgets, 2, 3)], ['drafty', 'nobody']);
        $this->assertSame('hidden', self::blocks($this->open("/drafty/nobody?draft=$id"))['toadmin']);
    }

    /** 회원에게만 여는 게시판의 글은, 편집자가 로그인해 있어도 누구나 여는 화면의 초안에 나오지 않는다 */
    public function testMemberRecordsAreOnlyInDraftsOfMemberScreens(): void
    {
        $this->needsOpenEditor();
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, read_access, created_id) VALUES ('회원게시판', 'BRD001', 'member', 1)");
        $board = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, open_yn, created_id) VALUES ($board, '회원만볼글', 'x', 'Y', 1)");
        try {
            $list = self::widget('list111', 'repeat', ['resource' => 'articles', 'limit' => 20, 'bind' => ['title' => 'subject']]);
            $open = self::draft(['widgets' => [$list]]);
            $member = self::draft(['widgets' => [$list]], ['drafty', 'member']);
            $record = self::draft(['widgets' => [self::widget('rec1111', 'record', ['resource' => 'boards', 'bind' => ['title' => 'board_name']])]], ['board', 'index']);
            $this->assertStringNotContainsString('회원만볼글', $this->open("/about?draft=$open")->body);
            $this->assertStringContainsString('회원만볼글', $this->open("/drafty/member?draft=$member")->body);
            $page = $this->open("/board/index/$board?draft=$record");
            $this->assertSame(['rec1111' => 'error'], self::blocks($page));
            $this->assertStringNotContainsString('회원게시판', $page->body);
        } finally {
            TestDb::exec("DELETE FROM tbl_article WHERE board_id = $board");
            TestDb::exec("DELETE FROM tbl_board WHERE board_id = $board");
        }
    }

    /** 목록 블록의 설정이 맞아도 편집자의 로그인으로 자료를 읽지 않는다 */
    public function testBlocksReadByTheBrowserKeepOnlyTheirPlace(): void
    {
        $this->needsOpenEditor();
        $id = self::draft(['widgets' => [self::widget('list111', 'list', ['resource' => 'drafty', 'method' => 'table'], ['colspan' => 8]), self::text('text111', '글')]], ['drafty', 'index']);
        $page = $this->open("/drafty?draft=$id");
        $this->assertSame(['list111' => 'data', 'text111' => ''], self::blocks($page));
        $this->assertStringContainsString('class="col-md-8" data-block-id="list111"', $page->body);
        foreach (['data-widget="list111"', 'app-page-list.js', 'HOOK_PHPTOJS_VAR_TOKEN'] as $word) $this->assertStringNotContainsString($word, $page->body);
    }

    /** 틀린 블록은 그 자리에서 알리고 나머지는 그린다 */
    public function testBrokenBlocksDoNotStopThePage(): void
    {
        $this->needsOpenEditor();
        $bind = ['title' => 'subject'];
        $id = self::draft(['sections' => [['id' => 'one'], ['id' => 'BAD ID']], 'widgets' => [
            self::text('good111', '앞'),
            self::widget('nothing', 'gone', []),
            self::widget('badlink', 'button', ['text' => '누르기', 'url' => 'javascript:alert(1)']),
            self::widget('badprop', 'text', ['title' => ['a'], 'level' => 'script']),
            self::text('nowhere', '구역 없음', ['section' => 'gone']),
            self::text('badsect', '틀린 구역', ['section' => 'BAD ID']),
            self::widget('throws1', 'draft-broken', ['how' => 'throw']),
            self::widget('warning', 'draft-broken', ['how' => 'warning']),
            self::widget('nodata1', 'repeat', ['resource' => 'draftmissing', 'bind' => $bind]),
            self::widget('adminly', 'system-config', []),
            self::text('good111', '겹침'),
            self::text('"><b>x', '틀린 id'),
            ['id' => 'onlyid1'],
            'not a block',
            self::text('good222', '뒤'),
        ]]);
        $page = $this->open("/about?draft=$id");
        $blocks = self::blocks($page);
        $this->assertSame(['앞', '뒤'], array_values(array_intersect(self::values($page->body, '//main//h2'), ['앞', '뒤', '겹침', '구역 없음', '틀린 구역', '틀린 id'])));
        foreach (['nothing', 'badlink', 'nowhere', 'badsect', 'throws1', 'warning', 'nodata1', 'adminly', 'onlyid1', 'unusable-10', 'unusable-11'] as $name) $this->assertSame('error', $blocks[$name] ?? null, $name);
        $this->assertSame(['', ''], [$blocks['good111'], $blocks['good222']]);
        $this->assertStringNotContainsString('href="javascript', $page->body);
        $this->assertStringNotContainsString('draft_missing', $page->body, 'DB 오류의 내용은 로그에만');

        foreach (['throws1', 'warning', 'nodata1', 'badlink'] as $name) {
            $response = $this->systemAdmin()->request('GET', "/about/fragment/index/$name?draft=$id", [], self::ENV);
            $this->assertSame([200, ['error']], [$response->status, self::values($response->json['html'] ?? '', '//@data-draft-notice')], $name.$response->body);
        }
    }

    /** 저장할 때 거절하는 모양이 표에 들어 있어도 화면은 열린다 */
    public function testRefusedShapesStillOpen(): void
    {
        $this->needsOpenEditor();
        foreach (json_decode(file_get_contents(FCPATH.'tests/app/fixtures/page_draft/examples.json'), true)['bad'] as $case) {
            TestDb::exec('DELETE FROM tbl_page_draft');
            $id = self::draft($case['screen']);
            $page = $this->open("/about?draft=$id");
            $this->assertStringNotContainsString('javascript:', implode(self::values($page->body, '//main//@href|//main//@src')), $case['name']);
        }
    }

    /** 저장할 때 정화했어도 그릴 때 다시 한다 */
    public function testHtmlIsSanitizedWhenDrawn(): void
    {
        $this->needsOpenEditor();
        $id = self::draft(['seo' => ['title' => '</title><script>alert(1)</script>', 'description' => ['a']], 'widgets' => [
            self::widget('html111', 'text', ['title' => '<script>alert(2)</script>', 'html' => '<p onclick="alert(3)">글</p><script>alert(4)</script><a href="javascript:alert(5)">a</a>']),
        ]]);
        $page = $this->open("/about?draft=$id");
        $xpath = self::xpath($page->body);
        $this->assertSame(0, $xpath->query('//main//script|//main//@onclick|//main//a[starts-with(@href,"javascript")]')->length);
        foreach (['<script>alert', 'alert(4)'] as $word) $this->assertStringNotContainsString($word, $page->body);
    }

    /** 블록이 없는 초안은 없는 화면이 아니라 빈 화면이다 */
    public function testEmptyDraftIsAnEmptyPage(): void
    {
        $this->needsOpenEditor();
        foreach ([self::ABOUT, ['drafty', 'fresh'], ['drafty', 'table']] as $target) {
            $id = self::draft(['sections' => [['id' => 'one']]], $target);
            $page = $this->open('/'.implode('/', $target)."?draft=$id");
            $this->assertSame([[], 1], [self::blocks($page), self::xpath($page->body)->query('//main//*[@data-widgets-empty]')->length], implode('/', $target));
            $this->assertSame(404, $this->systemAdmin()->request('GET', "/$target[0]/fragment/$target[1]?draft=$id", [], self::ENV)->status);
        }
        $this->assertSame(404, self::get(new ApiClient(), '/drafty/fresh')->status);
    }

    /** 초안에서 옮겨 가는 주소가 초안을 떨어뜨려 파일 화면을 보이지 않게 */
    public function testDraftIsNotDroppedOnTheWay(): void
    {
        $this->needsOpenEditor();
        $id = self::draft(['widgets' => [self::text('new1111', '초안값')]], ['draftymove', 'main']);
        foreach (['/draftymove', '/draftymove/main'] as $path) $this->assertSame(['초안값'], self::values($this->open("$path?draft=$id")->body, '//main//h2'), $path);

        TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, created_id) VALUES ('.self::BOARD.", '열린글2', 'x', 'Y', 1)");
        $id = self::draft(['widgets' => [self::widget('rows111', 'repeat', self::ROWS)]], ['drafty', 'index']);
        $page = $this->open("/drafty?draft=$id");
        $this->assertStringEndsWith("/drafty?draft=$id&page=2", self::values($page->body, '//a[@rel="next"]/@href')[0]);
        $this->assertSame([(string)$id], self::values($page->body, '//form//input[@name="draft"]/@value'));
        $this->assertSame(['열린글2'], self::values($this->open("/drafty?draft=$id&page=2")->body, '//main//h3'));
        $this->assertSame(['rows111' => 'error'], self::blocks($this->open("/drafty?draft=$id&page=9")));

        // 사이트 초안은 번호의 이름이 다르다
        TestDb::exec("INSERT INTO tbl_page_draft (platform, class, method, doc, base_hash, created_id) VALUES ('web', '_site', '_site', '{}', '".str_repeat('0', 64)."', 1)");
        $id = (int)TestDb::conn()->insert_id;
        $page = $this->open("/drafty/rows?site_draft=$id");
        $this->assertStringEndsWith("/drafty/rows?site_draft=$id&page=2", self::values($page->body, '//a[@rel="next"]/@href')[0]);
        $this->assertSame([[(string)$id], []], [self::values($page->body, '//form//input[@name="site_draft"]/@value'), self::values($page->body, '//form//input[@name="draft"]/@value')]);
        $this->assertSame(['열린글2'], self::values($this->open("/drafty/rows?site_draft=$id&page=2")->body, '//main//h3'));
    }

    /** draft 가 없는 요청은 초안 표가 없어도 된다 */
    public function testOrdinaryRequestsDoNotReadDrafts(): void
    {
        $clients = [new ApiClient(), $this->systemAdmin()];
        TestDb::exec('RENAME TABLE tbl_page_draft TO tbl_page_draft_away');
        try {
            foreach ($clients as $client) {
                foreach (['/about', '/home', '/about/fragment/index/a5k1t9w'] as $path) $this->assertSame(200, self::get($client, $path)->status, $path);
            }
        } finally {
            TestDb::exec('RENAME TABLE tbl_page_draft_away TO tbl_page_draft');
        }
    }
}
