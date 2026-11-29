<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 권한 관리 API 로 스스로 권한을 올리거나 상한을 넘겨 저장하지 못한다 (v3.0 감사 1영역)
 */
class MenuAuthGuardTest extends ApiTestCase
{
    public function testDirectMenuAuthValueIsIgnored(): void
    {
        $sys = $this->systemAdmin();
        $menu = self::menuId('administrators');
        $base = (string)TestDb::value("SELECT base_auth FROM tbl_menu WHERE menu_id = $menu");
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = $menu");

        $response = $sys->request('PATCH', "/admin/api/menuAuth?grade_cd=USR002&menu_id=$menu", ['menu_auth' => '111111', 'is_show' => 1]);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame($base, TestDb::value("SELECT menu_auth FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = $menu"));
    }

    public function testAdminCannotEditOwnGradeOrReset(): void
    {
        self::grant('USR001', 'system', '111111', 'menuAuth');
        [$id] = self::makeUser('USR001');
        $admin = $this->login($id);
        $menu = self::menuId('administrators');

        $this->assertSame(403, $admin->request('PATCH', "/admin/api/menuAuth?grade_cd=USR001&menu_id=$menu", ['create' => 1])->status, '자기 등급');
        $this->assertSame(403, $admin->request('POST', '/admin/api/menuAuth/fillDefault', ['grade_cd' => 'USR001'])->status);
        $this->assertSame(403, $admin->request('POST', '/admin/api/menuAuth/reset')->status, '초기화는 시스템 관리자만');
        $this->assertSame(403, $admin->request('POST', '/admin/api/partnerAuth/reset')->status);
    }

    public function testPartnerCannotEditPartnerAuth(): void
    {
        [$id, $userId] = self::makeUser('USR002');
        TestDb::exec("INSERT INTO tbl_partner (user_id) VALUES ($userId)");
        $partnerId = (int)TestDb::conn()->insert_id;
        $partner = $this->login($id);
        $menu = self::menuId('administrators');
        $this->assertSame(403, $partner->request('PATCH', "/admin/api/partnerAuth?partner_id=$partnerId&menu_id=$menu", ['create' => 1])->status);
    }
}
