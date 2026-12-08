<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 세션 쿠키 Secure 속성: 운영은 늘 Secure, 개발은 https 일 때만 (빌더-111 — http://localhost 에서 Safari 가 Secure 쿠키를 버려 로그인이 안 됐다)
 */
class SessionCookieTest extends ApiTestCase
{
    public function testSessionCookieSecureByEnvironment(): void
    {
        $body = file_get_contents(ApiClient::BASE.'/admin/auth', false, stream_context_create(['http' => ['ignore_errors' => true]]));
        $response = new ApiResponse($http_response_header ?? [], (string)$body);
        $cookies = preg_grep('/^Set-Cookie:/i', $response->headers);
        $this->assertNotEmpty($cookies, '로그인 화면이 세션 쿠키를 내린다');

        $secure = (bool)preg_grep('/;\s*secure(;|$)/i', $cookies);
        if (getenv('TEST_CI_ENV') === 'production') {
            $this->assertTrue($secure, '운영은 http 요청에도 Secure');
        } else {
            $this->assertFalse($secure, '개발 http 화면은 Secure 없이 (Safari 로그인)');
        }
    }
}
