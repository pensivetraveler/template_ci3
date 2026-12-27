<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 사용자 페이지의 댓글 (빌더-235, docs/builder/components.md 7-19): 글과 게시판이 열려 있고 댓글을 연 게시판에서만,
 * 자기 댓글만, 내용만. 지운 댓글과 회원의 개인 정보는 나가지 않는다
 */
class BoardCommentTest extends ApiTestCase
{
    use DemoResource;

    private const ENV = ['APP_URL' => 'https://site.example.test', 'WEB_AUTH_API' => 'TRUE'];
    /** [읽기, 댓글]. 글쓰기는 모두 닫혀 있다(공지) */
    private const GRADES = ['public' => ['public', 'member'], 'member' => ['member', 'member'], 'readonly' => ['public', 'read'], 'none' => ['public', 'none'], 'hidden' => ['none', 'member']];

    /** @var array [이름 => 게시판 번호], [이름 => 그 게시판의 글 번호] */
    private static array $boards = [];
    private static array $articles = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (self::GRADES as $name => [$read, $comment]) {
            TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, read_access, comment_access, created_id) VALUES ('댓글-$name', 'BRD001', '$read', '$comment', 1)");
            self::$boards[$name] = (int)TestDb::conn()->insert_id;
            self::$articles[$name] = self::addArticle($name);
        }
        self::makeDemo('commentpage', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => [
            'index' => ['category' => 'blank', 'access' => 'public', 'widgets' => [
                ['id' => 'r', 'component' => 'block.record', 'settings' => ['resource' => 'articles', 'bind' => ['title' => 'subject', 'text' => 'content']]],
            ]],
        ]]], '', 'web');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        $boards = implode(',', self::$boards);
        TestDb::exec("DELETE FROM tbl_comment WHERE article_id IN (SELECT article_id FROM tbl_article WHERE board_id IN ($boards))");
        TestDb::exec("DELETE FROM tbl_article WHERE board_id IN ($boards)");
        TestDb::exec("DELETE FROM tbl_board WHERE board_id IN ($boards)");
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        TestDb::exec('ROLLBACK');
        foreach (self::GRADES as $name => [$read, $comment]) self::setAccess($name, $read, $comment);
    }

    private static function setAccess(string $board, string $read, string $comment): void
    {
        TestDb::exec("UPDATE tbl_board SET read_access = '$read', comment_access = '$comment' WHERE board_id = ".self::$boards[$board]);
    }

    private static function addArticle(string $board): int
    {
        TestDb::exec('INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ('.self::$boards[$board].", '글-$board', '본문', 1)");
        return (int)TestDb::conn()->insert_id;
    }

    private static function addComment(int $articleId, string $content, int $userId = 1, int $parentId = 0, string $delYn = 'N'): int
    {
        TestDb::exec("INSERT INTO tbl_comment (article_id, parent_id, depth, content, del_yn, created_id) VALUES ($articleId, $parentId, ".($parentId ? 1 : 0).", '".TestDb::esc($content)."', '$delYn', $userId)");
        return (int)TestDb::conn()->insert_id;
    }

    /** @return array [세션 쿠키만 쓰는 클라이언트, user_id, 로그인 id] */
    private function member(string $grade = 'USR010', array $columns = []): array
    {
        [$id, $userId] = self::makeUser($grade, $columns);
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV)->status);
        return [$client, $userId, $id];
    }

    private static function post(?ApiClient $client, string $path, array $data = [], array $headers = []): ApiResponse
    {
        return ($client ?? new ApiClient())->request('POST', "/api/memberComments/$path", $data, self::ENV, $headers);
    }

    private static function open(int $articleId, ?ApiClient $client = null, string $query = ''): ApiResponse
    {
        return ($client ?? new ApiClient())->request('GET', "/board/article/$articleId$query", [], self::ENV, ['X-Requested-With: none']);
    }

    /** 댓글을 쓰고 번호를 돌려준다 */
    private function write(ApiClient $client, int $articleId, array $data = []): int
    {
        TestDb::exec('DELETE FROM tbl_user_limits');
        $response = self::post($client, "add/$articleId", $data + ['content' => self::uniqueId('댓글')]);
        $this->assertSame(201, $response->status, $response->body);
        // 응답에는 댓글 번호만
        $this->assertSame(['comment_id'], array_keys($response->json['data'][0]));
        return (int)$response->json['data'][0]['comment_id'];
    }

    private static function row(int $commentId): array
    {
        return TestDb::row("SELECT * FROM tbl_comment WHERE comment_id = $commentId");
    }

    private static function countComments(): int
    {
        return (int)TestDb::value('SELECT COUNT(*) FROM tbl_comment');
    }

    /** 화면에 보이는 댓글의 번호, 보이는 차례로 */
    private static function shown(ApiResponse $page): array
    {
        preg_match_all('/id="comment-(\d+)"/', $page->body, $m);
        return array_map('intval', $m[1]);
    }

    public function testWriteReplyAndRead(): void
    {
        [$client, $userId, $loginId] = $this->member('USR010', ['name' => '홍길동']);
        [$other] = $this->member('USR010', ['name' => '김철']);
        $articleId = self::addArticle('public');
        $page = self::open($articleId, $client);
        $this->assertSame(200, $page->status);
        foreach (['아직 댓글이 없습니다', "/api/memberComments/add/$articleId\"", 'js/board.js', '<template data-comment-template>'] as $word) $this->assertStringContainsString($word, $page->body);

        $first = $this->write($client, $articleId, ['content' => " <script>alert(1)</script>\r\n둘째 \u{202E}줄 https://a.test "]);
        $second = $this->write($other, $articleId);
        $reply = $this->write($other, $articleId, ['content' => '답글이다', 'parent_id' => $first]);
        $row = self::row($first);
        $this->assertSame([(string)$articleId, '0', '0', 'N', (string)$userId, "<script>alert(1)</script>\n둘째 줄 https://a.test"], [$row['article_id'], $row['parent_id'], $row['depth'], $row['del_yn'], $row['created_id'], $row['content']]);
        $this->assertSame([(string)$first, '1'], [self::row($reply)['parent_id'], self::row($reply)['depth']]);

        // 비로그인: 읽기만. 답글은 그 댓글 아래에
        $page = self::open($articleId);
        $this->assertSame([$first, $reply, $second], self::shown($page));
        foreach (['홍*동', '김*', "&lt;script&gt;alert(1)&lt;/script&gt;\n둘째 줄 https://a.test</pre>", '댓글 3<', 'auth?return=%2Fboard%2Farticle%2F'.$articleId.'"'] as $word) $this->assertStringContainsString($word, $page->body);
        foreach (['홍길동', $loginId, 'created_id', 'memberComments', 'data-comment-edit', '<script>alert(1)', 'href="https://a.test', 'js/board.js', 'A PHP Error'] as $word) $this->assertStringNotContainsString($word, $page->body);
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));

        // 고치고 지우는 버튼은 자기 댓글에만
        $body = self::open($articleId, $client)->body;
        $this->assertSame([1, 2], [substr_count($body, 'data-comment-edit>'), substr_count($body, 'data-comment-reply=')]);
        $this->assertStringNotContainsString($loginId, $body);

        // 관리자 화면의 목록에도 그대로 나온다
        $list = $this->systemAdmin()->request('GET', "/admin/api/comments?article_id=$articleId")->json['data'];
        $this->assertSame([2, 1], [count($list), count(array_merge(...array_column($list, 'reply_list')))]);
    }

    public function testClosedAreTheSame404(): void
    {
        [$client, $userId] = $this->member();
        $closed = self::addArticle('public');
        TestDb::exec("UPDATE tbl_article SET open_yn = 'N' WHERE article_id = $closed");
        $deleted = self::addArticle('public');
        TestDb::exec("UPDATE tbl_article SET del_yn = 'Y' WHERE article_id = $deleted");

        $bodies = [];
        foreach ([$closed, $deleted, self::$articles['hidden'], self::$articles['readonly'], self::$articles['none'], 99999999] as $articleId) {
            $commentId = self::addComment($articleId, '숨은 댓글', $userId);
            $before = [self::row($commentId), self::countComments()];
            // 쓰기만 닫은 게시판의 삭제는 testRemoveWhenWritingIsClosed
            foreach (array_merge(["add/$articleId", "edit/$commentId"], $articleId === self::$articles['readonly'] ? [] : ["remove/$commentId"]) as $path) {
                $response = self::post($client, $path, ['content' => '바꿈']);
                $this->assertSame(404, $response->status, $path);
                $bodies[] = $response->body;
            }
            $this->assertSame($before, [self::row($commentId), self::countComments()]);
            TestDb::exec("DELETE FROM tbl_comment WHERE comment_id = $commentId");
        }
        foreach (['edit/99999999', 'remove/99999999'] as $path) $bodies[] = self::post($client, $path, ['content' => '바꿈'])->body;
        $this->assertCount(1, array_unique($bodies));
        foreach (['add/0', 'add/abc', 'edit/01', 'remove/1x'] as $path) $this->assertSame(404, self::post($client, $path, ['content' => '바꿈'])->status, $path);

        // 비로그인: 글이 있든 없든 같은 답
        $bodies = [];
        foreach ([self::$articles['public'], self::$articles['hidden'], 99999999] as $articleId) foreach (['add', 'edit', 'remove'] as $method) {
            $response = self::post(null, "$method/$articleId", ['content' => '바꿈']);
            $this->assertSame(401, $response->status);
            $bodies[] = $response->body;
        }
        $this->assertCount(1, array_unique($bodies));

        // 관리자 주소, GET, 다른 사이트에서 보낸 요청, 회원에게 닫힌 관리자 댓글 API
        $articleId = self::$articles['public'];
        $count = self::countComments();
        $this->assertSame(404, $this->systemAdmin()->request('POST', "/admin/api/memberComments/add/$articleId", ['content' => 'a'], self::ENV)->status);
        $this->assertGreaterThanOrEqual(400, $client->request('GET', "/api/memberComments/add/$articleId", [], self::ENV)->status);
        $this->assertSame(403, self::post($client, "add/$articleId", ['content' => 'a'], ['Origin: https://evil.test'])->status);
        foreach (['/api/comments', '/admin/api/comments'] as $path) foreach (['GET', 'POST'] as $method) {
            $this->assertNotContains($client->request($method, $path, ['article_id' => $articleId, 'content' => 'a'], self::ENV)->status, [200, 201], $path);
        }
        $this->assertSame($count, self::countComments());
    }

    /** 게시판이 정한 만큼만 보인다. 회원 게시판의 댓글은 회원에게만 */
    public function testReadAccess(): void
    {
        [$client, $userId] = $this->member();
        $ids = [];
        foreach (array_keys(self::GRADES) as $name) $ids[$name] = self::addComment(self::$articles[$name], "보이나-$name", $userId);

        $this->assertStringNotContainsString('comments', self::open(self::$articles['none'], $client)->body);
        $this->assertStringNotContainsString('보이나', self::open(self::$articles['none'], $client, '?comment='.$ids['none'])->body);
        $page = self::open(self::$articles['readonly'], $client);
        $this->assertStringContainsString('보이나-readonly', $page->body);
        foreach (['data-comment-edit>', 'data-comment-reply', '<template', '<noscript><p'] as $word) $this->assertStringNotContainsString($word, $page->body);
        $this->assertStringContainsString('data-comment-remove>', $page->body);
        $this->assertStringNotContainsString('memberComments', self::open(self::$articles['readonly'])->body);
        $this->assertStringNotContainsString('auth?return', self::open(self::$articles['readonly'])->body);

        foreach ([self::$articles['member'], self::$articles['hidden']] as $articleId) {
            $page = self::open($articleId);
            $this->assertSame([404, false], [$page->status, strpos($page->body, '보이나')]);
        }
        $this->assertStringContainsString('보이나-member', self::open(self::$articles['member'], $client)->body);

        // 글 블록만 따로 그린 것도 같다
        $fragment = (new ApiClient())->request('GET', '/board/fragment/article/d6w3c8t?key='.self::$articles['public'], [], self::ENV);
        $this->assertSame(200, $fragment->status, $fragment->body);
        $this->assertStringContainsString('보이나-public', $fragment->json['html'] ?? $fragment->body);
        $this->assertSame(404, (new ApiClient())->request('GET', '/board/fragment/article/d6w3c8t?key='.self::$articles['member'], [], self::ENV)->status);
    }

    public function testOnlyOwnComment(): void
    {
        [$owner, $ownerId] = $this->member();
        [$other] = $this->member();
        [$admin] = $this->member('USR001');
        $articleId = self::addArticle('public');
        $commentId = $this->write($owner, $articleId, ['content' => '처음']);
        $missing = self::post($other, 'edit/99999999', ['content' => 'a'])->body;
        foreach ([$other, $admin] as $client) foreach (['edit', 'remove'] as $method) {
            $response = self::post($client, "$method/$commentId", ['content' => '바꿈', 'created_id' => 1]);
            $this->assertSame([404, $missing], [$response->status, $response->body]);
        }
        $this->assertSame(['처음', 'N'], [self::row($commentId)['content'], self::row($commentId)['del_yn']]);

        $extra = ['comment_id' => 1, 'article_id' => self::$articles['none'], 'created_id' => 1, 'updated_id' => 1, 'del_yn' => 'Y', 'depth' => 5, 'created_dt' => '2001-01-01 00:00:00'];
        $this->assertSame(200, self::post($owner, "edit/$commentId", ['content' => '고침', 'parent_id' => 1] + $extra)->status);
        $added = $this->write($owner, $articleId, $extra);
        foreach ([$commentId, $added] as $id) {
            $row = self::row($id);
            $this->assertSame([(string)$articleId, '0', '0', 'N', (string)$ownerId], [$row['article_id'], $row['parent_id'], $row['depth'], $row['del_yn'], $row['created_id']]);
            $this->assertStringStartsNotWith('2001', $row['created_dt']);
        }
        $this->assertSame('고침', self::row($commentId)['content']);

        $this->assertSame(200, self::post($owner, "remove/$commentId")->status);
        $this->assertSame('Y', self::row($commentId)['del_yn']);
        foreach (['edit', 'remove'] as $method) $this->assertSame(404, self::post($owner, "$method/$commentId", ['content' => '다시'])->status);
        $this->assertSame([$added], self::shown(self::open($articleId, $owner)));
    }

    /** 쓰기를 닫아도 보이는 자기 댓글은 지운다. 남의 것·없는 것·보이지 않는 것은 같은 404 */
    public function testRemoveWhenWritingIsClosed(): void
    {
        [$owner, $ownerId] = $this->member();
        [$other] = $this->member();
        $articleId = self::addArticle('readonly');
        $commentId = self::addComment($articleId, '내 댓글', $ownerId);
        $this->assertSame([1, 0], [substr_count(self::open($articleId, $owner)->body, 'data-comment-remove>'), substr_count(self::open($articleId, $other)->body, 'data-comment-remove>')]);
        $this->assertStringContainsString('js/board.js', self::open($articleId, $owner)->body);

        $missing = self::post($other, 'remove/99999999')->body;
        $denied = self::post($other, "remove/$commentId");
        $this->assertSame([404, $missing], [$denied->status, $denied->body]);
        foreach ([['public', 'none'], ['none', 'read']] as [$read, $comment]) {
            self::setAccess('readonly', $read, $comment);
            $denied = self::post($owner, "remove/$commentId");
            $this->assertSame([404, $missing], [$denied->status, $denied->body], "$read $comment");
        }
        self::setAccess('readonly', 'member', 'read');
        $this->assertSame(404, self::post($owner, "edit/$commentId", ['content' => '고침'])->status);
        $this->assertSame(['내 댓글', 'N'], [self::row($commentId)['content'], self::row($commentId)['del_yn']]);
        $this->assertSame(200, self::post($owner, "remove/$commentId")->status);
        $this->assertSame('Y', self::row($commentId)['del_yn']);
        $this->assertSame(404, self::post($owner, "remove/$commentId")->status);
    }

    /** 관리자 화면: 회원이 쓴 댓글은 글 메뉴의 삭제 권한이 있는 운영자(파트너)가 지운다. 수정은 본인만, 관리자끼리는 본인만(시스템 관리자는 모두) */
    public function testOperatorRemovesMemberComment(): void
    {
        self::grant('USR002', 'articles', '010100');
        [$operatorId, $operator] = self::makeUser('USR002');
        $admin = self::makeUser('USR001')[1];
        [$member, $memberId] = $this->member();
        $gone = self::makeUser('USR010', ['del_yn' => 'Y'])[1];
        $articleId = self::addArticle('public');
        $ids = ['member' => self::addComment($articleId, '비밀이었던 말', $memberId), 'admin' => self::addComment($articleId, '관리자', $admin), 'mine' => self::addComment($articleId, '운영자', $operator),
            'gone' => self::addComment($articleId, '지운 계정', $gone), 'missing' => self::addComment($articleId, '없는 계정', 99999999)];
        $replies = ['member' => self::addComment($articleId, '회원 답글', $memberId, $ids['member']), 'admin' => self::addComment($articleId, '관리자 답글', $admin, $ids['member'])];

        $flags = function (ApiClient $client) use ($articleId): array {
            $flags = [];
            foreach ($client->request('GET', "/admin/api/comments?article_id=$articleId")->json['data'] as $comment) {
                foreach (array_merge([$comment], $comment['reply_list']) as $row) {
                    // 등급은 화면에 내지 않는다
                    $this->assertSame(['name', 'id'], array_keys($row['creater']));
                    $flags[$row['comment_id']] = [$row['mine_yn'], $row['editable_yn'], $row['removable_yn']];
                }
            }
            return $flags;
        };
        $client = $this->login($operatorId);
        $expected = [$ids['member'] => [false, false, true], $ids['admin'] => [false, false, false], $ids['mine'] => [true, true, true], $ids['gone'] => [false, false, true], $ids['missing'] => [false, false, true], $replies['member'] => [false, false, true], $replies['admin'] => [false, false, false]];
        $this->assertEquals($expected, $flags($client));

        // 삭제 권한이 없으면 읽기·쓰기 권한이 있어도 자기 댓글만
        self::grant('USR002', 'articles', '111011');
        foreach ($flags($client) as $id => $flag) $this->assertSame(array_fill(0, 3, $id === $ids['mine']), $flag);
        foreach ([$ids['member'], $ids['gone'], $replies['member']] as $id) $this->assertSame(403, $client->request('DELETE', "/admin/api/comments/$id")->status);
        self::grant('USR002', 'articles', '010100');
        $this->assertSame([[false, true, true]], array_values(array_unique($flags($this->systemAdmin()), SORT_REGULAR)));

        $edit = ['article_id' => $articleId, 'content' => '고침', 'parent_id' => 0, 'depth' => 0];
        foreach ([$ids['member'], $ids['admin'], $ids['gone'], $replies['member']] as $id) $this->assertSame(403, $client->request('PUT', "/admin/api/comments/$id", $edit)->status);
        foreach ([$ids['admin'], $replies['admin']] as $id) $this->assertSame(403, $client->request('DELETE', "/admin/api/comments/$id")->status);
        // 다른 공통 검사는 그대로: 다른 사이트의 요청, 관리자가 아닌 회원, 사용자 페이지의 주소
        $this->assertSame(403, $client->request('DELETE', "/admin/api/comments/{$ids['member']}", [], [], ['Origin: https://evil.test'])->status);
        $this->assertSame(403, $member->request('DELETE', "/admin/api/comments/{$ids['gone']}")->status);
        $this->assertSame(404, $client->request('DELETE', "/api/comments/{$ids['member']}")->status);
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_comment WHERE article_id = $articleId AND (del_yn = 'Y' OR content = '고침')"));

        foreach ([$ids['member'], $ids['gone'], $ids['missing'], $replies['member'], $ids['mine']] as $id) {
            $response = $client->request('DELETE', "/admin/api/comments/$id");
            $this->assertSame([200, 'Y'], [$response->status, self::row($id)['del_yn']], $response->body);
        }
        // 사용자 페이지에는 "지운 댓글" 자리와 남은 답글이 보인다
        $page = self::open($articleId);
        $this->assertSame([$ids['member'], $replies['admin'], $ids['admin']], self::shown($page));
        foreach (['지운 댓글입니다.', '관리자 답글'] as $word) $this->assertStringContainsString($word, $page->body);
        $this->assertStringNotContainsString('비밀이었던', $page->body);
        $this->assertSame(200, $this->systemAdmin()->request('DELETE', "/admin/api/comments/{$ids['admin']}")->status);
    }

    /** 관리자(USR001)는 글 메뉴의 읽기 권한만으로 회원의 댓글을 등록·수정·삭제한다. 다른 관리자의 것은 아니다 */
    public function testAdminManagesMemberComment(): void
    {
        self::grant('USR001', 'articles', '010000');
        [$adminId, $admin] = self::makeUser('USR001');
        $memberId = $this->member()[1];
        $partner = self::makeUser('USR002')[1];
        $articleId = self::addArticle('public');
        $member = self::addComment($articleId, '회원', $memberId);
        $reply = self::addComment($articleId, '회원 답글', $memberId, $member);
        $missing = self::addComment($articleId, '없는 계정', 99999999);
        $others = [self::addComment($articleId, '다른 관리자', self::makeUser('USR001')[1]), self::addComment($articleId, '파트너', $partner)];
        $client = $this->login($adminId);
        try {
            $body = ['article_id' => $articleId, 'content' => '고침', 'parent_id' => 0, 'depth' => 0];
            $this->assertSame(201, $client->request('POST', '/admin/api/comments', ['content' => '등록'] + $body)->status);
            $this->assertSame((string)$admin, TestDb::value("SELECT created_id FROM tbl_comment WHERE article_id = $articleId AND content = '등록'"));

            $flags = [];
            foreach ($client->request('GET', "/admin/api/comments?article_id=$articleId")->json['data'] as $comment) {
                foreach (array_merge([$comment], $comment['reply_list']) as $row) $flags[$row['comment_id']] = [$row['mine_yn'], $row['editable_yn'], $row['removable_yn']];
            }
            foreach ([$member, $reply, $missing] as $id) $this->assertSame([false, true, true], $flags[$id]);
            foreach ($others as $id) $this->assertSame([false, false, false], $flags[$id]);

            foreach ($others as $id) {
                foreach (['PUT', 'POST', 'PATCH'] as $method) $this->assertSame(403, $client->request($method, "/admin/api/comments/$id", $body)->status, $method);
                $this->assertSame(403, $client->request('DELETE', "/admin/api/comments/$id")->status);
                $this->assertSame('N', self::row($id)['del_yn']);
                $this->assertNotSame('고침', self::row($id)['content']);
            }

            // 내용만 바뀌고 글쓴이와 답글 자리는 그대로다
            foreach ([$reply => 'PUT', $member => 'POST', $missing => 'PATCH'] as $id => $method) {
                $before = self::row($id);
                $response = $client->request($method, "/admin/api/comments/$id", ['created_id' => $admin] + $body);
                $this->assertSame(200, $response->status, "$method $response->body");
                $after = self::row($id);
                $this->assertSame('고침', $after['content']);
                foreach (['created_id', 'parent_id', 'depth', 'article_id', 'created_dt', 'del_yn'] as $column) $this->assertSame($before[$column], $after[$column], $column);
            }
            foreach ([$reply, $member, $missing] as $id) {
                $this->assertSame(200, $client->request('DELETE', "/admin/api/comments/$id")->status);
                $this->assertSame('Y', self::row($id)['del_yn']);
            }
        } finally {
            self::grant('USR001', 'articles');
        }
    }

    public function testParentAndDeletedComment(): void
    {
        [$client] = $this->member('USR010', ['name' => '지운이']);
        [$other] = $this->member();
        $articleId = self::addArticle('public');
        $parent = $this->write($client, $articleId, ['content' => '비밀이었던 말']);
        $reply = $this->write($other, $articleId, ['parent_id' => $parent]);
        $foreign = self::addComment(self::$articles['public'], '다른 글의 댓글');
        $gone = self::addComment($articleId, '없는 댓글', 1, 0, 'Y');

        // 답글의 답글, 다른 글의 댓글, 지운 댓글, 틀린 값
        $count = self::countComments();
        foreach ([$reply, $foreign, $gone, 99999999, 0, '', 'abc', [$parent]] as $wrong) {
            $response = self::post($client, "add/$articleId", ['content' => '답글', 'parent_id' => $wrong]);
            $this->assertSame(404, $response->status, json_encode($wrong));
        }
        $this->assertSame($count, self::countComments());

        // 답글이 있는 댓글을 지우면 자리만 남는다
        $this->assertSame(200, self::post($client, "remove/$parent")->status);
        foreach ([$client, $other, null] as $reader) {
            $page = self::open($articleId, $reader);
            $this->assertSame([$parent, $reply], self::shown($page));
            foreach (['지운 댓글입니다.', '댓글 1<'] as $word) $this->assertStringContainsString($word, $page->body);
            foreach (['비밀이었던', '지*이', '지운이'] as $word) $this->assertStringNotContainsString($word, $page->body);
        }
        $this->assertSame(404, self::post($client, "add/$articleId", ['content' => '답글', 'parent_id' => $parent])->status);
        // 남은 답글은 고칠 수 있고, 답글까지 지우면 자리도 없어진다
        $this->assertSame(200, self::post($other, "edit/$reply", ['content' => '고친 답글'])->status);
        $this->assertSame(200, self::post($other, "remove/$reply")->status);
        $this->assertSame([], self::shown(self::open($articleId)));

        // 다른 글의 댓글이나 답글에 달린 답글은 보이지 않는다(예전 자료)
        self::addComment($articleId, '엉뚱한 답글', 1, $foreign);
        $this->assertSame([], self::shown(self::open($articleId)));
    }

    public function testInvalidContent(): void
    {
        [$client] = $this->member();
        $articleId = self::$articles['public'];
        $count = self::countComments();
        foreach ([[], ['content' => " \r\n\u{200B}\u{3164}"], ['content' => ['a']], ['content' => "a\xff"], ['content' => str_repeat('가', 1001)], ['content' => str_repeat('a', 200000)]] as $data) {
            $response = self::post($client, "add/$articleId", $data);
            $this->assertSame([422, ['content']], [$response->status, array_column($response->json['errors'] ?? [], 'param')], $response->body);
        }
        $this->assertSame($count, self::countComments());
        // 줄바꿈은 한 글자로 센다
        $content = str_repeat("가나다\r\n", 249).'가나다라';
        $this->assertSame(1000, mb_strlen(self::row($this->write($client, $articleId, ['content' => $content]))['content']));
    }

    public function testPages(): void
    {
        [$client, $userId] = $this->member();
        $articleId = self::addArticle('public');
        $first = self::addComment($articleId, '첫 댓글', $userId);
        $tops = [];
        for ($i = 0; $i < 5; $i++) $tops[] = self::addComment($articleId, "댓글 $i", $userId);
        $replies = [];
        for ($i = 0; $i < 60; $i++) $replies[] = self::addComment($articleId, "답글 $i", $userId, $first);

        // 댓글과 답글을 함께 50줄씩. 답글로 시작하는 쪽에는 그 댓글을 한 번 더
        $page = self::open($articleId);
        $this->assertSame(array_merge([$first], array_slice($replies, 0, 49)), self::shown($page));
        $this->assertStringContainsString("/board/article/$articleId?comments=2#comments\"", $page->body);
        $this->assertStringContainsString('댓글 66<', $page->body);
        $last = array_merge([$first], array_slice($replies, 49), $tops);
        foreach (['?comments=2', '?comments=99', '?comment='.$tops[4], '?comment='.$replies[49]] as $query) $this->assertSame($last, self::shown(self::open($articleId, null, $query)), $query);
        // 틀린 값과 이 글에 없는 댓글은 첫 쪽
        $foreign = self::addComment(self::$articles['none'], '다른 글');
        foreach (['?comments=0', '?comments[]=2', '?comments=-1', '?comment[]=1', '?comment=abc', "?comment=$foreign", '?comment='.$replies[48]] as $query) $this->assertSame($first, self::shown(self::open($articleId, null, $query))[0], $query);
        $this->assertCount(50, self::shown(self::open($articleId, null, "?comment=$foreign")));
        // 검색 엔진에는 글 주소 하나만
        $this->assertStringContainsString("<link rel=\"canonical\" href=\"https://site.example.test/board/article/$articleId\"", self::open($articleId, null, '?comments=2')->body);

        $new = $this->write($client, $articleId);
        $this->assertContains($new, self::shown(self::open($articleId, $client, "?comment=$new")));
    }

    public function testRepeatedSubmitAndLimit(): void
    {
        [$client] = $this->member();
        [$other] = $this->member();
        $articleId = self::addArticle('public');
        $data = ['content' => '같은 댓글'];
        $first = $this->write($client, $articleId, $data);
        $this->assertSame($first, $this->write($client, $articleId, $data));
        // 자리가 다르거나 남이 쓴 것은 다른 댓글이다
        $this->assertNotSame($first, $this->write($client, $articleId, $data + ['parent_id' => $first]));
        $this->assertNotSame($first, $this->write($other, $articleId, $data));
        TestDb::exec("UPDATE tbl_comment SET created_dt = created_dt - INTERVAL 2 MINUTE WHERE comment_id = $first");
        $this->assertNotSame($first, $this->write($client, $articleId, $data));

        TestDb::exec('DELETE FROM tbl_user_limits');
        for ($i = 0; $i < 20; $i++) $this->assertSame(422, self::post($client, "add/$articleId")->status);
        $limited = self::post($client, "add/$articleId", $data);
        $this->assertSame(401, $limited->status);
        $this->assertCount(1, preg_grep('/^Retry-After: \d+/i', $limited->headers));
        $this->assertSame(422, self::post($other, "add/$articleId")->status);
    }

    /** 판정과 저장 사이에 글이 닫히거나 부모 댓글이 지워지지 않는다: 먼저 잠근 쪽이 끝난 다음의 상태로 판정한다 */
    public function testWaitsForTheOneWhoIsClosing(): void
    {
        [$client, $userId] = $this->member();
        $articleId = self::addArticle('public');
        $commentId = self::addComment($articleId, '처음', $userId);
        $boardId = self::$boards['public'];
        foreach ([
            ["add/$articleId", ['content' => '새 댓글'], "UPDATE tbl_article SET open_yn = 'N' WHERE article_id = $articleId", "UPDATE tbl_article SET open_yn = 'Y' WHERE article_id = $articleId"],
            ["edit/$commentId", ['content' => '고침'], "UPDATE tbl_article SET open_yn = 'N' WHERE article_id = $articleId", "UPDATE tbl_article SET open_yn = 'Y' WHERE article_id = $articleId"],
            ["add/$articleId", ['content' => '새 댓글'], "UPDATE tbl_board SET comment_access = 'read' WHERE board_id = $boardId", "UPDATE tbl_board SET comment_access = 'member' WHERE board_id = $boardId"],
            ["add/$articleId", ['content' => '답글', 'parent_id' => $commentId], "UPDATE tbl_comment SET del_yn = 'Y' WHERE comment_id = $commentId", "UPDATE tbl_comment SET del_yn = 'N' WHERE comment_id = $commentId"],
            ["edit/$commentId", ['content' => '고침'], "UPDATE tbl_comment SET del_yn = 'Y' WHERE comment_id = $commentId", "UPDATE tbl_comment SET del_yn = 'N' WHERE comment_id = $commentId"],
        ] as [$path, $data, $close, $reopen]) {
            $before = self::countComments();
            TestDb::exec('START TRANSACTION');
            TestDb::exec($close);
            $socket = $this->send($client, "/api/memberComments/$path", $data);
            // 잠금을 기다리는 동안은 답이 없다
            $wait = [$socket];
            $none = null;
            $this->assertSame(0, stream_select($wait, $none, $none, 1), "$path did not wait");
            TestDb::exec('COMMIT');
            $answer = stream_get_contents($socket);
            fclose($socket);
            $this->assertMatchesRegularExpression('#^HTTP/\S+ 404#', $answer, "$path $close");
            $this->assertSame(['처음', $before], [self::row($commentId)['content'], self::countComments()]);
            TestDb::exec($reopen);
        }
    }

    /** 남의 댓글이면 글의 잠금을 기다리지 않고 답한다. 댓글을 잠근 채 기다리면 글을 잠근 주인의 저장과 교착된다 */
    public function testOthersDoNotWaitForTheArticle(): void
    {
        [, $ownerId] = $this->member();
        [$other] = $this->member();
        $articleId = self::addArticle('public');
        $commentId = self::addComment($articleId, '처음', $ownerId);
        TestDb::exec('START TRANSACTION');
        TestDb::exec("SELECT article_id FROM tbl_article WHERE article_id = $articleId FOR UPDATE");
        foreach (['edit', 'remove'] as $method) {
            $socket = $this->send($other, "/api/memberComments/$method/$commentId", ['content' => '남의 글']);
            $wait = [$socket];
            $none = null;
            $this->assertSame(1, stream_select($wait, $none, $none, 10), "$method waited");
            $this->assertMatchesRegularExpression('#^HTTP/\S+ 404#', stream_get_contents($socket));
            fclose($socket);
        }
        TestDb::exec('ROLLBACK');
        $this->assertSame('처음', self::row($commentId)['content']);
    }

    /** 답을 기다리지 않고 보낸다 @return resource */
    private function send(ApiClient $client, string $path, array $data)
    {
        $body = http_build_query($data);
        $socket = stream_socket_client('tcp://'.substr(ApiClient::base(), 7), $code, $message, 5);
        $cookies = implode('; ', array_map(function ($name, $value) { return "$name=$value"; }, array_keys($client->cookies), $client->cookies));
        fwrite($socket, "POST $path HTTP/1.0\r\nHost: 127.0.0.1\r\nX-Requested-With: XMLHttpRequest\r\nCookie: $cookies\r\nX-Test-Env: ".base64_encode(json_encode(self::ENV))
            ."\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n\r\n$body");
        stream_set_timeout($socket, 30);
        return $socket;
    }

    /** 이름은 한 번에 읽는다. 탈퇴한 회원·관리자의 이름, 관리자가 전에 쓴 HTML */
    public function testAuthorsAndOldContent(): void
    {
        $articleId = self::addArticle('public');
        self::addComment($articleId, '<img src=x onerror=alert(1)><b>굵게</b>', self::makeUser('USR001', ['name' => '김관리'])[1]);
        self::addComment($articleId, "앞\u{202E}뒤", self::makeUser('USR010', ['name' => '박탈퇴', 'withdraw_yn' => 'Y'])[1]);
        self::addComment($articleId, '누구', 99999999);
        $body = self::open($articleId)->body;
        foreach (['<strong>운영자</strong>', '&lt;img src=x onerror=alert(1)&gt;&lt;b&gt;굵게&lt;/b&gt;', '>앞뒤<'] as $word) $this->assertStringContainsString($word, $body);
        $this->assertSame(2, substr_count($body, '<strong>탈퇴한 회원</strong>'));
        foreach (['<img src=x', '김관리', '박탈퇴', '박*퇴'] as $word) $this->assertStringNotContainsString($word, $body);
    }

    /** 댓글은 게시판의 글 화면에만 있다. 같은 글을 block.record 로 보이는 다른 화면에는 나오지 않는다 */
    public function testOtherScreens(): void
    {
        self::addComment(self::$articles['public'], '댓글 하나');
        foreach (['/board/'.self::$boards['public'] => '댓글-public', '/commentpage/'.self::$articles['public'] => '글-public'] as $path => $title) {
            $page = (new ApiClient())->request('GET', $path, [], self::ENV, ['X-Requested-With: none']);
            $this->assertSame(200, $page->status, $path);
            $this->assertStringContainsString($title, $page->body);
            foreach (['id="comments"', '댓글 하나'] as $word) $this->assertStringNotContainsString($word, $page->body, $path);
        }
    }

    public function testAdminSetsAccess(): void
    {
        $sys = $this->systemAdmin();
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, read_access, created_id) VALUES ('새 게시판', 'BRD001', 'public', 1)");
        $id = self::$boards['new'] = (int)TestDb::conn()->insert_id;
        $access = function () use ($id): string { return TestDb::value("SELECT comment_access FROM tbl_board WHERE board_id = $id"); };
        $this->assertSame('none', $access());
        foreach (['member', 'read'] as $value) {
            $this->assertLessThan(300, $sys->request('PATCH', "/admin/api/boards/$id", ['comment_access' => $value])->status);
            $this->assertSame($value, $access());
        }
        $this->assertSame(422, $sys->request('PATCH', "/admin/api/boards/$id", ['comment_access' => 'public'])->status);
        // 새 칸을 모르는 요청은 정한 값을 바꾸지 않는다
        $this->assertLessThan(300, $sys->request('PATCH', "/admin/api/boards/$id", ['board_name' => '이름'])->status);
        $this->assertSame('read', $access());
        $this->assertLessThan(300, $sys->request('PATCH', "/admin/api/boards/$id", ['comment_access' => ''])->status);
        $this->assertSame('none', $access());
        $page = $sys->request('GET', '/admin/boards')->body;
        foreach (['사용자 페이지 댓글', '로그인한 회원이 쓰기', '이미 쓴 댓글도'] as $word) $this->assertStringContainsString($word, $page);
    }

    /** 두 번 실행해도 되고 새 DB 와 같은 표가 된다. 있던 게시판의 댓글은 보이지 않는다 */
    public function testMigration(): void
    {
        $create = function (): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row('SHOW CREATE TABLE tbl_board')['Create Table']); };
        $access = function (): string { return TestDb::value('SELECT comment_access FROM tbl_board WHERE board_id = '.self::$boards['public']); };
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-25-board-comment-access.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $expected = $create();
        $run();
        $this->assertSame('member', $access());
        TestDb::exec('ALTER TABLE tbl_board DROP COLUMN comment_access');
        $run();
        $this->assertSame([$expected, 'none'], [$create(), $access()]);
    }
}
