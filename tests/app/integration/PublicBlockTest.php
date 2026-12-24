<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 공개 데이터를 그리는 블록: block.repeat 의 resource 와 block.record (빌더-203, docs/builder/components.md 7-17).
 * 무엇이 나가는지는 Public_reader 가 정한다(PublicDataTest). 여기서는 화면이 그것을 넓히지 않는지, 주소·검색 정보·404 를 본다
 */
class PublicBlockTest extends ApiTestCase
{
    use DemoResource;

    private const BOARD = 7401;
    private const ENV = ['APP_URL' => 'https://site.example.test', 'APP_NAME' => 'Site', 'APP_NAME_KR' => '사이트'];
    private const X = '"><script>alert(1)</script>';

    /** @var array [이름 => article_id] */
    private static array $ids = [];
    private static int $file = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $w = function (string $id, string $component, array $settings): array { return ['id' => $id, 'component' => "block.$component", 'settings' => $settings]; };
        $page = function (array $widgets, array $more = []): array { return $more + ['category' => 'blank', 'access' => 'public', 'widgets' => $widgets]; };
        $list = ['resource' => 'pubshop', 'bind' => ['title' => 'subject', 'image' => 'thumbnail', 'key' => 'article_id'], 'link' => '/pubshop/item'];
        $record = ['resource' => 'pubshop', 'bind' => ['title' => 'subject', 'image' => 'thumbnail', 'text' => ['field' => 'content', 'format' => 'html']]];
        self::makeDemo('pubshop', [
            'route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
                'index' => $page([$w('main', 'repeat', $list + ['paging' => true, 'limit' => 2])]),
                'two' => $page([
                    $w('a', 'repeat', $list + ['limit' => 1]),
                    $w('b', 'repeat', $list + ['paging' => true, 'limit' => 3]),
                    $w('c', 'repeat', $list + ['paging' => true, 'limit' => 1]),
                ]),
                'none' => $page([$w('main', 'repeat', ['resource' => 'pubempty', 'paging' => true] + $list)]),
                'by' => $page([$w('main', 'repeat', $list + ['paging' => true, 'limit' => 2, 'filter' => 'subject'])]),
                'byhidden' => $page([$w('main', 'repeat', $list + ['filter' => 'created_id'])]),
                'item' => $page([$w('r', 'record', $record), $w('p', 'record', ['level' => 'h2', 'bind' => ['text' => 'content', 'title' => 'subject']] + $record)],
                    ['seo' => ['title' => '상품', 'description' => '기본 설명', 'bind' => ['title' => 'subject', 'image' => 'thumbnail']]]),
                'code' => $page([$w('r', 'record', ['resource' => 'pubshopcode', 'bind' => ['title' => 'cd_name']])]),
                'codes' => $page([$w('l', 'repeat', ['resource' => 'pubshopcode', 'bind' => ['title' => 'cd_name', 'key' => 'cmb_cd'], 'link' => '/pubshop/code'])]),
                'member' => $page([$w('r', 'record', $record)], ['access' => 'member']),
                'closed' => $page([$w('r', 'record', ['resource' => 'companies'] + $record)]),
                'badrecord' => $page([$w('r', 'record', ['bind' => ['title' => 'subject', 'text' => 'created_id']] + $record)]),
                'badlists' => $page([
                    $w('ok', 'text', ['title' => 'here']),
                    $w('l1', 'repeat', ['resource' => 'companies'] + $list),
                    $w('l2', 'repeat', ['bind' => ['title' => 'subject', 'text' => 'created_id']] + $list),
                    $w('l3', 'repeat', $list + ['items' => [['title' => 'both']]]),
                    $w('l4', 'repeat', ['bind' => 'subject'] + $list),
                    $w('l5', 'repeat', ['resource' => ['pubshop']] + $list),
                    $w('l6', 'repeat', ['link' => 'javascript:alert(1)', 'limit' => 'x'] + $list),
                ]),
            ]],
            'public' => [
                'model' => 'Model_Article',
                'where' => ['open_yn' => 'Y', 'board_id' => self::BOARD],
                'fields' => ['article_id', 'subject', 'content', 'thumbnail', 'created_dt'],
                'sort' => ['created_dt' => 'desc', 'title' => ['subject' => 'asc']],
                'search' => ['subject'],
                'limit' => 4,
            ],
        ], '', 'web');
        self::writeDemo('config/extra/web/web_public_config.php', "<?php\n"
            .'$config["public_pubempty_config"] = '.var_export(['model' => 'Model_Article', 'where' => ['board_id' => self::BOARD + 9], 'fields' => ['article_id', 'subject', 'thumbnail'], 'search' => ['subject']], true).";\n"
            .'$config["public_pubshopcode_config"] = '.var_export(['model' => 'Model_Sys_Code', 'where' => ['big_cd' => 'BRD'], 'fields' => ['cmb_cd', 'cd_name']], true).";\n");

        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, created_id) VALUES ('x', 'image/png', 'public/uploads/demo/open.png', 'x', 'x', 'x', 'x', 'x', '.png', 1, 1)");
        self::$file = (int)TestDb::conn()->insert_id;
        $html = '<h2>본문</h2><p onclick="alert(1)">글</p><script>alert(1)</script><a href="javascript:alert(1)">a</a><img src=x onerror=alert(1)>';
        $rows = [
            // 제목, 본문, 공개, 삭제, 날짜, 파일
            'evil' => [self::X, $html, 'Y', 'N', '2001-01-05', self::$file],
            'lang' => ['lang:Cancel', 'lang:Cancel', 'Y', 'N', '2001-01-04', null],
            'c' => ['다 글', 'c', 'Y', 'N', '2001-01-03', null],
            'b' => ['나 글', 'b', 'Y', 'N', '2001-01-02', null],
            'a' => ['가 글 & 100%', 'a', 'Y', 'N', '2001-01-01', null],
            'closed' => ['닫힌글', 'hidden-content', 'N', 'N', '2001-01-09', null],
            'deleted' => ['지운글', 'hidden-content', 'Y', 'Y', '2001-01-09', null],
        ];
        foreach ($rows as $name => [$subject, $content, $open, $deleted, $date, $file]) {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_dt, thumbnail, created_id) VALUES ('.self::BOARD.", '".TestDb::esc($subject)."', '".TestDb::esc($content)."', '$open', '$deleted', '$date', ".($file ?? 'NULL').', 1)');
            self::$ids[$name] = (int)TestDb::conn()->insert_id;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        TestDb::exec('DELETE FROM tbl_article WHERE board_id = '.self::BOARD);
        TestDb::exec('DELETE FROM tbl_file WHERE file_id = '.self::$file);
        parent::tearDownAfterClass();
    }

    private function open(string $path, int $status = 200, array $env = []): ApiResponse
    {
        $page = (new ApiClient())->request('GET', $path, [], $env + self::ENV, ['X-Requested-With: none']);
        $this->assertSame($status, $page->status, $path.substr($page->body, 0, 500));
        foreach (['닫힌글', '지운글', 'hidden-content', 'A PHP Error', '<script', 'BuilderWidgets'] as $word) $this->assertStringNotContainsString($word, $page->body, "$path $word");
        return $page;
    }

    private static function xpath(string $body): DOMXPath
    {
        $dom = new DOMDocument();
        // 개발 환경의 설정 경고는 빼고 본다
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.preg_replace('~<div class="alert [^>]*data-config-issues.*?</ul>\s*</div>~s', '', $body));
        return new DOMXPath($dom);
    }

    private static function values(ApiResponse $page, string $query): array
    {
        $values = [];
        foreach (self::xpath($page->body)->query($query) as $node) $values[] = trim($node->nodeValue);
        return $values;
    }

    /** 주소에서 사이트 주소를 뺀 것 */
    private static function links(ApiResponse $page, string $query): array
    {
        return array_map(function ($url) { return preg_replace('~^https?://[^/]+~', '', $url); }, self::values($page, $query));
    }

    /** @return string[] [robots, canonical] */
    private static function index(ApiResponse $page): array
    {
        return [implode(self::values($page, '//meta[@name="robots"]/@content')), str_replace(self::ENV['APP_URL'], '', implode(self::values($page, '//link[@rel="canonical"]/@href')))];
    }

    public function testListAndPages(): void
    {
        $page = $this->open('/pubshop');
        $this->assertSame([self::X, 'lang:Cancel'], self::values($page, '//li//h3'), '레코드의 글은 이스케이프만 하고 번역하지 않는다');
        $this->assertSame(['/pubshop/item/'.self::$ids['evil'], '/pubshop/item/'.self::$ids['lang']], self::links($page, '//h3/a/@href'));
        $this->assertSame(['/public/uploads/demo/open.png'], self::links($page, '//main//img/@src'));
        $this->assertSame([''], self::values($page, '//main//img/@alt'));
        $this->assertSame([['1'], ['/pubshop?page=2'], []], [self::values($page, '//nav//a[@aria-current="page" and contains(@class,"page-link")]'), self::links($page, '//a[@rel="next"]/@href'), self::values($page, '//a[@rel="prev"]')]);
        $this->assertSame(['', '/pubshop'], self::index($page));

        // 다른 요청 값은 옮기지 않는다. 첫 쪽의 주소는 하나다
        $page = $this->open('/pubshop?page=2&utm=1&open_yn=N&limit=9&where[open_yn]=N');
        $this->assertSame(['다 글', '나 글'], self::values($page, '//li//h3'));
        $this->assertSame(['/pubshop', '/pubshop', '/pubshop?page=2', '/pubshop?page=3', '/pubshop?page=3'], self::links($page, '//a[contains(@class,"page-link")]/@href'));
        $this->assertSame(['', '/pubshop?page=2'], self::index($page));
        $this->assertStringContainsString('<meta property="og:url" content="https://site.example.test/pubshop?page=2">', $page->body);

        foreach (['0', '1', 'x', '-1', '2abc'] as $value) $this->assertSame(['', '/pubshop'], self::index($this->open("/pubshop?page=$value")), $value);
        foreach (['4', '999999999999'] as $value) $this->open("/pubshop?page=$value", 404);
    }

    public function testSearchAndSort(): void
    {
        $page = $this->open('/pubshop?search='.rawurlencode('글').'&x=1');
        $this->assertSame(['다 글', '나 글'], self::values($page, '//li//h3'));
        $this->assertSame(['/pubshop?search=%EA%B8%80&page=2'], self::links($page, '//a[@rel="next"]/@href'));
        $this->assertSame(['noindex', ''], self::index($page));
        $this->assertSame([['글'], ['main-search'], ['/pubshop']], [self::values($page, '//input[@name="search"]/@value'), self::values($page, '//label/@for'), self::links($page, '//form/@action')]);
        $this->assertSame(['가 글 & 100%'], self::values($this->open('/pubshop?page=2&search='.rawurlencode('글')), '//li//h3'));

        // 정렬은 적어 둔 이름만 링크와 폼에 남는다
        $page = $this->open('/pubshop?sort=title&search='.rawurlencode('글'));
        $this->assertSame(['가 글 & 100%', '나 글'], self::values($page, '//li//h3'));
        $this->assertSame([['/pubshop?search=%EA%B8%80&sort=title&page=2'], ['title']], [self::links($page, '//a[@rel="next"]/@href'), self::values($page, '//input[@type="hidden" and @name="sort"]/@value')]);
        $this->assertSame(['noindex', ''], self::index($this->open('/pubshop?sort=title')));
        foreach (['created_dt', 'content', 'x"y'] as $sort) $this->assertSame([['', '/pubshop'], []], [self::index($page = $this->open('/pubshop?sort='.rawurlencode($sort))), self::values($page, '//input[@name="sort"]')], $sort);

        $page = $this->open('/pubshop?search='.rawurlencode(self::X.'없음'));
        $this->assertSame([['검색 결과가 없습니다.'], [self::X.'없음'], []], [self::values($page, '//*[@role="status"]'), self::values($page, '//input[@name="search"]/@value'), self::values($page, '//li//h3')]);
        $this->open('/pubshop?page=2&search='.rawurlencode('없음'), 404);
        $this->assertSame(['표시할 데이터가 없습니다'], self::values($this->open('/pubshop/none'), '//*[@role="status"]'));
    }

    /** 주소의 값으로 거르는 목록. 값은 공개 칸에서만 찾고, 쪽·대표 주소에 값이 남는다 */
    public function testFilterByAddress(): void
    {
        $path = '/pubshop/by/'.rawurlencode('다 글');
        $page = $this->open("$path?subject=x&filter=x");
        $this->assertSame([['다 글'], ['', $path], [$path]], [self::values($page, '//li//h3'), self::index($page), self::links($page, '//form/@action')]);
        $this->assertSame([], self::values($this->open("$path?search=".rawurlencode('나')), '//li//h3'));
        // 열린 값이 없는 것과 닫힌 행의 값은 같다
        foreach (['없는글', '닫힌'] as $value) $this->assertSame([], self::values($this->open('/pubshop/by/'.rawurlencode($value)), '//li//h3'), $value);
        foreach (['by', 'by/%FF', 'by/'.str_repeat('a', 300)] as $wrong) $this->open("/pubshop/$wrong", 404);
        $this->assertSame([], self::values($this->open('/pubshop/byhidden/1'), '//li//h3'), '공개 칸이 아니면 그리지 않는다');
        $this->assertStringContainsString('다 글', json_decode((new ApiClient())->request('GET', '/pubshop/fragment/by/main?key='.rawurlencode('다 글'))->body, true)['html']);
        $this->assertSame(404, (new ApiClient())->request('GET', '/pubshop/fragment/by/main')->status);
    }

    /** 쪽·검색을 받는 목록은 한 화면에 하나다 */
    public function testListsDoNotShareTheRequest(): void
    {
        $page = $this->open('/pubshop/two?page=2');
        $this->assertSame([[self::X], ['나 글', '가 글 & 100%'], [self::X]], [self::values($page, '//*[@data-widget="a"]//h3'), self::values($page, '//*[@data-widget="b"]//h3'), self::values($page, '//*[@data-widget="c"]//h3')]);
        $this->assertCount(1, self::values($page, '//form'));
        $this->assertSame([], self::values($page, '//*[@data-widget="a" or @data-widget="c"]//nav'));
        $this->assertSame([self::X], self::values($this->open('/pubshop/two?search=x'), '//*[@data-widget="a"]//h3'));
        // 받는 목록이 없는 화면은 요청을 보지 않는다
        $this->assertSame(['', '/pubshop/codes'], self::index($this->open('/pubshop/codes?page=99&search=x')));
    }

    public function testRecord(): void
    {
        $id = self::$ids['evil'];
        $page = $this->open("/pubshop/item/$id?page=9");
        $this->assertSame([[self::X], [self::X]], [self::values($page, '//h1'), self::values($page, '//*[@data-widget="p"]/h2')]);
        $this->assertSame(['본문'], self::values($page, '//*[@data-widget="r"]/h2'), 'format html 만 HTML 이다');
        $this->assertStringContainsString('&lt;h2&gt;본문', $page->body);
        $xpath = self::xpath($page->body);
        $this->assertSame(0, $xpath->query('//main//@*[starts-with(name(),"on")]|//main//a[starts-with(@href,"javascript")]')->length);

        $this->assertSame([self::X.' - 사이트'], self::values($page, '//title'));
        $this->assertSame(['기본 설명'], self::values($page, '//meta[@name="description"]/@content'));
        // 요청의 Host 가 아니라 설정에 적은 주소다
        $this->assertSame(['https://site.example.test/public/uploads/demo/open.png'], self::values($page, '//meta[@property="og:image"]/@content'));
        $this->assertSame(['', "/pubshop/item/$id"], self::index($page));
        $this->assertSame(['', "/pubshop/item/$id"], self::index($this->open("/pubshop/item/$id/junk")));
        $this->assertSame(['lang:Cancel - 사이트'], self::values($this->open('/pubshop/item/'.self::$ids['lang']), '//title'));

        // 글자 키
        $this->assertContains('/pubshop/code/BRD001', self::links($this->open('/pubshop/codes'), '//h3/a/@href'));
        $this->assertSame(['', '/pubshop/code/BRD001'], self::index($this->open('/pubshop/code/%42RD001')));
    }

    public function testMissingRecordsAreTheSame404(): void
    {
        $strip = function (string $body): string { return preg_replace('~nonce="[^"]*"~', '', $body); };
        $expected = $strip($this->open('/pubshop/item/99999999', 404)->body);
        $this->assertStringContainsString('href="#content"', $expected, '사용자용 404 화면');
        $id = self::$ids['a'];
        foreach (['item/'.self::$ids['closed'], 'item/'.self::$ids['deleted'], 'item', 'item/0', "item/0$id", "item/{$id}abc", "item/-$id", "item/$id%20", 'item/%FF', "item?key=$id", "closed/$id", 'closed', "badrecord/$id", 'code/BRD000', 'code/none'] as $path) {
            $this->assertSame($expected, $strip($this->open("/pubshop/$path", 404)->body), $path);
        }
        // 회원 화면은 있는지 없는지보다 로그인을 먼저 본다
        foreach ([$id, 99999999] as $key) $this->assertSame(401, (new ApiClient())->request('GET', "/pubshop/member/$key", [], [], ['X-Requested-With: none'])->status);
    }

    public function testBadSettingsShowNothing(): void
    {
        $page = $this->open('/pubshop/badlists?page=99');
        $this->assertSame(['here'], self::values($page, '//main//h2'));
        foreach (['l1', 'l2', 'l3', 'l4', 'l5'] as $id) $this->assertSame([], self::values($page, "//*[@data-widget='$id']"), $id);
        $this->assertSame([4, 0], [count(self::values($page, '//*[@data-widget="l6"]//h3')), count(self::values($page, '//*[@data-widget="l6"]//a'))]);
    }

    /** 블록 하나만 따로 받을 때도 같은 규칙이다 */
    public function testFragment(): void
    {
        $id = self::$ids['c'];
        $get = function (string $path) { return (new ApiClient())->request('GET', $path); };
        $this->assertStringContainsString('다 글', json_decode($get("/pubshop/fragment/item/r?key=$id")->body, true)['html']);
        foreach (['', '?key='.self::$ids['closed'], '?key=item', "?key[a]=$id"] as $query) {
            $response = $get("/pubshop/fragment/item/r$query");
            $this->assertSame([404, ['msg']], [$response->status, array_keys(json_decode($response->body, true))], $query);
        }
        $html = json_decode($get('/pubshop/fragment/index?page=2')->body, true)['html'];
        $this->assertStringContainsString('lang:Cancel', $html);
        foreach (['<nav', '<form', '다 글'] as $word) $this->assertStringNotContainsString($word, $html);
    }

    /** 한글 키도 화면과 블록 요청이 같은 레코드를 열고, 없는 키·틀린 키는 둘 다 404 */
    public function testFragmentKeyIsReadLikeTheAddress(): void
    {
        TestDb::exec("INSERT INTO tbl_sys_code (cmb_cd, big_cd, sml_cd, cd_name, cd_srt, use_yn, created_dt) VALUES ('BRD가', 'BRD', '가', '한글 키', 99, 'Y', NOW())");
        try {
            $key = rawurlencode('BRD가');
            $this->assertStringContainsString('한글 키', $this->open("/pubshop/code/$key")->body);
            $response = (new ApiClient())->request('GET', "/pubshop/fragment/code/r?key=$key");
            $this->assertSame(200, $response->status, $response->body);
            $this->assertStringContainsString('한글 키', json_decode($response->body, true)['html']);
            foreach ([rawurlencode('없음'), '%FF', '%3Cb%3E', str_repeat('a', 300)] as $wrong) {
                $this->assertSame(404, (new ApiClient())->request('GET', "/pubshop/fragment/code/r?key=$wrong")->status, $wrong);
            }
            // 다른 블록의 키 규칙은 그대로
            $this->assertSame(400, (new ApiClient())->request('GET', "/pubshop/fragment/index/main?key=$key")->status);
        } finally {
            TestDb::exec("DELETE FROM tbl_sys_code WHERE cmb_cd = 'BRD가'");
        }
    }

    public function testResourceCheck(): void
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check web 2>&1', $output);
        $errors = implode("\n", preg_grep('/^error /', $output));
        foreach (["closed.widgets[0].settings.resource: 'companies' has no public section", "badrecord.widgets[0].settings.bind.text: 'created_id'", 'two.widgets[2].settings.paging', 'badlists.widgets[3].settings.resource: use items or resource'] as $message) $this->assertStringContainsString($message, $errors);
        foreach (['methods.index.', 'methods.item.', 'methods.code', 'methods.none.'] as $path) $this->assertStringNotContainsString("pubshop.$path", $errors);
    }
}
