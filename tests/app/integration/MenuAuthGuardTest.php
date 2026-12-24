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
        foreach (['usr001', 'USR001 '] as $grade) {
            $this->assertNotSame(200, $admin->request('PATCH', '/admin/api/menuAuth?'.http_build_query(['grade_cd' => $grade, 'menu_id' => $menu]), ['create' => 1])->status, "대소문자·공백($grade)으로 자기 등급");
            $this->assertNotSame(200, $admin->request('POST', '/admin/api/menuAuth/fillDefault', ['grade_cd' => $grade])->status);
        }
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

    public function testNoAddPathAndChildCap(): void
    {
        $sys = $this->systemAdmin();
        $menu = self::menuId('administrators');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR003' AND menu_id = $menu");
        $this->assertSame(403, $sys->request('POST', '/admin/api/menuAuth', ['grade_cd' => 'USR003', 'menu_id' => $menu, 'is_show' => 1, 'menu_auth' => '111111', 'scope_cd' => 'SCP001'], [], ['Content-Type: application/json'])->status, '일반 등록은 막음');
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_menu_auth WHERE grade_cd = 'USR003' AND menu_id = $menu"));

        // 자식 메뉴는 부모 값이 와도 자기 base_auth 를 넘지 않음
        $child = TestDb::row('SELECT c.menu_id, c.parent_id FROM tbl_menu c JOIN tbl_menu p ON p.menu_id = c.parent_id WHERE c.is_super = 0 AND c.is_auth = 1 AND c.is_use = 1 AND p.is_super = 0 AND p.is_auth = 1 AND p.is_use = 1 LIMIT 1');
        if (!$child) $this->markTestSkipped('부모·자식 메뉴 없음');
        $parent = (int)$child['parent_id'];
        $childId = (int)$child['menu_id'];
        $oldParent = TestDb::value("SELECT base_auth FROM tbl_menu WHERE menu_id = $parent");
        $oldChild = TestDb::value("SELECT base_auth FROM tbl_menu WHERE menu_id = $childId");
        try {
            TestDb::exec("UPDATE tbl_menu SET base_auth = '111111' WHERE menu_id = $parent");
            TestDb::exec("UPDATE tbl_menu SET base_auth = '010000' WHERE menu_id = $childId");
            $this->assertSame(200, $sys->request('PATCH', "/admin/api/menuAuth?grade_cd=USR002&menu_id=$parent", ['is_show' => 1])->status);
            $this->assertSame('010000', TestDb::value("SELECT menu_auth FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = $childId"));
        } finally {
            TestDb::exec("UPDATE tbl_menu SET base_auth = '".TestDb::esc((string)$oldParent)."' WHERE menu_id = $parent");
            TestDb::exec("UPDATE tbl_menu SET base_auth = '".TestDb::esc((string)$oldChild)."' WHERE menu_id = $childId");
        }
    }

    public function testPartnerCannotFillDefault(): void
    {
        [$id, $userId] = self::makeUser('USR002');
        TestDb::exec("INSERT INTO tbl_partner (user_id) VALUES ($userId)");
        $partnerId = (int)TestDb::conn()->insert_id;
        $this->assertSame(403, $this->login($id)->request('POST', '/admin/api/partnerAuth/fillDefault', ['partner_id' => $partnerId])->status);
    }

    /** 시스템 관리자 메뉴(isSuper)의 화면은 메뉴 권한 행이 DB 에 들어 있어도 다른 등급에 열리지 않는다 */
    public function testSuperMenuPageNeedsSystemAdmin(): void
    {
        $pages = ['sysCfg' => 'system', 'sysCode' => 'system', 'menuList' => 'system', 'errors' => 'logs'];
        foreach (['USR001', 'USR002'] as $grade) {
            self::grant($grade, 'system', '111111', 'menuAuth');
            self::grant($grade, 'logs', '111111', 'userAccess');
            foreach ($pages as $method => $class) self::grant($grade, $class, '111111', $method);
            try {
                [$id] = self::makeUser($grade);
                $client = $this->login($id);
                foreach ($pages as $method => $class) {
                    $body = $client->request('GET', "/admin/$class/$method")->body;
                    $this->assertStringNotContainsString('id="layout-menu"', $body, "$grade $class/$method");
                }
                $body = $client->request('GET', '/admin/logs/userAccess')->body;
                $this->assertStringContainsString('id="layout-menu"', $body, "$grade 볼 수 있는 화면");
                $this->assertStringNotContainsString('/admin/logs/errors"', $body, '메뉴에도 없음');
            } finally {
                foreach ($pages as $method => $class) TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = '$grade' AND menu_id = ".self::menuId($class, $method));
            }
        }
        foreach ($pages as $method => $class) {
            $this->assertStringContainsString('id="layout-menu"', $this->systemAdmin()->request('GET', "/admin/$class/$method")->body, "시스템 관리자 $class/$method");
        }
    }
}
