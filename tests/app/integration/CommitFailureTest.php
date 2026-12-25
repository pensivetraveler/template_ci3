<?php
/**
 * DB 커밋이 실패하면 성공으로 답하지 않고, 첨부 파일은 커밋한 뒤에만 지운다 (빌더-234).
 * 커밋만 실패하게 하려고 그 요청의 DB 연결을 중계기(tests/app/db_proxy.php)로 보낸다
 */
class CommitFailureTest extends ApiTestCase
{
    private static $proxy;
    private array $files = [];

    /** 두 환경이 동시에 돌므로 포트를 메일 수신기에 맞춰 나눈다 */
    private static function failing(): array
    {
        return ['DB_HOST' => '127.0.0.1', 'DB_PORT' => (string)(getenv('TEST_MAIL_PORT') + 10)];
    }

    public static function setUpBeforeClass(): void
    {
        $port = self::failing()['DB_PORT'];
        $env = (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents(FCPATH.'.env.development'));
        $command = [PHP_BINARY, FCPATH.'tests/app/db_proxy.php', $port, $env['DB_HOST'], $env['DB_PORT'] ?: '3306'];
        self::$proxy = proc_open($command, [], $pipes);
        for ($i = 0; $i < 50 && !($socket = @fsockopen('127.0.0.1', (int)$port)); $i++) usleep(100000);
        if(!empty($socket)) fclose($socket);
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$proxy);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) @unlink(FCPATH.$file);
        @rmdir(FCPATH.'public/uploads/commit-test');
    }

    private function failingRequest(string $method, string $path, array $data = []): ApiResponse
    {
        return $this->systemAdmin()->request($method, $path, $data, self::failing());
    }

    private function assertNotSaved(ApiResponse $response, string $label): void
    {
        $this->assertSame(500, $response->status, $label.' '.$response->body);
        // 개발 환경은 끊긴 연결로 세션을 저장하다 난 경고를 본문 뒤에 덧붙이므로 앞부분만 본다
        $this->assertMatchesRegularExpression('/^\{\s*"status": false,\s*"code": 5000,\s*"msg": "[^"]*",\s*"data": \[\],/', $response->body, $label);
    }

    private function makeArticle(): int
    {
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('시험', 'BRD001', 1)");
        $board = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ($board, '글', '내용', 1)");
        return (int)TestDb::conn()->insert_id;
    }

    private function makeFile(): array
    {
        $dir = 'public/uploads/commit-test/';
        if(!is_dir(FCPATH.$dir)) mkdir(FCPATH.$dir, 0777, true);
        $key = $this->files[] = $dir.uniqid('c').'.txt';
        file_put_contents(FCPATH.$key, 'x');
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('c.txt', 'text/plain', '$key', '$dir', '$key', 'c', 'c.txt', 'c.txt', '.txt', 1, 0, 1)");
        return [(int)TestDb::conn()->insert_id, FCPATH.$key];
    }

    public function testWritesAreNotReportedAsSaved(): void
    {
        $article = $this->makeArticle();
        $url = "/admin/api/articles/$article";

        $this->assertNotSaved($this->failingRequest('PATCH', $url, ['subject' => '바꿈']), '수정');
        $this->assertSame('글', TestDb::value("SELECT subject FROM tbl_article WHERE article_id = $article"));

        $this->assertNotSaved($this->failingRequest('DELETE', $url), '삭제');
        $this->assertSame('N', TestDb::value("SELECT del_yn FROM tbl_article WHERE article_id = $article"));

        $id = self::uniqueId('commit');
        $admin = ['user_cd' => 'USR001', 'id' => $id, 'password' => 'Abcd12345', 'password_confirm' => 'Abcd12345', 'name' => '시험', 'email' => $id.'@example.test', 'tel' => '01000000000'];
        $this->assertNotSaved($this->failingRequest('POST', '/admin/api/administrators', $admin), '등록');
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$id'"));

        // 거절한 요청의 응답은 그대로다
        $this->assertSame(404, $this->failingRequest('PATCH', '/admin/api/articles/999999999', ['subject' => '바꿈'])->status);

        $saved = $this->systemAdmin()->request('PATCH', $url, ['subject' => '바꿈']);
        $this->assertSame(200, $saved->status, $saved->body);
        $this->assertSame('바꿈', TestDb::value("SELECT subject FROM tbl_article WHERE article_id = $article"));
    }

    /** 파일 칸과 첨부 표 양쪽 */
    public function testAttachmentFileIsDeletedOnlyAfterCommit(): void
    {
        $article = $this->makeArticle();
        [$thumbnail, $thumbnailPath] = $this->makeFile();
        [$attachment, $attachmentPath] = $this->makeFile();
        TestDb::exec("UPDATE tbl_article SET thumbnail = $thumbnail WHERE article_id = $article");
        TestDb::exec("INSERT INTO tbl_article_attachment (article_id, file_id, sort_order) VALUES ($article, $attachment, 1)");

        foreach (['thumbnail' => [$thumbnail, $thumbnailPath], 'attachment' => [$attachment, $attachmentPath]] as $type => [$fileId, $path]) {
            $url = "/admin/api/articles/deleteFile/$article?type=$type";
            $this->assertNotSaved($this->failingRequest('PATCH', $url, ['file_id' => (string)$fileId]), $type);
            $this->assertFileExists($path, $type);
            $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_id = $fileId"), $type);

            $deleted = $this->systemAdmin()->request('PATCH', $url, ['file_id' => (string)$fileId]);
            $this->assertSame(200, $deleted->status, $deleted->body);
            clearstatcache();
            $this->assertFileDoesNotExist($path, $type);
            $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_id = $fileId"), $type);
        }
    }

    /** 탈퇴가 저장되지 않았는데 로그아웃되지 않는다 */
    public function testWithdrawKeepsLoginWhenNotSaved(): void
    {
        [$id, $userId] = self::makeUser('USR010');
        // 탈퇴는 사용자 주소로만 받는다
        $env = ['WEB_AUTH_API' => 'TRUE'];
        $form = ['current_password' => self::PASSWORD];
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], $env)->status);
        $cookies = $client->cookies;

        $this->assertNotSaved($client->request('POST', '/api/auth/withdraw', $form, $env + self::failing()), '탈퇴');
        $this->assertSame('N', TestDb::value("SELECT withdraw_yn FROM tbl_user WHERE user_id = $userId"));
        $this->assertSame($cookies, $client->cookies);
        $this->assertSame(200, $client->request('POST', '/api/auth/passwordCheck', ['password' => self::PASSWORD], $env)->status, '로그인 유지');

        $done = $client->request('POST', '/api/auth/withdraw', $form, $env);
        $this->assertSame(200, $done->status, $done->body);
        $this->assertSame('Y', TestDb::value("SELECT withdraw_yn FROM tbl_user WHERE user_id = $userId"));
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user_token WHERE user_id = $userId"));
        $this->assertNotSame($cookies, $client->cookies);
        $client->cookies = $cookies;
        $this->assertSame(401, $client->request('POST', '/api/auth/passwordCheck', ['password' => self::PASSWORD], $env)->status, '옛 세션 쿠키');
    }

    /** 저장하지 못한 재설정 링크는 메일로 보내지 않는다. 응답은 없는 계정과 같다 */
    public function testResetMailIsNotSentWhenTokenIsNotSaved(): void
    {
        $this->setUserCfg(['PASSWORD_FIND_MODE' => 'reset']);
        [$id, $userId] = self::makeUser('USR001');
        $row = TestDb::row("SELECT email, tel FROM tbl_user WHERE user_id = $userId");
        $env = ['MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => getenv('TEST_MAIL_PORT'), 'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '', 'MAIL_ENCRYPTION' => '', 'MAIL_FROM_ADDRESS' => 'no-reply@example.test', 'APP_URL' => 'https://app.example.test'];
        $find = function (array $identity, array $env) {
            return (new ApiClient())->request('POST', '/admin/api/auth/findPassword', $identity, $env);
        };
        @unlink(getenv('TEST_MAIL_FILE'));
        try {
            $unknown = $find(['id' => 'nobody', 'email' => 'a@b.test', 'tel' => '0'], $env + self::failing());
            $failed = $find(['id' => $id] + $row, $env + self::failing());
            $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_password_reset WHERE user_id = $userId"));
            $this->assertFileDoesNotExist(getenv('TEST_MAIL_FILE'));
            $this->assertSame(200, $unknown->status, $unknown->body);
            $this->assertSame($unknown->status, $failed->status, $failed->body);
            // 개발 환경은 끊긴 연결의 세션 경고가 뒤에 붙는다 (assertNotSaved 참고)
            $this->assertStringStartsWith($unknown->body, $failed->body);
            if(!self::devMode()) $this->assertSame($unknown->body, $failed->body);

            $this->assertSame($unknown->body, $find(['id' => $id] + $row, $env)->body);
            $this->assertStringContainsString('token=', quoted_printable_decode((string)@file_get_contents(getenv('TEST_MAIL_FILE'))));
        } finally {
            $this->clearUserCfg();
            TestDb::exec("DELETE FROM tbl_password_reset WHERE user_id = $userId");
        }
    }

    /** 모델이 돌려준 false 를 컨트롤러가 보지 않아도, 실패한 쿼리를 빼고 나머지만 저장하지 않는다 (v3.4 감사) */
    public function testFailedQueryIsNotPartlySaved(): void
    {
        $menus = [];
        foreach (['가', '나'] as $title) {
            TestDb::exec("INSERT INTO tbl_menu (parent_id, code, title, class, method, depth, srt, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth) VALUES (0, '', '$title', 'tmpmenu', 'index', 1, 99, 0, 1, 1, 0, 1, '111111')");
            $menus[] = (int)TestDb::conn()->insert_id;
        }
        $before = @file_get_contents(APPPATH.'cache/menu_done');
        TestDb::exec("CREATE TRIGGER trg_commit_test BEFORE UPDATE ON tbl_menu FOR EACH ROW IF OLD.menu_id = {$menus[1]} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'; END IF");
        try {
            $data = array_map(function ($menu) {
                return ['menu_id' => $menu, 'parent_id' => 0, 'depth' => 1, 'srt' => 98];
            }, $menus);
            $response = $this->systemAdmin()->request('POST', '/admin/api/menuList/saveAll', $data, [], ['Content-Type: application/json']);
            $this->assertSame(500, $response->status, $response->body);
            $this->assertSame('99', (string)TestDb::value("SELECT srt FROM tbl_menu WHERE menu_id = {$menus[0]}"));
            $this->assertSame($before, @file_get_contents(APPPATH.'cache/menu_done'));
        } finally {
            TestDb::exec('DROP TRIGGER trg_commit_test');
            TestDb::exec('DELETE FROM tbl_menu WHERE menu_id IN ('.implode(',', $menus).')');
        }
    }

    /** 로그인할 때 옛 해시를 바꾸는 것은 곁가지다. 못 바꿔도 로그인된다 (v3.4 재감사) */
    public function testLoginWorksWhenPasswordUpgradeFails(): void
    {
        [$id, $userId] = self::makeUser('USR001');
        $old = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 5]);
        TestDb::exec("UPDATE tbl_user SET password = '$old' WHERE user_id = $userId");
        TestDb::exec("CREATE TRIGGER trg_commit_test BEFORE UPDATE ON tbl_user FOR EACH ROW IF NOT (OLD.password <=> NEW.password) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test'; END IF");
        try {
            $this->assertSame(200, $this->login($id)->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD])->status);
            $this->assertSame($old, TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId"));
        } finally {
            TestDb::exec('DROP TRIGGER trg_commit_test');
        }
        $this->assertSame(200, $this->login($id)->request('POST', '/admin/api/auth/passwordCheck', ['password' => self::PASSWORD])->status);
        $this->assertNotSame($old, TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId"));
    }

    /** 로그인하는 사이에 바뀐 비밀번호를 옛 비밀번호의 새 해시로 덮지 않는다 (v3.4 재감사) */
    public function testPasswordUpgradeKeepsPasswordChangedMeanwhile(): void
    {
        [$id, $userId] = self::makeUser('USR001', ['password' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 5])]);
        TestDb::exec("CREATE TRIGGER trg_commit_test BEFORE INSERT ON tbl_user_token FOR EACH ROW UPDATE tbl_user SET password = 'changed' WHERE user_id = $userId");
        try {
            $this->login($id);
        } finally {
            TestDb::exec('DROP TRIGGER trg_commit_test');
        }
        $this->assertSame('changed', TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId"));
    }

    /** 저장되지 않은 메뉴와 "로그를 지웠다" 는 표시를 공용 캐시에 남기지 않는다 */
    public function testCacheIsWrittenOnlyAfterCommit(): void
    {
        $title = uniqid('메뉴');
        TestDb::exec("INSERT INTO tbl_menu (parent_id, code, title, class, method, depth, srt, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth) VALUES (0, '', '$title', 'tmpmenu', 'index', 1, 99, 0, 1, 1, 0, 1, '111111')");
        $menu = (int)TestDb::conn()->insert_id;
        $purged = APPPATH.'cache/user_logs_purged';
        $cachedSrt = function () use ($title) {
            $cache = unserialize((string)file_get_contents(APPPATH.'cache/menu_done'));
            return array_column(array_map(function ($item) { return (array)$item; }, $cache['data']), 'srt', 'title')[$title] ?? null;
        };
        $this->setUserCfg(['LOG_KEEP_DAYS' => '30']);
        $client = $this->systemAdmin();
        $before = @file_get_contents(APPPATH.'cache/menu_done');
        try {
            $this->assertSame(200, $client->request('GET', '/admin/api/menuList/caching')->status);
            $this->assertEquals(99, $cachedSrt());
            $save = function (array $env) use ($client, $menu, $purged) {
                @unlink($purged);
                return $client->request('POST', '/admin/api/menuList/saveAll', [['menu_id' => $menu, 'parent_id' => 0, 'depth' => 1, 'srt' => 98]], $env, ['Content-Type: application/json']);
            };

            $this->assertNotSaved($save(self::failing()), '메뉴');
            $this->assertEquals(99, $cachedSrt());
            $this->assertFileDoesNotExist($purged);

            $saved = $save([]);
            $this->assertSame(200, $saved->status, $saved->body);
            $this->assertEquals(98, $cachedSrt());
            $this->assertFileExists($purged);
        } finally {
            $this->clearUserCfg();
            TestDb::exec("DELETE FROM tbl_menu WHERE menu_id = $menu");
            // 뒤의 시험이 이 파일에 항목을 더한다(DemoResource). 지우지 않고 되돌린다
            if($before === false) @unlink(APPPATH.'cache/menu_done');
            else file_put_contents(APPPATH.'cache/menu_done', $before);
            @unlink($purged);
        }
    }
}
