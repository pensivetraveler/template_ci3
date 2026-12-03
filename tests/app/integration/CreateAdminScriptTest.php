<?php
use PHPUnit\Framework\TestCase;

require_once FCPATH.'scripts/create-admin.php';

/**
 * scripts/create-admin.php — 운영 첫 시스템 관리자 만들기 (설치 화면이 개발 환경만이 된 뒤, histable-1·사용자 결정 2026-12-03)
 */
class CreateAdminScriptTest extends TestCase
{
    private function input(array $over = []): array
    {
        return array_merge(['id' => 'firstadmin', 'name' => '첫 관리자', 'email' => 'first-admin@example.com', 'password' => 'Abcd1234xy'], $over);
    }

    public function testValidation(): void
    {
        $this->assertSame([], create_admin_validate($this->input()));
        $this->assertNotEmpty(create_admin_validate($this->input(['id' => 'ab'])), '아이디 4자 미만');
        $this->assertNotEmpty(create_admin_validate($this->input(['id' => "admin' OR 1"])), '아이디 문자');
        $this->assertNotEmpty(create_admin_validate($this->input(['password' => 'short1'])), '비밀번호 8자 미만');
        $this->assertNotEmpty(create_admin_validate($this->input(['password' => 'onlyletters'])), '숫자 없음');
        $this->assertNotEmpty(create_admin_validate($this->input(['password' => 'Abcd 1234xy'])), '공백');
        $this->assertNotEmpty(create_admin_validate($this->input(['email' => 'not-mail'])), '메일');
        $this->assertSame([], create_admin_validate($this->input(['email' => ''])), '메일은 비워도 됨');
    }

    public function testRefusesWhenSystemAdminExists(): void
    {
        $before = (int)TestDb::value("SELECT COUNT(*) FROM tbl_user");
        $this->assertGreaterThan(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE user_cd = 'USR000'"), '시험 DB 에는 시스템 관리자가 있다');
        $this->assertSame('exists', create_admin_insert(TestDb::conn(), 'tbl_', $this->input()));
        $this->assertSame($before, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user"));
    }

    public function testCreatesFirstSystemAdminWithHash(): void
    {
        // 시스템 관리자가 없는 운영 DB 를 흉내: 기존 USR000 을 잠깐 다른 코드로 돌려 둔다
        $ids = array_column(TestDb::conn()->query("SELECT user_id FROM tbl_user WHERE user_cd = 'USR000'")->fetch_all(MYSQLI_ASSOC), 'user_id');
        TestDb::exec("UPDATE tbl_user SET user_cd = 'USR099' WHERE user_cd = 'USR000'");
        try {
            $this->assertSame('created', create_admin_insert(TestDb::conn(), 'tbl_', $this->input()));
            $row = TestDb::row("SELECT * FROM tbl_user WHERE user_cd = 'USR000'");
            $this->assertSame('firstadmin', $row['id']);
            $this->assertSame('N', $row['del_yn']);
            $this->assertTrue(password_verify('Abcd1234xy', $row['password']), 'password_hash 로 저장');
            $this->assertSame('exists', create_admin_insert(TestDb::conn(), 'tbl_', $this->input(['id' => 'secondadmin'])), '두 번째는 만들지 않음');
        } finally {
            TestDb::exec("DELETE FROM tbl_user WHERE user_cd = 'USR000' AND id = 'firstadmin'");
            if ($ids) TestDb::exec("UPDATE tbl_user SET user_cd = 'USR000' WHERE user_id IN (".implode(',', array_map('intval', $ids)).")");
        }
    }
}
