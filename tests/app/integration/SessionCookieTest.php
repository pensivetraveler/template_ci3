<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 세션 쿠키 Secure 속성: 운영은 늘 Secure, 개발은 https 일 때만 (빌더-111 — http://localhost 에서 Safari 가 Secure 쿠키를 버려 로그인이 안 됐다)
 */
class SessionCookieTest extends ApiTestCase
{
    private function sessionCookieSecure(?string $host = null): bool
    {
        $http = ['ignore_errors' => true];
        if ($host !== null) $http['header'] = "Host: {$host}\r\n";
        $body = file_get_contents(ApiClient::base().'/admin/auth', false, stream_context_create(['http' => $http]));
        $response = new ApiResponse($http_response_header ?? [], (string)$body);
        $cookies = preg_grep('/^Set-Cookie:/i', $response->headers);
        $this->assertNotEmpty($cookies, '로그인 화면이 세션 쿠키를 내린다');
        return (bool)preg_grep('/;\s*secure(;|$)/i', $cookies);
    }

    public function testSessionCookieSecureByEnvironment(): void
    {
        $secure = $this->sessionCookieSecure();
        if (getenv('TEST_CI_ENV') === 'production') {
            $this->assertTrue($secure, '운영은 http 요청에도 Secure');
        } else {
            $this->assertFalse($secure, '개발 http 로컬 화면은 Secure 없이 (Safari 로그인)');
        }
    }

    /** 개발 환경이라도 로컬 주소가 아니면 Secure — CI_ENV 없이 TLS 프록시 뒤에 올린 경우 (v3.3 감사 low) */
    public function testSessionCookieSecureOnNonLocalHost(): void
    {
        $this->assertTrue($this->sessionCookieSecure('app.example.com'), '로컬 아닌 주소는 http 라도 Secure');
        if (getenv('TEST_CI_ENV') !== 'production') {
            $this->assertFalse($this->sessionCookieSecure('localhost:8080'), 'localhost 는 Secure 없이');
            $this->assertFalse($this->sessionCookieSecure('myapp.test'), '.test 는 Secure 없이');
        }
    }
}
