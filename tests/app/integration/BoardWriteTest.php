<?php
/**
 * 회원 글쓰기·수정·삭제 (빌더-226, docs/builder/components.md 7-19): 읽기와 쓰기가 둘 다 열린 게시판에, 본인 글만, 제목·본문·첨부만
 */
class BoardWriteTest extends ApiTestCase
{
    private const ENV = ['APP_URL' => 'https://site.example.test', 'WEB_AUTH_API' => 'TRUE'];
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private const GRADES = ['public' => ['public', 'member'], 'member' => ['member', 'member'], 'readonly' => ['public', 'none'], 'hidden' => ['none', 'member']];

    /** @var array [이름 => 번호] */
    private static array $boards = [];
    private static array $users = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (self::GRADES as $name => [$read, $write]) {
            TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, attach_max, read_access, write_access, created_id) VALUES ('쓰기-$name', 'BRD001', 2, '$read', '$write', 1)");
            self::$boards[$name] = (int)TestDb::conn()->insert_id;
        }
    }

    public static function tearDownAfterClass(): void
    {
        $boards = implode(',', self::$boards);
        $files = "SELECT file_id FROM tbl_article_attachment WHERE article_id IN (SELECT article_id FROM tbl_article WHERE board_id IN ($boards))";
        foreach (TestDb::conn()->query("SELECT full_path FROM tbl_file WHERE file_id IN ($files)")->fetch_all() as [$path]) @unlink(FCPATH.$path);
        TestDb::exec("DELETE FROM tbl_file WHERE file_id IN ($files)");
        TestDb::exec("DELETE FROM tbl_article_attachment WHERE article_id IN (SELECT article_id FROM tbl_article WHERE board_id IN ($boards))");
        TestDb::exec("DELETE FROM tbl_article WHERE board_id IN ($boards)");
        TestDb::exec("DELETE FROM tbl_board WHERE board_id IN ($boards)");
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        foreach (self::GRADES as $name => [$read, $write]) self::setAccess($name, $read, $write);
        TestDb::exec('UPDATE tbl_board SET attach_max = 2 WHERE board_id IN ('.implode(',', self::$boards).')');
    }

    private static function setAccess(string $board, string $read, string $write): void
    {
        TestDb::exec("UPDATE tbl_board SET read_access = '$read', write_access = '$write' WHERE board_id = ".self::$boards[$board]);
    }

    /** @return array [화면처럼 세션 쿠키만 쓰는 클라이언트, user_id, 로그인 id] */
    private function member(string $grade = 'USR010', array $columns = []): array
    {
        [$id, $userId] = self::makeUser($grade, $columns);
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV)->status);
        return [$client, $userId, $id];
    }

    private static function post(?ApiClient $client, string $path, array $data = [], array $files = [], array $headers = []): ApiResponse
    {
        return ($client ?? new ApiClient())->request('POST', "/api/memberArticles/$path", $data, self::ENV, $headers, $files);
    }

    private static function open(string $path, ?ApiClient $client = null): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', $path, [], self::ENV, ['X-Requested-With: none']);
    }

    /** 글을 쓰고 번호를 돌려준다 */
    private function write(ApiClient $client, array $data = [], array $files = [], string $board = 'public'): int
    {
        TestDb::exec('DELETE FROM tbl_user_limits');
        $response = self::post($client, 'add/'.self::$boards[$board], $data + ['subject' => self::uniqueId('제목'), 'content' => '<p>본문</p>'], $files);
        $this->assertSame(201, $response->status, $response->body);
        return (int)$response->json['data'][0]['article_id'];
    }

    private static function row(int $articleId): array
    {
        return TestDb::row("SELECT * FROM tbl_article WHERE article_id = $articleId");
    }

    private static function countArticles(): int
    {
        return (int)TestDb::value('SELECT COUNT(*) FROM tbl_article');
    }

    private static function files(int $articleId): array
    {
        return TestDb::conn()->query("SELECT f.* FROM tbl_article_attachment a JOIN tbl_file f ON f.file_id = a.file_id WHERE a.article_id = $articleId ORDER BY a.sort_order")->fetch_all(MYSQLI_ASSOC);
    }

    private static function storedFiles(): array
    {
        return glob(FCPATH.'application/uploads/articles/*/*') ?: [];
    }

    private static function png(string $name = '사진.png', string $field = 'uploads[]'): array
    {
        return [$field, $name, base64_decode(self::PNG)];
    }

    private static function params(ApiResponse $response): array
    {
        return array_column($response->json['errors'] ?? [], 'param');
    }

    public function testWriteAndRead(): void
    {
        [$client, $userId, $loginId] = $this->member('USR010', ['name' => '홍길동']);
        $board = self::$boards['public'];
        $this->assertStringContainsString("/board/write/$board", self::open("/board/$board", $client)->body);
        $form = self::open("/board/write/$board", $client);
        $this->assertSame(200, $form->status, $form->body);
        $this->assertStringContainsString("/api/memberArticles/add/$board\"", $form->body);
        $this->assertMatchesRegularExpression('/<meta name="robots" content="noindex/', $form->body);
        $this->assertStringNotContainsString('A PHP Error', $form->body);

        $response = self::post($client, "add/$board", ['subject' => ' 제목 <b>  1 ', 'content' => '<h2>소제목</h2><p class="position-fixed" style="top:0">글<img src="data:image/png;base64,'.self::PNG.'"></p><a href="https://a.test/">링크</a>'], [self::png('보고서.최종.png')]);
        $this->assertSame(201, $response->status, $response->body);
        // 응답에는 글 번호만
        $this->assertSame(['article_id'], array_keys($response->json['data'][0]));
        $articleId = (int)$response->json['data'][0]['article_id'];

        $row = self::row($articleId);
        $this->assertSame([(string)$board, (string)$userId, 'Y', 'N', '제목 <b> 1'], [$row['board_id'], $row['created_id'], $row['open_yn'], $row['del_yn'], $row['subject']]);
        foreach (['position-fixed', 'style', 'data:image', '<img'] as $word) $this->assertStringNotContainsString($word, $row['content']);

        $page = self::open("/board/article/$articleId");
        $this->assertSame(200, $page->status);
        foreach (['작성자: 홍*동', '제목 &lt;b&gt; 1', '<h2>소제목</h2>', 'rel="nofollow ugc noopener"', '보고서_최종.png'] as $word) $this->assertStringContainsString($word, $page->body);
        foreach (['홍길동', $loginId, 'created_id', 'application/uploads', 'data-post-remove', '/board/modify/'] as $word) $this->assertStringNotContainsString($word, $page->body);

        // 비공개 폴더에 두고 글을 거쳐서만 준다. 관리자 게시글 화면에서도 받는다
        [$file] = self::files($articleId);
        $this->assertStringStartsWith('application/uploads/articles/', $file['full_path']);
        $this->assertSame(base64_decode(self::PNG), self::open("/board/file/$articleId/{$file['file_id']}")->body);
        $this->assertSame(base64_decode(self::PNG), $this->systemAdmin()->request('GET', "/admin/articles/downloader/{$file['file_id']}", [], self::ENV, ['X-Requested-With: none'])->body);
    }

    public function testClosedBoardsAreTheSame404(): void
    {
        [$client] = $this->member();
        $count = self::countArticles();
        $bodies = [];
        foreach ([self::$boards['readonly'], self::$boards['hidden'], 99999999, 0, 'abc'] as $board) {
            $response = self::post($client, "add/$board", ['subject' => 'a', 'content' => 'b']);
            $this->assertSame(404, $response->status, (string)$board);
            if (is_int($board) && $board > 0) $bodies[] = $response->body;
            $this->assertSame(404, self::open("/board/write/$board", $client)->status, (string)$board);
        }
        $this->assertCount(1, array_unique($bodies));
        $this->assertStringNotContainsString('/board/write/', self::open('/board/'.self::$boards['readonly'], $client)->body);

        // 비로그인: 게시판이 있든 없든 같은 답
        $bodies = [];
        foreach ([self::$boards['public'], self::$boards['hidden'], 99999999] as $board) {
            $response = self::post(null, "add/$board", ['subject' => 'a', 'content' => 'b']);
            $this->assertSame(401, $response->status);
            $bodies[] = $response->body;
            $page = self::open("/board/write/$board");
            $this->assertSame(401, $page->status);
            $this->assertStringContainsString('auth?return=%2Fboard%2Fwrite%2F', $page->body);
        }
        $this->assertCount(1, array_unique($bodies));
        $this->assertStringNotContainsString('/board/write/', self::open('/board/'.self::$boards['public'])->body);

        // 관리자 주소, GET, 다른 사이트에서 보낸 요청
        $this->assertSame(404, $this->systemAdmin()->request('POST', '/admin/api/memberArticles/add/'.self::$boards['public'], ['subject' => 'a', 'content' => 'b'], self::ENV)->status);
        $this->assertGreaterThanOrEqual(400, $client->request('GET', '/api/memberArticles/add/'.self::$boards['public'], [], self::ENV)->status);
        $this->assertSame(403, self::post($client, 'add/'.self::$boards['public'], ['subject' => 'a', 'content' => 'b'], [], ['Origin: https://evil.test'])->status);
        // 관리자 게시글 API 는 회원에게 닫혀 있다
        foreach (['/api/articles', '/admin/api/articles'] as $path) $this->assertNotContains($client->request('GET', $path, [], self::ENV)->status, [200], $path);
        $this->assertSame($count, self::countArticles());
    }

    public function testOnlyOwnOpenArticle(): void
    {
        [$owner] = $this->member();
        [$other] = $this->member();
        $articleId = $this->write($owner, ['subject' => '원래 제목']);
        $page = self::open("/board/article/$articleId", $owner);
        $this->assertStringContainsString("/board/modify/$articleId", $page->body);
        $this->assertStringContainsString("/api/memberArticles/remove/$articleId", $page->body);
        // 본인 버튼이 있는 화면이 공용 캐시에 남지 않는다
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));

        $denied = function (?ApiClient $client, int $articleId, int $status = 404) {
            TestDb::exec('DELETE FROM tbl_user_limits');
            $bodies = [];
            foreach (['edit', 'remove'] as $method) {
                $response = self::post($client, "$method/$articleId", ['subject' => '바꾼 제목', 'content' => 'x', 'open_yn' => 'Y', 'del_yn' => 'N']);
                $this->assertSame($status, $response->status, "$method $articleId");
                $bodies[] = $response->body;
            }
            $page = self::open("/board/modify/$articleId", $client);
            $this->assertSame($status, $page->status);
            $this->assertStringNotContainsString('원래 제목', implode('', $bodies).$page->body);
            return implode('', $bodies);
        };
        $missing = $denied($other, 99999999);
        $this->assertSame($missing, $denied($other, $articleId));
        $this->assertStringNotContainsString('/board/modify/', self::open("/board/article/$articleId", $other)->body);
        $denied(null, $articleId, 401);
        // 관리자도 이 길로는 남의 글을 고치지 못한다
        [$admin] = $this->member('USR001');
        $this->assertSame($missing, $denied($admin, $articleId));

        foreach (["open_yn = 'N'" => "open_yn = 'Y'", "del_yn = 'Y'" => "del_yn = 'N'"] as $close => $reopen) {
            TestDb::exec("UPDATE tbl_article SET $close WHERE article_id = $articleId");
            $before = self::row($articleId);
            $this->assertSame($missing, $denied($owner, $articleId), $close);
            $this->assertSame($before, self::row($articleId), $close);
            TestDb::exec("UPDATE tbl_article SET $reopen WHERE article_id = $articleId");
        }
        self::setAccess('public', 'none', 'member');
        $this->assertSame($missing, $denied($owner, $articleId));
        self::setAccess('public', 'public', 'member');
        $this->assertSame(['원래 제목', 'N'], [self::row($articleId)['subject'], self::row($articleId)['del_yn']]);
    }

    /** 쓰기를 닫아도 보이는 자기 글은 지운다. 고치기는 닫힌다 */
    public function testRemoveWhenWritingIsClosed(): void
    {
        [$owner] = $this->member();
        [$other] = $this->member();
        $articleId = $this->write($owner, ['subject' => '닫힌 뒤']);
        self::setAccess('public', 'member', 'none');
        $page = self::open("/board/article/$articleId", $owner)->body;
        $this->assertStringContainsString("/api/memberArticles/remove/$articleId", $page);
        $this->assertStringContainsString('js/board.js', $page);
        $this->assertStringNotContainsString('/board/modify/', $page);
        $this->assertStringNotContainsString('data-post-remove', self::open("/board/article/$articleId", $other)->body);

        $missing = self::post($other, 'remove/99999999')->body;
        foreach ([[$other, "remove/$articleId"], [$owner, "edit/$articleId"]] as [$client, $path]) {
            $response = self::post($client, $path, ['subject' => '바꿈', 'content' => 'x']);
            $this->assertSame([404, $missing], [$response->status, $response->body], $path);
        }
        $this->assertSame(404, self::open("/board/modify/$articleId", $owner)->status);
        $this->assertSame(['닫힌 뒤', 'N'], [self::row($articleId)['subject'], self::row($articleId)['del_yn']]);
        $this->assertSame(200, self::post($owner, "remove/$articleId")->status);
        $this->assertSame('Y', self::row($articleId)['del_yn']);
    }

    /** 회원 편집기가 담지 못하는 내용이 든 관리자의 글은 사용자 페이지에서 고치지 못한다. 지우기는 된다 */
    public function testAdminArticleKeepsItsFormat(): void
    {
        [$admin, $adminId] = $this->member('USR001');
        [$member, $memberId] = $this->member();
        $add = function (string $html, int $userId): int {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ('.self::$boards['public'].", '서식', '".TestDb::esc($html)."', $userId)");
            return (int)TestDb::conn()->insert_id;
        };
        $rich = '<p><span style="color:#ff0000;">글</span></p>';
        $edit = ['subject' => '바꿈', 'content' => '<p>새 글</p>'];

        $articleId = $add($rich, $adminId);
        $page = self::open("/board/article/$articleId", $admin)->body;
        $this->assertStringNotContainsString('/board/modify/', $page);
        $this->assertStringContainsString("/api/memberArticles/remove/$articleId", $page);
        $this->assertSame([404, 404], [self::open("/board/modify/$articleId", $admin)->status, self::post($admin, "edit/$articleId", $edit)->status]);
        $this->assertSame(['서식', $rich], [self::row($articleId)['subject'], self::row($articleId)['content']]);
        $this->assertSame(200, self::post($admin, "remove/$articleId")->status);

        // 담을 수 있는 관리자의 글과, 무엇이 들었든 회원의 글은 전과 같다
        $written = $this->write($admin, ['content' => '<h2>제목</h2><p>글 <a href="https://a.test/">링크</a></p><ul><li>목록</li></ul>']);
        foreach ([[$admin, $written], [$member, $add($rich, $memberId)]] as [$client, $id]) {
            $this->assertStringContainsString("/board/modify/$id", self::open("/board/article/$id", $client)->body);
            $this->assertSame([200, 200], [self::open("/board/modify/$id", $client)->status, self::post($client, "edit/$id", $edit)->status]);
        }
    }

    public function testOnlySubjectAndContentAreSaved(): void
    {
        [$client, $userId] = $this->member();
        $extra = ['article_id' => 1, 'board_id' => self::$boards['member'], 'created_id' => 1, 'updated_id' => 1, 'open_yn' => 'N', 'del_yn' => 'Y', 'parent_id' => 5, 'thumbnail' => 6, 'view_count' => 7, 'link' => 'https://a.test', 'created_dt' => '2001-01-01 00:00:00'];
        $articleId = $this->write($client, $extra);
        $check = function () use ($articleId, $userId) {
            $row = self::row($articleId);
            $this->assertSame([(string)self::$boards['public'], (string)$userId, 'Y', 'N', '0', null, '0', null], [$row['board_id'], $row['created_id'], $row['open_yn'], $row['del_yn'], $row['parent_id'], $row['thumbnail'], $row['view_count'], $row['link']]);
            $this->assertStringStartsNotWith('2001', $row['created_dt']);
            return $row;
        };
        $check();
        $response = self::post($client, "edit/$articleId", ['subject' => '새 제목', 'content' => '<p>새 본문</p>'] + $extra);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame([$articleId], array_values($response->json['data'][0]));
        $row = $check();
        $this->assertSame(['새 제목', '<p>새 본문</p>', (string)$userId], [$row['subject'], $row['content'], $row['updated_id']]);
    }

    public function testInvalidForm(): void
    {
        [$client] = $this->member();
        $count = self::countArticles();
        foreach ([
            [['content' => 'a'], ['subject']], [['subject' => "\u{200B} ", 'content' => '<p><br></p>'], ['subject', 'content']],
            [['subject' => str_repeat('가', 301), 'content' => 'a'], ['subject']], [['subject' => ['a'], 'content' => ['b']], ['subject', 'content']],
            [['subject' => 'a', 'content' => str_repeat('가', 100001)], ['content']],
            [['subject' => 'a', 'content' => '<img src="data:image/png;base64,'.self::PNG.'">'], ['content']],
            [['subject' => "a\xff", 'content' => 'b'], ['subject']],
        ] as [$data, $expected]) {
            TestDb::exec('DELETE FROM tbl_user_limits');
            $response = self::post($client, 'add/'.self::$boards['public'], $data);
            $this->assertSame([422, $expected], [$response->status, self::params($response)], $response->body);
        }
        $this->assertSame($count, self::countArticles());
        $this->write($client, ['subject' => str_repeat('가', 300), 'content' => str_repeat('가', 1000)]);
    }

    public function testRejectedFilesLeaveNothing(): void
    {
        [$client] = $this->member();
        $state = function (): array { return [self::countArticles(), (int)TestDb::value('SELECT COUNT(*) FROM tbl_file'), self::storedFiles()]; };
        $before = $state();
        foreach ([
            'svg' => [self::png(), ['uploads[]', 'a.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>']],
            'html' => [self::png(), ['uploads[]', 'a.html', '<script>alert(1)</script>']],
            'fake' => [self::png(), ['uploads[]', 'a.png', '<html><script>alert(1)</script></html>']],
            'php' => [self::png(), ['uploads[]', 'a.png.php', '<?php echo 1;']],
            'big' => [self::png(), ['uploads[]', 'a.pdf', '%PDF-1.4'.str_repeat('a', 5300000)]],
            'many' => [self::png('1.png'), self::png('2.png'), self::png('3.png')],
            'deep' => [self::png('1.png', 'uploads[a][b]')],
        ] as $name => $files) {
            TestDb::exec('DELETE FROM tbl_user_limits');
            $response = self::post($client, 'add/'.self::$boards['public'], ['subject' => 'a', 'content' => 'b'], $files);
            $this->assertSame([422, ['uploads']], [$response->status, self::params($response)], $name.$response->body);
            $this->assertSame($before, $state(), $name);
        }
    }

    public function testEditFiles(): void
    {
        [$client] = $this->member();
        [$other] = $this->member();
        $articleId = $this->write($client, [], [self::png('하나.png'), self::png('둘.png')]);
        $others = $this->write($other, [], [self::png('남의것.png')]);
        [$one, $two] = self::files($articleId);
        [$foreign] = self::files($others);
        $this->assertStringContainsString('하나.png', self::open("/board/modify/$articleId", $client)->body);

        // 한도(2)는 남는 것과 새것을 더해 본다. 거부하면 뺀 것도 되돌린다
        $edit = ['subject' => 'a', 'content' => 'b'];
        $response = self::post($client, "edit/$articleId", $edit, [self::png('셋.png')]);
        $this->assertSame([422, ['uploads']], [$response->status, self::params($response)]);
        $response = self::post($client, "edit/$articleId", $edit + ['delete_files' => [$one['file_id']]], [self::png('셋.png'), self::png('넷.png')]);
        $this->assertSame(422, $response->status);
        $response = self::post($client, "edit/$articleId", $edit + ['delete_files' => [$one['file_id']]], [['uploads[]', 'a.html', 'x']]);
        $this->assertSame(422, $response->status);
        $this->assertSame(['하나.png', '둘.png'], array_column(self::files($articleId), 'client_name'));
        $this->assertFileExists(FCPATH.$one['full_path']);

        // 남의 파일 번호는 달리지도 지워지지도 않는다
        $response = self::post($client, "edit/$articleId", $edit + ['delete_files' => [$one['file_id'], $foreign['file_id'], '0', 'x'], 'file_id' => $foreign['file_id'], 'uploads' => [$foreign['file_id']]], [self::png('셋.png')]);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame(['둘.png', '셋.png'], array_column(self::files($articleId), 'client_name'));
        $this->assertSame(['남의것.png'], array_column(self::files($others), 'client_name'));
        $this->assertSame([false, true, true], [is_file(FCPATH.$one['full_path']), is_file(FCPATH.$two['full_path']), is_file(FCPATH.$foreign['full_path'])]);
        $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_file WHERE file_id = '.$one['file_id']));
        $this->assertSame(404, self::open("/board/file/$articleId/{$one['file_id']}", $client)->status);

        // 지운 글: 첨부는 남지만 받을 수 없다
        $this->assertSame(200, self::post($client, "remove/$articleId")->status);
        $this->assertFileExists(FCPATH.$two['full_path']);
        $this->assertSame(404, self::open("/board/file/$articleId/{$two['file_id']}", $client)->status);
    }

    public function testRemoveKeepsComments(): void
    {
        [$client, $userId] = $this->member();
        $articleId = $this->write($client);
        TestDb::exec("INSERT INTO tbl_comment (article_id, content, created_id) VALUES ($articleId, '댓글', $userId)");
        $this->assertSame(200, self::post($client, "remove/$articleId")->status);
        $this->assertSame(['Y', 'Y'], [self::row($articleId)['del_yn'], self::row($articleId)['open_yn']]);
        $this->assertSame('N', TestDb::value("SELECT del_yn FROM tbl_comment WHERE article_id = $articleId"));
        $this->assertSame([404, 404], [self::open("/board/article/$articleId", $client)->status, self::post($client, "remove/$articleId")->status]);
        TestDb::exec("DELETE FROM tbl_comment WHERE article_id = $articleId");
    }

    public function testRepeatedSubmitAndLimit(): void
    {
        [$client] = $this->member();
        $data = ['subject' => self::uniqueId('반복'), 'content' => '<p>같은 글</p>'];
        $first = $this->write($client, $data, [self::png('a.b.png')]);
        $stored = self::storedFiles();
        $this->assertSame($first, $this->write($client, $data, [self::png('a.b.png')]));
        $this->assertSame($stored, self::storedFiles());
        // 첨부나 본문이 다르면 다른 글이다. 남의 똑같은 글도
        $this->assertNotSame($first, $this->write($client, $data, [self::png('c.png')]));
        $this->assertNotSame($first, $this->write($client, ['content' => '<p>같은 글 </p>.'] + $data, [self::png('a.b.png')]));
        [$other] = $this->member();
        $this->assertNotSame($first, $this->write($other, $data, [self::png('a.b.png')]));
        TestDb::exec("UPDATE tbl_article SET created_dt = created_dt - INTERVAL 2 MINUTE WHERE article_id = $first");
        $this->assertNotSame($first, $this->write($client, $data, [self::png('a.b.png')]));

        // 회원별 300초에 10. 다시 로그인해도 이어진다
        TestDb::exec('DELETE FROM tbl_user_limits');
        for ($i = 0; $i < 10; $i++) $this->assertSame(422, self::post($client, 'add/'.self::$boards['public'])->status);
        $limited = self::post($client, 'add/'.self::$boards['public'], $data);
        $this->assertSame(401, $limited->status);
        $this->assertCount(1, preg_grep('/^Retry-After: \d+/i', $limited->headers));
        $this->assertSame(422, self::post($other, 'add/'.self::$boards['public'])->status);
    }

    public function testAuthorAndRendering(): void
    {
        $html = '<p class="position-fixed vh-100"><span style="color:#ff0000;">글</span><img src="https://a.test/x.png" alt="a" /></p>';
        $show = function (int $userId) use ($html): string {
            TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ('.self::$boards['public'].", '표시', '".TestDb::esc($html)."', $userId)");
            $page = self::open('/board/article/'.TestDb::conn()->insert_id);
            $this->assertSame(200, $page->status);
            return $page->body;
        };
        // 다른 길(가져오기 등)로 들어온 회원 글도 그릴 때 거른다
        [$loginId, $userId] = self::makeUser('USR010', ['name' => '홍길']);
        $body = $show($userId);
        $this->assertStringContainsString('작성자: 홍*<', $body);
        foreach (['position-fixed', 'vh-100', 'color:#ff0000', 'a.test/x.png', $loginId, '홍길'] as $word) $this->assertStringNotContainsString($word, $body);
        foreach ([['withdraw_yn' => 'Y'], ['del_yn' => 'Y'], ['user_cd' => 'USR001', 'withdraw_yn' => 'Y']] as $columns) {
            $this->assertStringContainsString('작성자: 탈퇴한 회원', $show(self::makeUser($columns['user_cd'] ?? 'USR010', $columns)[1]));
        }
        $this->assertStringContainsString('작성자: 탈퇴한 회원', $show(99999999));
        // 관리자의 글은 그대로
        $body = $show(self::makeUser('USR001', ['name' => '김관리'])[1]);
        foreach (['작성자: 운영자', 'color:#ff0000', 'a.test/x.png'] as $word) $this->assertStringContainsString($word, $body);
        $this->assertStringNotContainsString('김관리', $body);
    }
}
