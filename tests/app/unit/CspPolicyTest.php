<?php
use PHPUnit\Framework\TestCase;

class CspPolicyTest extends TestCase
{
    public function testDefaultIsUnchanged(): void
    {
        // 화면별 추가가 없을 때는 전과 글자 하나까지 같다
        $expected = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-N' https://t1.kakaocdn.net https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "worker-src 'self' blob:",
            "img-src 'self' data: blob: https:",
            "connect-src 'self'",
            "frame-src 'self' https://www.youtube.com https://*.daum.net postcode.map.kakao.com",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
        $this->assertSame($expected, csp_policy('N'));
        $this->assertSame($expected, csp_policy('N', []));
    }

    public function testDaumPostcodeFrameAllowed(): void
    {
        // 다음 우편번호 서비스는 iframe 을 postcode.map.kakao.com 에서 띄운다 (2026-12-03 CSP_ENFORCE 브라우저 확인, 빌더-9).
        // 빠지면 주소 검색 버튼이 아무것도 띄우지 못한다
        preg_match('/frame-src ([^;]+)/', csp_policy('N'), $m);
        $this->assertContains('postcode.map.kakao.com', explode(' ', $m[1]));
        // 스크립트는 t1.kakaocdn.net 에서 받는다 (form_*_group_addr_daum.php)
        preg_match('/script-src ([^;]+)/', csp_policy('N'), $m);
        $this->assertContains('https://t1.kakaocdn.net', explode(' ', $m[1]));
        // 옛 t1.daumcdn.net 은 종료 예정이라 뺀다 (사용자 결정 2026-12-03)
        $this->assertNotContains('https://t1.daumcdn.net', explode(' ', $m[1]));
    }

    public function testExtraAddsSources(): void
    {
        $policy = csp_policy('N', ['media-src' => ['blob:', 'https:'], 'connect-src' => ['https:', "'self'"]]);
        // 있는 지시문은 뒤에 붙고 중복은 빠진다
        $this->assertStringContainsString("connect-src 'self' https:;", $policy);
        // 없는 지시문은 default-src 에서 시작해 맨 뒤에 붙는다
        $this->assertStringEndsWith("form-action 'self'; frame-ancestors 'self'; media-src 'self' blob: https:", $policy);
        // 문자열 하나도 받는다
        $this->assertStringEndsWith("media-src 'self' blob:", csp_policy('N', ['media-src' => 'blob:']));
    }

    public function testExtraCannotAddDirectives(): void
    {
        $policy = csp_policy('N', ['media-src' => ["blob:; script-src *", 'https:'], 'bad name;' => ['x']]);
        $this->assertStringNotContainsString('script-src *', $policy);
        $this->assertStringNotContainsString('bad name', $policy);
        $this->assertStringEndsWith("media-src 'self' https:", $policy);
    }
}
