<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/common_helper.php';

/**
 * 재설정 방식에서 메일을 보낼 수 없으면, 회원 표에 id 말고도 고유 칸이 있을 때만 비밀번호 찾기(일부 가린 비밀번호 표시)를 연다
 * (2026-11-29 사용자 결정, v3.0 감사 1영역)
 */
class PasswordFindWithoutMailTest extends TestCase
{
    public function testOpensOnlyWithUniqueKeyBesidesId(): void
    {
        $this->assertTrue(password_find_without_mail_allowed(['id', 'email']));
        $this->assertTrue(password_find_without_mail_allowed(['email']));
        $this->assertFalse(password_find_without_mail_allowed(['id']));
        $this->assertFalse(password_find_without_mail_allowed([]));
    }
}
