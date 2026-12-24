<?php
/**
 * 사용자 페이지 게시판 (빌더-222, docs/builder/components.md 7-19): 관리자가 연 게시판의 열린 글과 첨부만,
 * 목록·검색·쪽 수·상세·블록 요청·첨부·사이트맵에서 똑같이 나온다
 */
class BoardPageTest extends ApiTestCase
{
    private const ENV = ['APP_URL' => 'https://site.example.test'];
    private const DIR = 'public/uploads/articles/boardpage/';
    private const WRITER = ['id' => 'writerlogin', 'name' => '작성자이름', 'email' => 'writer@secret.test', 'tel' => '01099998888'];

    /** @var array [이름 => 번호] */
    private static array $boards = [];
    private static array $ids = [];
    private static array $files = [];
    private static int $writer = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        TestDb::exec("DELETE FROM tbl_user WHERE id = 'writerlogin'");
        [, self::$writer] = self::makeUser('USR001', self::WRITER);

        foreach (['open' => 'public', 'member' => 'member', 'none' => 'none', 'empty' => 'public'] as $name => $access) {
            TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, read_access, created_id) VALUES ('게시판-$name', 'BRD001', '$access', 1)");
            self::$boards[$name] = (int)TestDb::conn()->insert_id;
        }
        // 접근 칸을 보내지 않던 옛 방식으로 만든 게시판
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('게시판-old', 'BRD001', 1)");
        self::$boards['old'] = (int)TestDb::conn()->insert_id;

        $html = '<h2>본문제목</h2><p onclick="alert(1)">글</p><script>alert(1)</script><a href="javascript:alert(1)">a</a>';
        foreach ([
            // 게시판, 제목, 공개, 삭제
            'one' => ['open', '첫 글 <b>', 'Y', 'N'], 'two' => ['open', '둘째 글', 'Y', 'N'],
            'closed' => ['open', '닫힌제목', 'N', 'N'], 'deleted' => ['open', '지운제목', 'Y', 'Y'],
            'member' => ['member', '회원제목', 'Y', 'N'], 'memberclosed' => ['member', '닫힌회원제목', 'N', 'N'],
            'none' => ['none', '숨은제목', 'Y', 'N'], 'old' => ['old', '옛제목', 'Y', 'N'],
        ] as $name => [$board, $subject, $open, $deleted]) {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, open_yn, del_yn, created_id) VALUES ('.self::$boards[$board].", '".TestDb::esc($subject)."', '".TestDb::esc($html."본문-$name")."', '$open', '$deleted', ".self::$writer.')');
            self::$ids[$name] = (int)TestDb::conn()->insert_id;
            self::attach($name, $name);
        }
        // 게시판 행이 없는 글
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES (99999999, '고아제목', 'x', 1)");
        self::$ids['orphan'] = (int)TestDb::conn()->insert_id;
        // 순서를 정한 첨부는 앞에. 글에 달리지 않은 파일, 저장소에 없는 파일
        self::attach('second', 'one', '보고서 "1"\\.pdf'."\r\nX-Evil: 1", 1);
        self::attach('loose', null);
        self::attach('lost', 'two');
        unlink(FCPATH.self::DIR.'lost.html');
    }

    /** 내용이 HTML 인 파일. 공개 업로드 폴더에 둔다 */
    private static function attach(string $name, ?string $article, ?string $clientName = null, ?int $order = null): void
    {
        if (!is_dir(FCPATH.self::DIR)) mkdir(FCPATH.self::DIR, 0777, true);
        $key = self::DIR."$name.html";
        file_put_contents(FCPATH.$key, "<script>file-$name</script>");
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, created_id) VALUES ('storedname$name', 'text/html', '$key', '".self::DIR."', '$key', 'r', 'o', '".TestDb::esc($clientName ?? "첨부-$name.html")."', '.html', 1, ".self::$writer.')');
        self::$files[$name] = (int)TestDb::conn()->insert_id;
        if ($article !== null) TestDb::exec('INSERT INTO tbl_article_attachment (article_id, file_id, sort_order) VALUES ('.self::$ids[$article].', '.self::$files[$name].', '.($order ?? 'NULL').')');
    }

    public static function tearDownAfterClass(): void
    {
        TestDb::exec('DELETE FROM tbl_board WHERE board_id IN ('.implode(',', self::$boards).')');
        TestDb::exec('DELETE FROM tbl_article WHERE article_id IN ('.implode(',', self::$ids).')');
        TestDb::exec('DELETE FROM tbl_article_attachment WHERE article_id IN ('.implode(',', self::$ids).')');
        TestDb::exec('DELETE FROM tbl_file WHERE file_id IN ('.implode(',', self::$files).')');
        TestDb::exec('DELETE FROM tbl_user WHERE user_id = '.self::$writer);
        foreach (glob(FCPATH.self::DIR.'*') as $file) unlink($file);
        @rmdir(FCPATH.self::DIR);
        @unlink(APPPATH.'cache/sitemap_xml');
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        foreach (['open' => 'public', 'empty' => 'public', 'member' => 'member', 'none' => 'none'] as $name => $access) self::setAccess($name, $access);
    }

    private static function setAccess(string $board, string $access): void
    {
        TestDb::exec("UPDATE tbl_board SET read_access = '$access' WHERE board_id = ".self::$boards[$board]);
    }

    private function open(string $path, int $status = 200, ?ApiClient $client = null): ApiResponse
    {
        $page = ($client ?? new ApiClient())->request('GET', $path, [], self::ENV, ['X-Requested-With: none']);
        $this->assertSame($status, $page->status, $path.substr($page->body, 0, 500));
        $all = implode("\n", $page->headers).$page->body;
        // 작성자와 저장 위치는 어디에도 나가지 않는다
        foreach (array_merge(self::WRITER, ['닫힌제목', '지운제목', '닫힌회원제목', '고아제목', 'storedname', 'boardpage/', 'created_id', 'A PHP Error', 'alert(1)']) as $word) $this->assertStringNotContainsString($word, $all, "$path $word");
        if ($client === null) foreach (['회원제목', '숨은제목', '옛제목', '게시판-member', '게시판-none', '게시판-old'] as $word) $this->assertStringNotContainsString($word, $all, "$path $word");
        return $page;
    }

    private static function values(ApiResponse $page, string $query): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->body);
        $values = [];
        foreach ((new DOMXPath($dom))->query($query) as $node) $values[] = preg_replace('~^https?://127[^/]+~', '', trim($node->nodeValue));
        return $values;
    }

    private static function board(string $name): string
    {
        return '/board/'.self::$boards[$name];
    }

    private static function article(string $name): string
    {
        return '/board/article/'.self::$ids[$name];
    }

    private static function file(string $article, string $file): string
    {
        return '/board/file/'.self::$ids[$article].'/'.self::$files[$file];
    }

    private function member(string $grade = 'USR010'): array
    {
        [$id, $userId] = self::makeUser($grade);
        return [$this->login($id), $userId];
    }

    public function testListAndArticle(): void
    {
        $page = $this->open(self::board('open'));
        $this->assertSame([['게시판-open'], ['둘째 글', '첫 글 <b>']], [self::values($page, '//h1'), self::values($page, '//li//h2')]);
        $this->assertSame([self::article('two'), self::article('one')], self::values($page, '//h2/a/@href'));
        $this->assertSame(['https://site.example.test'.self::board('open')], self::values($page, '//link[@rel="canonical"]/@href'));
        $this->assertStringNotContainsString('본문-', $page->body);

        $this->assertSame(['첫 글 <b>'], self::values($this->open(self::board('open').'?search='.rawurlencode('첫')), '//li//h2'));
        foreach (['닫힌', '지운', '회원제', '숨은'] as $word) $this->assertSame([], self::values($this->open(self::board('open').'?search='.rawurlencode($word)), '//li//h2'), $word);
        $this->open(self::board('open').'?page=2', 404);
        $this->assertSame([], self::values($this->open(self::board('empty')), '//li//h2'));

        $page = $this->open(self::article('one'));
        $this->assertSame([['첫 글 <b>'], ['본문제목', '첨부파일']], [self::values($page, '//h1'), self::values($page, '//main//h2')]);
        $this->assertStringContainsString('본문-one', $page->body);
        $this->assertSame([], self::values($page, '//main//@onclick|//main//a[starts-with(@href, "javascript")]'));
        // 첨부의 순서와 이름. 목록으로 돌아가는 링크
        $links = '//section[@aria-labelledby = //h2/@id]//a';
        $this->assertSame([self::file('one', 'second'), self::file('one', 'one')], self::values($page, "$links/@href"));
        $this->assertSame(['pdfX-Evil: 1', '첨부-one.html'], self::values($page, $links));
        $this->assertSame([self::board('open')], self::values($page, '//p[@class="builder-back"]/a/@href'));
    }

    /** 없는 것과 닫힌 것은 구별할 수 없다 */
    public function testEverythingClosedIsTheSame404(): void
    {
        $strip = function (string $body): string { return preg_replace('~nonce="[^"]*"~', '', $body); };
        $expected = $strip($this->open('/board/99999999', 404)->body);
        $one = self::$ids['one'];
        $file = self::$files['one'];
        $paths = ['/board', '/board/0', '/board/article', '/board/article/0', "/board/article/0$one", "/board/article/{$one}abc", '/board/file', "/board/file/$file", "/board/file/$one", "/board/file/$one/0", "/board/file/$one/0$file", "/board/file/$one/{$file}a", '/board/downloader/'.$file, '/board/nothing', '/board/index/'.self::$boards['open'].'x'];
        foreach (['member', 'none', 'old'] as $name) array_push($paths, self::board($name), self::board($name).'?search=x', self::article($name), self::file($name, $name));
        foreach (['closed', 'deleted'] as $name) array_push($paths, self::article($name), self::file($name, $name));
        // 열린 글의 주소로 다른 글의 파일, 달리지 않은 파일, 잃어버린 파일
        array_push($paths, self::article('orphan'), self::file('one', 'two'), self::file('one', 'closed'), self::file('one', 'member'), self::file('one', 'loose'), self::file('two', 'lost'));
        foreach ($paths as $path) $this->assertSame($expected, $strip($this->open($path, 404)->body), $path);

        foreach (['index/d4k7m1s' => 'boards', 'index/d9p2x6h' => 'boards', 'article/d6w3c8t' => 'ids'] as $block => $list) {
            foreach (['member', 'none'] as $name) {
                $response = (new ApiClient())->request('GET', "/board/fragment/$block?key=".self::${$list}[$name]);
                $this->assertStringNotContainsString(trim(json_encode('제목'), '"'), $response->body);
                $this->assertStringNotContainsString('제목', str_replace('본문제목', '', $response->body), "$block $name");
                $this->assertSame(404, $response->status, "$block $name");
            }
            foreach (['', '?key=x', '?key[a]=1', '?key=99999999'] as $query) $this->assertSame(404, (new ApiClient())->request('GET', "/board/fragment/$block$query")->status, "$block$query");
        }
        $this->assertSame(200, (new ApiClient())->request('GET', '/board/fragment/index/d9p2x6h?key='.self::$boards['open'])->status);
    }

    public function testDownload(): void
    {
        $response = $this->open(self::file('one', 'one'));
        $this->assertSame('<script>file-one</script>', $response->body);
        $headers = implode("\n", $response->headers);
        foreach (['Content-Type: application/octet-stream', 'X-Content-Type-Options: nosniff', 'Cache-Control: private, no-store', "filename*=UTF-8''".rawurlencode('첨부-one.html'), 'Content-Length: '.strlen($response->body)] as $header) $this->assertStringContainsString($header, $headers);
        $this->assertMatchesRegularExpression('/^Content-Disposition: attachment; filename="[\x20-\x7E]+"; /m', $headers);
        $this->assertSame(1, preg_match_all('/^Cache-Control:/mi', $headers));

        $headers = implode("\n", $this->open(self::file('one', 'second'))->headers);
        $this->assertStringNotContainsString("\nX-Evil", $headers);
        // 바로 열리지 않는 비공개 폴더에 둔 첨부(업로드 설정 private)도 글을 거쳐서는 받는다
        $private = 'application/uploads/articles/boardpage/';
        if (!is_dir(FCPATH.$private)) mkdir(FCPATH.$private, 0777, true);
        file_put_contents(FCPATH.$private.'a.pdf', 'private-body');
        TestDb::exec("UPDATE tbl_file SET file_link = '{$private}a.pdf', full_path = '{$private}a.pdf' WHERE file_id = ".self::$files['second']);
        $this->assertSame('private-body', $this->open(self::file('one', 'second'))->body);
        unlink(FCPATH.$private.'a.pdf');
        rmdir(FCPATH.$private);
        // 저장소 밖을 가리키는 행
        TestDb::exec("UPDATE tbl_file SET full_path = '../../etc/passwd' WHERE file_id = ".self::$files['second']);
        $this->open(self::file('one', 'second'), 404);
    }

    public function testMemberBoard(): void
    {
        [$client, $userId] = $this->member();
        $this->assertSame(['회원제목'], self::values($this->open(self::board('member'), 200, $client), '//li//h2'));
        $this->assertSame(['회원제목'], self::values($this->open(self::article('member'), 200, $client), '//h1'));
        $response = $this->open(self::file('member', 'member'), 200, $client);
        $this->assertSame('<script>file-member</script>', $response->body);
        $this->assertStringContainsString('Cache-Control: private, no-store', implode("\n", $response->headers));
        $this->assertStringContainsString('회원제목', json_decode($client->request('GET', '/board/fragment/article/d6w3c8t?key='.self::$ids['member'])->body, true)['html']);
        // 회원에게도 닫힌 글과 닫힌 게시판은 없다
        foreach ([self::article('memberclosed'), self::file('memberclosed', 'memberclosed'), self::board('none'), self::article('none'), self::file('none', 'none')] as $path) $this->open($path, 404, $client);

        // 등급이 바뀌거나 탈퇴한 회원의 열린 세션
        foreach (["user_cd = 'USR002'", "user_cd = 'USR010', withdraw_yn = 'Y'"] as $change) {
            [$client, $userId] = $this->member();
            $this->open(self::article('member'), 200, $client);
            TestDb::exec("UPDATE tbl_user SET $change WHERE user_id = $userId");
            foreach ([self::article('member'), self::file('member', 'member'), self::board('member')] as $path) $this->open($path, 404, clone $client);
        }
    }

    /** 게시판을 닫으면 바로 모든 길이 닫힌다. 사이트맵은 캐시(10분)를 지운 뒤 본다 */
    public function testClosingTheBoard(): void
    {
        $map = function (): string {
            @unlink(APPPATH.'cache/sitemap_xml');
            return $this->open('/sitemap.xml')->body;
        };
        $paths = [self::board('open'), self::article('one'), self::file('one', 'one')];
        $body = $map();
        foreach ([self::board('open'), self::article('one'), self::article('two')] as $path) $this->assertStringContainsString("site.example.test$path</loc>", $body);
        foreach ([self::board('member'), self::board('none'), self::article('member'), self::article('none'), self::article('closed')] as $path) $this->assertStringNotContainsString("$path<", $body, $path);
        $this->assertStringNotContainsString('/board/file', $body);
        $this->assertStringNotContainsString('/board<', $body);

        foreach (['none', 'member'] as $access) {
            self::setAccess('open', $access);
            foreach ($paths as $path) $this->open($path, 404);
            $body = $map();
            foreach ([self::board('open'), self::article('one')] as $path) $this->assertStringNotContainsString("$path<", $body, $access);
        }
    }

    /** 관리자 화면·API: 새 칸의 기본은 닫힘이고, 권한 있는 관리자만 바꾼다 */
    public function testAdminSetsAccess(): void
    {
        $sys = $this->systemAdmin();
        $access = function (int $id): array { return array_values(TestDb::row("SELECT read_access, write_access FROM tbl_board WHERE board_id = $id")); };
        $data = ['board_name' => '새 게시판', 'board_cd' => 'BRD001'];
        $response = $sys->request('POST', '/admin/api/boards', $data + ['_mode' => 'create']);
        $this->assertSame(201, $response->status, $response->body);
        $id = (int)TestDb::value("SELECT MAX(board_id) FROM tbl_board WHERE board_name = '새 게시판'");
        self::$boards['new'] = $id;
        $this->assertSame(['none', 'none'], $access($id));

        $path = "/admin/api/boards/$id";
        $this->assertLessThan(300, $sys->request('PATCH', $path, ['read_access' => 'public', 'write_access' => 'member'])->status);
        $this->assertSame(['public', 'member'], $access($id));
        // 새 칸을 모르는 요청은 정한 값을 바꾸지 않는다
        $this->assertLessThan(300, $sys->request('PUT', $path, $data + ['board_id' => $id])->status);
        $this->assertSame(['public', 'member'], $access($id));
        foreach ([['read_access' => 'everyone'], ['read_access' => 'Public'], ['write_access' => 'public']] as $wrong) {
            $this->assertSame(422, $sys->request('PATCH', $path, $wrong)->status, json_encode($wrong));
        }
        $this->assertGreaterThanOrEqual(400, $sys->request('PATCH', $path, ['read_access' => ['member']])->status);
        $this->assertSame(['public', 'member'], $access($id));
        $this->assertLessThan(300, $sys->request('PATCH', $path, ['read_access' => '', 'write_access' => ''])->status);
        $this->assertSame(['none', 'none'], $access($id));

        [$member] = $this->member();
        foreach ([$member, new ApiClient()] as $client) foreach (['/admin/api', '/api'] as $api) {
            $this->assertContains($client->request('PATCH', "$api/boards/$id", ['read_access' => 'public'])->status, [401, 403, 404]);
        }
        $this->assertSame(['none', 'none'], $access($id));

        $page = $sys->request('GET', '/admin/boards')->body;
        foreach (['사용자 페이지 읽기', '로그인한 회원', '이미 쓴 것까지'] as $word) $this->assertStringContainsString($word, $page);
    }

    public function testResourceCheck(): void
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check web 2>&1', $output);
        $this->assertSame([], preg_grep('/board|article/', $output), implode("\n", $output));
    }

    /** 두 번 실행해도 되고 새 DB 와 같은 표가 된다. 있던 게시판은 닫힌다 */
    public function testMigration(): void
    {
        $create = function (): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row('SHOW CREATE TABLE tbl_board')['Create Table']); };
        $expected = $create();
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-24-board-access.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $run();
        $this->assertSame('public', TestDb::value('SELECT read_access FROM tbl_board WHERE board_id = '.self::$boards['open']));
        TestDb::exec('ALTER TABLE tbl_board DROP COLUMN read_access, DROP COLUMN write_access');
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check web 2>&1', $output);
        $this->assertCount(2, preg_grep("/^error .*'read_access' is not in the table of Model_Board - run docs.migrations/", $output), implode("\n", $output));
        $run();
        $this->assertSame($expected, $create());
        $this->assertSame('none', TestDb::value('SELECT read_access FROM tbl_board WHERE board_id = '.self::$boards['open']));
    }
}
