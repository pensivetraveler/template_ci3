<?php
/**
 * 관리자·회원 권한, 없는 행, 비밀번호 로그, 시스템 코드, 업체, 파트너, 메뉴 권한
 */
class AdminRecordTest extends ApiTestCase
{
    const PLAIN = 'Qq7!plainPw1';

    private static bool $granted = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::$granted) {
            self::grant('USR001', 'administrators');
            // 게시판 메뉴를 뺀 파생 프로젝트에서도 나머지 시험은 돈다 (articles 를 쓰는 시험만 그 안에서 건너뜀)
            if (self::menuExists('articles')) self::grant('USR001', 'articles');
            self::$granted = true;
        }
    }

    private function adminData(array $override = []): array
    {
        $id = self::uniqueId('ad');
        return array_merge([
            'user_cd' => 'USR001', 'id' => $id, 'password' => self::PLAIN, 'password_confirm' => self::PLAIN,
            'name' => '관리', 'email' => $id.'@example.test', 'tel' => '01000001111',
        ], $override);
    }

    public function testPasswordNeverReachesResponseOrLog(): void
    {
        $sys = $this->systemAdmin();
        $ok = $sys->request('POST', '/admin/api/administrators', $this->adminData());
        $this->assertSame(201, $ok->status, $ok->body);
        $this->assertNoPlainPassword(self::PLAIN, $ok);

        $bad = $sys->request('POST', '/admin/api/administrators', $this->adminData(['password_confirm' => 'Zz7!otherPw1']));
        $this->assertSame(422, $bad->status);
        $this->assertNoPlainPassword(self::PLAIN, $bad);
        $this->assertStringNotContainsString('Zz7!otherPw1', $bad->body);
    }

    public function testUserLogKeepsOnlyIdentifier(): void
    {
        if (!self::devMode()) $this->markTestSkipped('운영 모드는 시스템 관리자 기록을 남기지 않는다');
        $sys = $this->systemAdmin();
        $sys->request('POST', '/admin/api/administrators', $this->adminData());
        $id = (int)TestDb::value('SELECT administrator_id FROM tbl_administrator ORDER BY administrator_id DESC LIMIT 1');
        $this->assertSame(200, $sys->request('PATCH', "/admin/api/administrators/$id", ['name' => '바꿈'])->status);
        $this->assertSame(json_encode(['administrator_id' => (string)$id]), TestDb::value("SELECT params FROM tbl_user_logs WHERE class = 'administrators' AND type = 'update' ORDER BY id DESC LIMIT 1"));
    }

    public function testExpiredLogsArePurgedAcrossRequests(): void
    {
        [$id] = self::makeUser('USR001');
        $client = $this->login($id);
        $old = time() - 40 * 86400;
        $oldDate = date('Y-m-d H:i:s', $old);
        TestDb::exec("DELETE FROM tbl_rest_logs");
        TestDb::exec("DELETE FROM tbl_user_logs");
        // 1000행 넘게 밀린 요청 로그는 한 번에 다 지워지지 않고 다음 요청에서 이어진다
        for ($i = 0; $i < 11; $i++) {
            TestDb::exec("INSERT INTO tbl_rest_logs (uri, method, api_key, time) VALUES ".implode(',', array_fill(0, 100, "('old', 'get', '', $old)")));
        }
        TestDb::exec("INSERT INTO tbl_rest_logs (uri, method, api_key, time) VALUES ('keep', 'get', '', ".(time() - 86400).")");
        TestDb::exec("INSERT INTO tbl_user_logs (log_id, user_id, class, method, type, title, datetime) VALUES (0, 1, 'old', 'index', '', '', '$oldDate'), (0, 1, 'keep', 'index', '', '', NOW())");
        $this->setUserCfg(['LOG_KEEP_DAYS' => '30']);
        @unlink(APPPATH.'cache/user_logs_purged');
        @unlink(APPPATH.'cache/rest_logs_purged');

        try {
            $this->assertSame(200, $client->request('GET', '/admin/api/administrators')->status);
            $this->assertSame('100', TestDb::value("SELECT COUNT(*) FROM tbl_rest_logs WHERE uri = 'old'"));
            $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_user_logs WHERE class = 'old'"));

            $this->assertSame(200, $client->request('GET', '/admin/api/administrators')->status);
            $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_rest_logs WHERE uri = 'old'"));
            $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_rest_logs WHERE uri = 'keep'"));
            $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_user_logs WHERE class = 'keep'"));

            // 정수가 아닌 값이면 지우지 않는다
            TestDb::exec("INSERT INTO tbl_user_logs (log_id, user_id, class, method, type, title, datetime) VALUES (0, 1, 'old', 'index', '', '', '$oldDate')");
            $this->setUserCfg(['LOG_KEEP_DAYS' => '30abc']);
            @unlink(APPPATH.'cache/user_logs_purged');
            $this->assertSame(200, $client->request('GET', '/admin/api/administrators')->status);
            $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_user_logs WHERE class = 'old'"));
        } finally {
            $this->clearUserCfg();
        }
    }

    public function testMissingAndDeletedRowsAre404(): void
    {
        $sys = $this->systemAdmin();
        foreach (['/admin/api/articles/999999', '/admin/api/boards/999999', '/admin/api/sysCode/ZZZ999', '/admin/api/administrators/999999'] as $path) {
            $this->assertSame(404, $sys->request('PATCH', $path, ['name' => 'x', 'subject' => 'x', 'cd_name' => 'x', 'board_name' => 'x'])->status, $path);
        }
        TestDb::exec("INSERT INTO tbl_board (board_id, board_cd, board_name, created_id) VALUES (9001, 'BRD001', 'b', 1) ON DUPLICATE KEY UPDATE board_name = 'b'");
        TestDb::exec("INSERT INTO tbl_article (article_id, board_id, subject, del_yn, created_id) VALUES (9001, 9001, '원래', 'Y', 1) ON DUPLICATE KEY UPDATE subject = '원래', del_yn = 'Y'");
        $this->assertSame(404, $sys->request('PATCH', '/admin/api/articles/9001', ['subject' => '바꿈'])->status);
        $this->assertSame('원래', TestDb::value('SELECT subject FROM tbl_article WHERE article_id = 9001'));
    }

    public function testBodyKeyCannotRetargetRows(): void
    {
        $sys = $this->systemAdmin();
        $created = $this->adminData();
        $sys->request('POST', '/admin/api/administrators', $created);
        $row = TestDb::row("SELECT a.administrator_id, u.user_id FROM tbl_administrator a JOIN tbl_user u USING(user_id) WHERE u.id = '{$created['id']}'");

        $response = $sys->request('PATCH', "/admin/api/administrators/{$row['administrator_id']}", ['user_id' => 1, 'name' => 'x']);
        $this->assertSame(403, $response->status, $response->body);
        $this->assertSame('body_key', $response->reason());

        $same = $sys->request('PATCH', "/admin/api/administrators/{$row['administrator_id']}", ['user_id' => $row['user_id'], 'name' => '같음']);
        $this->assertSame(200, $same->status, $same->body);
    }

    public function testGradeCannotBeRaised(): void
    {
        [$id] = self::makeUser('USR001');
        $admin = $this->login($id);
        $response = $admin->request('POST', '/admin/api/administrators', $this->adminData(['user_cd' => 'USR000']));
        $this->assertSame(403, $response->status, $response->body);
        $this->assertSame('grade', $response->reason());
    }

    public function testMenuPermissionsApply(): void
    {
        [$plain] = self::makeUser('USR003');
        $this->assertSame(403, $this->login($plain)->request('GET', '/admin/api/administrators')->status);
        [$admin] = self::makeUser('USR001');
        $this->assertSame(200, $this->login($admin)->request('GET', '/admin/api/administrators')->status);
        $this->assertSame(403, $this->login($admin)->request('GET', '/admin/api/sysCfg')->status);
        $this->assertSame(401, (new ApiClient())->request('GET', '/admin/api/administrators')->status);
    }

    public function testSysCodeKeysAndCategories(): void
    {
        $sys = $this->systemAdmin();
        $code = ['big_cd' => 'BRD', 'sml_cd' => '901', 'cd_name' => '코드', 'cd_srt' => 1, 'use_yn' => 'Y'];
        $this->assertSame(422, $sys->request('POST', '/admin/api/sysCode', $code)->status, '키 없음');
        $this->assertSame(201, $sys->request('POST', '/admin/api/sysCode', $code + ['cmb_cd' => 'BRD901'])->status);
        $this->assertSame(422, $sys->request('PATCH', '/admin/api/sysCode/BRD901', ['cmb_cd' => 'BRD901'])->status);
        $this->assertSame(200, $sys->request('PATCH', '/admin/api/sysCode/BRD901', ['cd_name' => '바꿈'])->status);
        $this->assertSame(200, $sys->request('DELETE', '/admin/api/sysCode/BRD901')->status);

        $category = ['sml_cd' => '000', 'cd_srt' => 0, 'use_yn' => 'N', 'cd_val' => '', 'cd_desc' => '', 'cd_nick' => ''];
        $big = 'Z'.chr(65 + getmypid() % 26).chr(65 + (int)(microtime(true)) % 26);
        $this->assertSame(422, $sys->request('POST', '/admin/api/sysCode', $category + ['cmb_cd' => 'zzz000', 'big_cd' => 'zzz', 'cd_name' => 'x'])->status);
        $this->assertSame(201, $sys->request('POST', '/admin/api/sysCode', $category + ['cmb_cd' => $big.'000', 'big_cd' => $big, 'cd_name' => '카테고리'])->status);
        $this->assertSame(409, $sys->request('POST', '/admin/api/sysCode', $category + ['cmb_cd' => $big.'000', 'big_cd' => $big, 'cd_name' => '중복'])->status);
        $this->assertSame(200, $sys->request('DELETE', "/admin/api/sysCode/{$big}000")->status);
    }

    public function testCompanyCrud(): void
    {
        $sys = $this->systemAdmin();
        $code = str_pad((string)(getmypid() % 900000 + 100000), 6, '0');
        $data = ['company_cd' => 'COM002', 'company_code' => $code, 'company_name' => '업체'];

        $this->assertSame(422, $sys->request('POST', '/admin/api/companies', ['company_cd' => 'COM999'] + $data)->status);
        $this->assertSame(422, $sys->request('POST', '/admin/api/companies', ['company_code' => ''] + $data)->status);
        $this->assertSame(201, $sys->request('POST', '/admin/api/companies', $data)->status);
        $this->assertSame(409, $sys->request('POST', '/admin/api/companies', $data)->status);
        $this->assertSame(200, $sys->request('GET', '/admin/api/companies')->status);

        $id = (int)TestDb::value("SELECT company_id FROM tbl_company WHERE company_code = '$code'");
        $this->assertSame(200, $sys->request('PATCH', "/admin/api/companies/$id", ['company_name' => '바꿈'])->status);
        $this->assertSame(200, $sys->request('DELETE', "/admin/api/companies/$id")->status);
        $this->assertSame(201, $sys->request('POST', '/admin/api/companies', $data)->status, '삭제한 코드는 다시 쓸 수 있다');
    }

    public function testPartnerCompanyIdsLimit(): void
    {
        $sys = $this->systemAdmin();
        TestDb::exec("INSERT IGNORE INTO tbl_company (company_id, company_name, company_cd, company_code, created_id) VALUES (7101, '가', 'COM001', '710100', 1), (7102, '나', 'COM002', '710200', 1)");
        $partner = function (string $companies) {
            $id = self::uniqueId('pa');
            return ['user_cd' => 'USR002', 'id' => $id, 'password' => self::PLAIN, 'password_confirm' => self::PLAIN, 'name' => '파트너', 'email' => $id.'@example.test', 'tel' => '01000002222', 'company_ids' => $companies];
        };

        $this->assertSame(201, $sys->request('POST', '/admin/api/partners', $partner('7101,7102'))->status);
        $list = $sys->request('GET', '/admin/api/partners?_mode=list');
        $this->assertSame(200, $list->status, $list->body);
        $this->assertStringContainsString('가,나', $list->body, '목록은 회사명');
        $this->assertSame(422, $sys->request('POST', '/admin/api/partners', $partner('9999'))->status);

        $long = implode(',', array_fill(0, 60, '7101'));
        $this->assertGreaterThan(255, strlen($long));
        $this->assertSame(422, $sys->request('POST', '/admin/api/partners', $partner($long))->status);
        $fit = implode(',', array_fill(0, 51, '7101'));
        $this->assertLessThanOrEqual(255, strlen($fit));
        $saved = $partner($fit);
        $this->assertSame(201, $sys->request('POST', '/admin/api/partners', $saved)->status);
        $this->assertSame(strlen($fit), (int)TestDb::value("SELECT CHAR_LENGTH(p.company_ids) FROM tbl_partner p JOIN tbl_user u USING(user_id) WHERE u.id = '{$saved['id']}'"));
    }

    public function testMenuAuthOnlyAcceptsListedMenus(): void
    {
        $sys = $this->systemAdmin();
        $count = function () { return (int)TestDb::value('SELECT COUNT(*) FROM tbl_menu_auth'); };
        $before = $count();
        $super = (int)TestDb::value('SELECT menu_id FROM tbl_menu WHERE is_super = 1 LIMIT 1');
        foreach ([999999, $super] as $menuId) {
            $this->assertSame(404, $sys->request('PATCH', "/admin/api/menuAuth?grade_cd=USR002&menu_id=$menuId", ['is_show' => 1])->status);
        }
        $this->assertSame($before, $count());

        $menu = self::menuId('administrators');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = $menu");
        $this->assertSame(200, $sys->request('PATCH', "/admin/api/menuAuth?grade_cd=USR002&menu_id=$menu", ['is_show' => 1])->status);
        $this->assertSame('1', TestDb::value("SELECT is_show FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = $menu"));
    }

    public function testMessageReadIs404WithoutRow(): void
    {
        $this->assertSame(404, $this->systemAdmin()->request('PATCH', '/admin/api/boards/message_read/999999', ['x' => '1'])->status);
    }

    public function excelEngines(): array
    {
        return [['phpspreadsheet'], ['phpexcel'], ['']];
    }

    /**
     * @dataProvider excelEngines
     */
    public function testExcelExportWritesReadableFile(string $engine): void
    {
        $sys = $this->systemAdmin();
        $added = $sys->request('POST', '/admin/api/administrators', $this->adminData(['name' => '=1+1']));
        $this->assertSame(201, $added->status, $added->body);

        $response = $sys->request('GET', '/admin/api/administrators/prepareExports?exportType=xlsx', [], ['EXCEL_ENGINE' => $engine]);
        $this->assertSame(201, $response->status, $response->body);
        $file = APPPATH.'cache/exports/'.basename(json_decode($response->body, true)['data'][0]['filename']);
        $this->assertFileExists($file);

        $sheet = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($file)->getActiveSheet();
        $this->assertNotSame('', (string)$sheet->getCell('A1')->getValue());
        $cells = array_merge(...$sheet->toArray(null, false, false));
        $this->assertContains('=1+1', $cells, '수식이 아니라 글자로 저장');
        $style = $sheet->getStyle('A1');
        $this->assertSame('solid', $style->getFill()->getFillType());
        $this->assertSame('center', $style->getAlignment()->getHorizontal());
        $this->assertSame('thin', $style->getBorders()->getLeft()->getBorderStyle());
        @unlink($file);
    }

    public function testExpiredLogsArePurgedOnSystemAdminRequest(): void
    {
        $sys = $this->systemAdmin();
        $oldDate = date('Y-m-d H:i:s', time() - 40 * 86400);
        TestDb::exec("DELETE FROM tbl_user_logs");
        TestDb::exec("INSERT INTO tbl_user_logs (log_id, user_id, class, method, type, title, datetime) VALUES (0, 1, 'old', 'index', '', '', '$oldDate')");
        $this->setUserCfg(['LOG_KEEP_DAYS' => '30']);
        @unlink(APPPATH.'cache/user_logs_purged');
        try {
            $this->assertSame(200, $sys->request('GET', '/admin/api/administrators')->status);
            $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_user_logs WHERE class = 'old'"));
        } finally {
            $this->clearUserCfg();
        }
    }

    public function testExportDownloadReturnsFileOnce(): void
    {
        $sys = $this->systemAdmin();
        $prepared = $sys->request('GET', '/admin/api/administrators/prepareExports?exportType=csv');
        $this->assertSame(201, $prepared->status, $prepared->body);
        $filename = json_decode($prepared->body, true)['data'][0]['filename'];
        $url = '/admin/api/administrators/downloadExports?filename='.urlencode($filename);
        $file = APPPATH.'cache/exports/'.basename($filename);
        $expected = file_get_contents($file);

        // 인증 헤더 없이 주소만 열면 막힌다 (운영 설정)
        $blocked = json_decode(file_get_contents(ApiClient::base().$url, false, stream_context_create(['http' => ['ignore_errors' => true]])), true);
        $this->assertSame(4060, $blocked['code']);
        $this->assertFileExists($file);

        $response = $sys->request('GET', $url);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame($expected, $response->body);
        $this->assertMatchesRegularExpression('/^Content-Disposition: attachment; filename="[^"]+\.csv"/mi', implode("\n", $response->headers));
        $this->assertFileDoesNotExist($file);

        // 실패는 화면이 안내할 수 있게 JSON
        $again = $sys->request('GET', $url);
        $this->assertSame(404, $again->status, $again->body);
        $this->assertSame(4047, $again->code());
        $this->assertNotEmpty($again->json['msg'] ?? '');
    }

    public function testDbUniqueViolationAnswersConflict(): void
    {
        if (self::devMode()) $this->markTestSkipped('개발은 db_debug 가 DB 오류 화면을 낸다');

        $sys = $this->systemAdmin();
        // 동시 요청은 재현이 어려워, 입력 검사를 지난 INSERT 가 고유 제약에 걸린 것과 같은 오류를 낸다
        TestDb::exec("CREATE TRIGGER tmp_dup_user BEFORE INSERT ON tbl_user FOR EACH ROW SIGNAL SQLSTATE '23000' SET MYSQL_ERRNO = 1062, MESSAGE_TEXT = 'Duplicate entry'");
        try {
            $response = $sys->request('POST', '/admin/api/administrators', $this->adminData());
        } finally {
            TestDb::exec('DROP TRIGGER tmp_dup_user');
        }
        $this->assertSame(409, $response->status, $response->body);
        $this->assertSame(4090, $response->code());
        $this->assertNotEmpty($response->json['msg'] ?? '');
    }

    public function testTokenLifetimeReadsSysUserKey(): void
    {
        [$id, $pk] = self::makeUser('USR001');
        $client = $this->login($id);
        $before = TestDb::value("SELECT cfg_val FROM tbl_sys_cfg WHERE cmb_cfg = 'SYS_USER_TOKEN_LIFETIME'");
        TestDb::exec("UPDATE tbl_user_token SET created_dt = DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE user_id = $pk");
        try {
            TestDb::exec("UPDATE tbl_sys_cfg SET cfg_val = '0' WHERE cmb_cfg = 'SYS_USER_TOKEN_LIFETIME'");
            $this->assertSame(200, $client->request('GET', '/admin/api/administrators')->status, '0 은 만료 없음');
            TestDb::exec("UPDATE tbl_sys_cfg SET cfg_val = '3600' WHERE cmb_cfg = 'SYS_USER_TOKEN_LIFETIME'");
            // 세션으로 들어온 요청은 세션 토큰 확인(MY_Controller_API::checkSessionToken)이 먼저 401 로 막는다
            $this->assertSame(401, $client->request('GET', '/admin/api/administrators')->status, '1시간 지난 토큰은 만료');
        } finally {
            TestDb::exec("UPDATE tbl_sys_cfg SET cfg_val = '".TestDb::esc((string)$before)."' WHERE cmb_cfg = 'SYS_USER_TOKEN_LIFETIME'");
        }
    }

    public function testInactiveCategoryCanBeReopened(): void
    {
        $sys = $this->systemAdmin();
        $parent = 900 + mt_rand(1, 9000);
        $ids = [];
        foreach ([1, 2, 3] as $srt) {
            TestDb::exec("INSERT INTO tbl_category (parent_id, depth, category_name, category_nick, category_srt, use_yn) VALUES ($parent, 1, 'cat$srt', 'cat$srt', $srt, 'Y')");
            $ids[$srt] = (int)TestDb::conn()->insert_id;
        }
        $order = function () use ($parent) {
            $res = TestDb::conn()->query("SELECT category_name, category_srt, use_yn FROM tbl_category WHERE parent_id = $parent ORDER BY category_name");
            $out = [];
            while ($row = $res->fetch_row()) $out[] = implode('/', $row);
            return $out;
        };
        $target = $ids[1];

        // 미사용으로 바꾸면 순서 0, 나머지는 앞으로 당겨진다
        $off = $sys->request('PATCH', "/admin/api/categories/$target", ['use_yn' => 'N']);
        $this->assertSame(200, $off->status, $off->body);
        $this->assertSame(['cat1/0/N', 'cat2/1/Y', 'cat3/2/Y'], $order());

        // 관리 화면에서 찾아 열 수 있다
        $this->assertSame(200, $sys->request('GET', "/admin/api/categories/$target")->status);
        $this->assertSame(200, $sys->request('GET', "/admin/api/categories?category_id=$target&_mode=form")->status);
        $this->assertStringContainsString('cat1', $sys->request('GET', '/admin/api/categories?length=500')->body);
        // 선택지 조회에서는 빠진다
        $this->assertStringNotContainsString('"cat1"', $sys->request('GET', "/admin/api/categories?_mode=option&where[parent_id]=$parent")->body);

        // 다시 사용하면 맨 뒤로
        $on = $sys->request('PATCH', "/admin/api/categories/$target", ['use_yn' => 'Y']);
        $this->assertSame(200, $on->status, $on->body);
        $this->assertSame(['cat1/3/Y', 'cat2/1/Y', 'cat3/2/Y'], $order());

        // 순서를 바꾸면 같은 부모 안에서만 맞춘다
        $move = $sys->request('PATCH', "/admin/api/categories/$target", ['category_srt' => 1]);
        $this->assertSame(200, $move->status, $move->body);
        $this->assertSame(['cat1/1/Y', 'cat2/2/Y', 'cat3/3/Y'], $order());

        TestDb::exec("DELETE FROM tbl_category WHERE parent_id = $parent");
    }

    public function testPartnerAuthScreenHasPartnerFilter(): void
    {
        $page = $this->systemAdmin()->request('GET', '/admin/partnerAuth');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('where[partner_id]', $page->body);
    }

    public function testMenuWithSubMenusCannotBeDeleted(): void
    {
        TestDb::exec("INSERT INTO tbl_menu (parent_id, code, title, class, method, depth, srt, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth) VALUES (0, '', 'tmpparent', '', '', 1, 99, 1, 1, 1, 0, 1, '111111')");
        $parent = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_menu (parent_id, code, title, class, method, depth, srt, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth) VALUES ($parent, '', 'tmpchild', 'tmpchild', 'index', 2, 1, 0, 1, 1, 0, 1, '111111')");
        $child = (int)TestDb::conn()->insert_id;

        $sys = $this->systemAdmin();
        $sys->request('DELETE', "/admin/api/menuList/$parent");
        $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE menu_id = $parent"), '하위 메뉴가 있으면 지워지지 않음');

        $this->assertSame(200, $sys->request('DELETE', "/admin/api/menuList/$child")->status);
        $this->assertSame(200, $sys->request('DELETE', "/admin/api/menuList/$parent")->status);
        $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE menu_id = $parent"));
    }

    /** 남의 댓글은 API 로도 못 고친다. 답글을 고쳐도 답글로 남고, 작성자 계정이 지워져도 목록이 나온다 */
    public function testCommentOwnerReplyAndDeletedWriter(): void
    {
        self::grant('USR001', 'articles');
        [$mineId, $mineUser] = self::makeUser('USR001');
        [$otherId] = self::makeUser('USR001');
        $mine = $this->login($mineId);
        $other = $this->login($otherId);
        $article = 990000 + random_int(1, 9999);
        $add = function (int $parent) use ($mine, $article): int {
            $response = $mine->request('POST', '/admin/api/comments', ['article_id' => $article, 'content' => '처음', 'parent_id' => $parent, 'depth' => $parent ? 1 : 0]);
            $this->assertSame(201, $response->status, $response->body);
            return (int)TestDb::value("SELECT MAX(comment_id) FROM tbl_comment WHERE article_id = $article");
        };
        $comment = $add(0);
        $reply = $add($comment);
        $edit = ['article_id' => $article, 'content' => '고침', 'parent_id' => 0, 'depth' => 0];

        $this->assertSame(403, $other->request('PUT', "/admin/api/comments/$reply", $edit)->status);
        $this->assertSame(403, $other->request('DELETE', "/admin/api/comments/$reply")->status);
        $this->assertSame('처음|N', TestDb::value("SELECT CONCAT(content, '|', del_yn) FROM tbl_comment WHERE comment_id = $reply"));

        $response = $mine->request('PUT', "/admin/api/comments/$reply", ['article_id' => $article + 1] + $edit);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame("고침|$article|$comment|1", TestDb::value("SELECT CONCAT_WS('|', content, article_id, parent_id, depth) FROM tbl_comment WHERE comment_id = $reply"));

        TestDb::exec("UPDATE tbl_user SET del_yn = 'Y' WHERE user_id = $mineUser");
        $list = $other->request('GET', "/admin/api/comments?article_id=$article")->json['data'];
        $this->assertSame([1, 1], [count($list), count($list[0]['reply_list'])]);
        $this->assertSame('탈퇴한 회원', $list[0]['creater']['name'] ?? null);
        $this->assertSame('탈퇴한 회원', $list[0]['reply_list'][0]['creater']['name'] ?? null);

        $this->assertSame(200, $this->systemAdmin()->request('DELETE', "/admin/api/comments/$comment")->status, '시스템 관리자는 지울 수 있다');
        TestDb::exec("DELETE FROM tbl_comment WHERE article_id = $article");
    }

    /** 댓글은 글 메뉴의 읽기 권한으로 조회하고 쓴다. 읽기 권한이 없으면 관리자 등급이라도 막는다 (177) */
    public function testCommentNeedsArticleReadAuth(): void
    {
        self::grant('USR002', 'articles', '010000');
        [$id] = self::makeUser('USR002');
        $client = $this->login($id);
        $article = 980000 + random_int(1, 9999);
        $body = ['article_id' => $article, 'content' => '처음', 'parent_id' => 0, 'depth' => 0];
        try {
            $added = $client->request('POST', '/admin/api/comments', $body);
            $this->assertSame(201, $added->status, $added->body);
            $comment = (int)TestDb::value("SELECT MAX(comment_id) FROM tbl_comment WHERE article_id = $article");
            $url = "/admin/api/comments/$comment";
            $this->assertSame(200, $client->request('GET', "/admin/api/comments?article_id=$article")->status);
            $this->assertSame(200, $client->request('PUT', $url, ['content' => '고침'] + $body)->status, '글 수정 권한이 없어도 자기 댓글은 고친다');
            $this->assertSame(403, $client->request('GET', '/admin/api/comments/prepareExports')->status, '내보내기는 내보내기 권한');

            // 읽기 자리만 끄고 나머지는 켠다
            self::grant('USR002', 'articles', '101111');
            foreach ([['GET', "/admin/api/comments?article_id=$article"], ['GET', $url], ['POST', '/admin/api/comments'], ['PUT', $url], ['DELETE', $url]] as [$method, $path]) {
                $this->assertSame(403, $client->request($method, $path, in_array($method, ['POST', 'PUT'], true) ? $body : [])->status, "$method $path");
            }
            $this->assertSame("고침|N", TestDb::value("SELECT CONCAT(content, '|', del_yn) FROM tbl_comment WHERE comment_id = $comment"));

            self::grant('USR002', 'articles', '010000');
            $this->assertSame(200, $client->request('DELETE', $url)->status);
        } finally {
            TestDb::exec("DELETE FROM tbl_comment WHERE article_id = $article");
            TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('articles'));
        }
    }

    public function testCommentSavedWithoutMessageTable(): void
    {
        [$writerId, $writerPk] = self::makeUser('USR001');
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('시험', 'BRD001', 1)");
        $board = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ($board, '글', '내용', $writerPk)");
        $article = (int)TestDb::conn()->insert_id;

        $response = $this->systemAdmin()->request('POST', '/admin/api/comments', ['article_id' => $article, 'content' => '댓글', 'parent_id' => 0, 'depth' => 0]);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertSame('1', TestDb::value("SELECT COUNT(*) FROM tbl_comment WHERE article_id = $article"));
    }

    public function testDeletingMenuRemovesAuthRows(): void
    {
        TestDb::exec("INSERT INTO tbl_menu (parent_id, code, title, class, method, depth, srt, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth) VALUES (0, '', 'tmp', 'tmpmenu', 'index', 1, 99, 0, 1, 1, 0, 1, '111111')");
        $menu = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_menu_auth (menu_id, grade_cd, is_show, menu_auth) VALUES ($menu, 'USR002', 1, '111111')");
        TestDb::exec("INSERT INTO tbl_partner_auth (menu_id, partner_id, is_show, menu_auth) VALUES ($menu, 1, 1, '111111')");

        $response = $this->systemAdmin()->request('DELETE', "/admin/api/menuList/$menu");
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE menu_id = $menu"));
        $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_menu_auth WHERE menu_id = $menu"));
        $this->assertSame('0', TestDb::value("SELECT COUNT(*) FROM tbl_partner_auth WHERE menu_id = $menu"));
    }

    public function testServerRunsInRequestedMode(): void
    {
        // 개발 모드 화면에만 CI 프로파일러가 붙는다 (Secure 쿠키는 두 모드 모두라 구분이 안 된다)
        $body = (new ApiClient())->request('GET', '/admin/auth')->body;
        $this->assertSame(self::devMode(), strpos($body, 'codeigniter_profiler') !== false);
    }

    public function testCspHeaderOnlyWhenEnabled(): void
    {
        $has = function (ApiResponse $response) {
            return count(preg_grep('/^Content-Security-Policy-Report-Only:/i', $response->headers)) > 0;
        };
        $this->assertFalse($has((new ApiClient())->request('GET', '/admin/auth')));
        $this->assertTrue($has((new ApiClient())->request('GET', '/admin/auth', [], ['CSP_REPORT_ONLY' => 'TRUE'])));
    }

    public function testEnforcedCspAllowsOnlyNoncedInlineScripts(): void
    {
        $response = (new ApiClient())->request('GET', '/admin/auth', [], ['CSP_ENFORCE' => 'TRUE']);
        $headers = preg_grep('/^Content-Security-Policy:/i', $response->headers);
        $this->assertCount(1, $headers);
        $header = reset($headers);
        $this->assertStringNotContainsString('unsafe-eval', $header);
        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", $header, $nonce));
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $header);

        preg_match_all('/<script\\b([^>]*)>/i', $response->body, $tags);
        foreach ($tags[1] as $attrs) {
            if (stripos($attrs, 'src=') === false) $this->assertStringContainsString('nonce="'.$nonce[1].'"', $attrs);
        }
        // 개발 모드의 CI 프로파일러는 인라인 onclick 을 쓴다
        if (!self::devMode()) $this->assertSame(0, preg_match('/\\son[a-z]+\\s*=\\s*["\']/i', $response->body), '인라인 on* 속성');
        $this->assertStringNotContainsString('javascript:', $response->body);
    }

    public function testRouter404WithCspStays404(): void
    {
        // CSP 를 켜면 pre_system 훅이 common_helper 를 통째로 불러 is_ajax()(get_instance 사용)가 먼저 정의됐고,
        // 컨트롤러 전에 끝나는 라우터 404 가 CI 인스턴스 없이 그 함수를 불러 빈 500 이 됐다 (빌더-9, 운영 모드 CSP_ENFORCE 확인 중 발견)
        foreach ([[], ['CSP_ENFORCE' => 'TRUE'], ['CSP_REPORT_ONLY' => 'TRUE']] as $env) {
            $headers = $env ? 'X-Test-Env: '.base64_encode(json_encode($env)) : '';
            $body = file_get_contents(ApiClient::base().'/no/such/page', false, stream_context_create(['http' => ['ignore_errors' => true, 'header' => $headers]]));
            $response = new ApiResponse($http_response_header ?? [], (string)$body);
            $label = json_encode($env);
            $this->assertSame(404, $response->status, $label.' 화면 404');
            $this->assertStringContainsString('404', $response->body, $label);
            $this->assertNotEmpty(preg_grep('/^X-Frame-Options:/i', $response->headers), $label);

            $response = (new ApiClient())->request('GET', '/no/such/page', [], $env);
            $this->assertSame(404, $response->status, $label.' AJAX 404');
        }
    }

    /** 컬럼 이름의 대소문자를 바꿔 보내도 비밀번호 해시와 API 키는 나오지 않는다 (v3.5 감사) */
    public function testHiddenColumnsIgnoreCase(): void
    {
        $sys = $this->systemAdmin();
        foreach (['PASSWORD', 'Password,NAME', 'password', 'USER_API_KEY', 'User_Api_Key,user_id'] as $select) {
            $response = $sys->request('GET', '/admin/api/users?select='.$select);
            $this->assertSame(200, $response->status, $select.' '.$response->body);
            $this->assertNotEmpty($response->json['data'], $select);
            foreach ($response->json['data'] as $row) {
                $this->assertEmpty(array_intersect(['password', 'user_api_key'], array_map('strtolower', array_keys($row))), $select);
            }
            $this->assertStringNotContainsString('$2y$', $response->body, $select);
        }
        $row = $sys->request('GET', '/admin/api/users?select=NAME,USER_ID')->json['data'][0];
        $this->assertSame(['name', 'user_id'], array_keys($row), '다른 컬럼은 모델의 이름으로 나온다');
    }
}
