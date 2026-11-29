<?php
use PHPUnit\Framework\TestCase;

if (!defined('BASE_AUTH_CHAR')) define('BASE_AUTH_CHAR', '000000');
require_once APPPATH.'helpers/builder/builder_auth_helper.php';

/**
 * 권한 표 수정 값은 상한을 넘지 않고, menu_auth 를 직접 보내도 쓰지 않는다 (v3.0 감사 1영역)
 */
class MenuAuthUpdateTest extends TestCase
{
    public function testCapAndIgnoredFields(): void
    {
        $this->assertSame(['menu_auth' => '010000'], build_menu_auth_update(['read' => 1, 'create' => 0], '000000', '010000'));
        $this->assertSame(['menu_auth' => '000000'], build_menu_auth_update(['create' => 1], '000000', '010000'), '상한에 없는 자리는 켜지지 않음');
        $this->assertSame([], build_menu_auth_update(['menu_auth' => '111111', 'grade_cd' => 'USR001'], '000000', '010000'));
        $this->assertSame(['is_show' => 1, 'menu_auth' => '010000'], build_menu_auth_update(['is_show' => 1, 'menu_auth' => '111111'], '000000', '010000'));
        $this->assertSame(['is_show' => 0, 'menu_auth' => '000000'], build_menu_auth_update(['is_show' => 0], '010000', '010000'));
    }
}
