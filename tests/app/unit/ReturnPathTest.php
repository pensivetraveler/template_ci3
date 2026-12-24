<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/builder/builder_page_helper.php';

/**
 * 로그인 뒤 돌아갈 주소: 사이트 안의 사용자 페이지 경로만 (빌더-201)
 */
class ReturnPathTest extends TestCase
{
    private const CLOSED = ['auth', 'web', 'index.php', 'app', 'adm', 'admin', 'module', 'api'];

    public function testKeepsPathsInSite(): void
    {
        foreach (['/', '/home', '/orders/view/12?page=2&word=%2F%2Fa', '/%EA%B8%80/1', '/authors', '/home?next=https://a.test/', '/a:b/c@d'] as $path) {
            $this->assertSame($path, get_return_path($path, self::CLOSED));
        }
    }

    public function testRejectsEverythingElse(): void
    {
        $values = [
            null, [], ['/home'], '', 'home', '?a=1', 'http://evil.test', 'https:/evil.test', 'javascript:alert(1)', 'data:text/html,x',
            // 다른 호스트로 읽히는 것
            '//evil.test', '///evil.test', '/\\evil.test', '\\\\evil.test', '/x//evil.test', '/x\\y', '/%2Fevil.test', '/%2f%2fevil.test', '/x%2Fy', '/%5Cevil.test', '/x%5c..',
            // 제어 문자·공백·보이지 않는 글자
            "/\tevil", "/\n/evil.test", "/home\n", "/home\0", ' /home', '/a b', '/%09/evil.test', '/%0d%0aSet-Cookie:x', '/%00', '/%20', "/\u{200B}", '/%E2%80%8B', '/%C2%85', '/%FF',
            // 두 번 인코딩, 위로 가는 경로
            '/%252fevil.test', '/%25', '/%', '/../x', '/./x', '/x/../auth/logout', '/x/%2e%2e/auth/logout', '/x/..',
            // 로그인·로그아웃 화면으로 되돌아오기, 다른 플랫폼
            '/auth', '/auth/login', '/auth/logout', '/AUTH/logout', '/%61uth/logout', '/auth/login?return=/auth/login', '/auth?x', '/web/auth', '/index.php/auth/logout',
            '/admin', '/admin/dashboard', '/api/auth/logout',
            '/home#x', '/'.str_repeat('a', 1000),
        ];
        foreach ($values as $value) $this->assertSame('', get_return_path($value, self::CLOSED), json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
}
