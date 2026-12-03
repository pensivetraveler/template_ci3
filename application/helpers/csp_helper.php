<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// CSP nonce·정책. MY_Hooks 의 보안 헤더(pre_system)가 이 파일만 불러온다 — common_helper 를 통째로 일찍 부르면
// is_ajax() 같은 CI 인스턴스를 쓰는 함수가 exception_helper 판보다 먼저 정의돼 라우터 404 가 빈 500 이 된다 (빌더-9)
if ( ! function_exists('csp_nonce_attr'))
{
    /**
     * 인라인 <script> 에 붙이는 nonce 속성. 요청마다 값이 하나다 (CSP 헤더는 MY_Hooks)
     */
    function csp_nonce_attr(): string
    {
        return ' nonce="'.csp_nonce().'"';
    }
}

if ( ! function_exists('csp_nonce'))
{
    function csp_nonce(): string
    {
        static $nonce = null;
        if ($nonce === null) $nonce = base64_encode(random_bytes(16));
        return $nonce;
    }
}

if ( ! function_exists('csp_policy'))
{
    /**
     * CSP 헤더 값 (MY_Hooks::setHeaderSecure).
     * $extra: 화면별로 더할 출처 ['지시문' => [출처, ...]]. 컨트롤러에서 $this->cspExtra 로 넣는다.
     * 기본 목록에 없는 지시문은 default-src 값에서 시작한다 ('self' 가 빠지지 않게)
     */
    function csp_policy(string $nonce, array $extra = []): string
    {
        $directives = [
            'default-src' => ["'self'"],
            // 다음 우편번호 스크립트는 t1.kakaocdn.net 으로 옮겨졌다(공식 가이드). t1.daumcdn.net 은 옛 화면을 그대로 둔 파생 프로젝트용으로 남긴다
            'script-src' => ["'self'", "'nonce-".$nonce."'", 'https://t1.kakaocdn.net', 'https://t1.daumcdn.net', 'https://cdnjs.cloudflare.com'],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com', 'https://cdnjs.cloudflare.com'],
            'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com', 'https://cdnjs.cloudflare.com'],
            // Monaco 편집기는 다른 출처의 워커 코드를 blob 워커로 띄운다. 막히면 메인 스레드에서 돌며 오류를 낸다
            'worker-src' => ["'self'", 'blob:'],
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'connect-src' => ["'self'"],
            // 다음 우편번호(주소 검색)는 postcode.map.kakao.com 을 iframe 으로 띄운다. 스킴을 빼면 https 화면은 https 만, 로컬 http 화면은 http 도 허용
            'frame-src' => ["'self'", 'https://www.youtube.com', 'https://*.daum.net', 'postcode.map.kakao.com'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            // X-Frame-Options 와 같은 뜻(같은 사이트만 iframe). CSP 를 따르는 브라우저는 이쪽을 본다 (v3.0 감사 영역 4)
            'frame-ancestors' => ["'self'"],
        ];
        foreach ($extra as $name => $sources) {
            // 지시어 이름·출처에 ; , 공백 조각이 있으면 지시어가 늘어난다 — 코드에서만 넣는 값이지만 형식만 받는다
            if(!is_string($name) || !preg_match('/^[a-z-]+$/', $name)) continue;
            $sources = array_values(array_filter((array)$sources, function ($s) {
                return is_string($s) && $s !== '' && !preg_match('/[;,\s]/', $s);
            }));
            $directives[$name] = array_values(array_unique(array_merge($directives[$name] ?? $directives['default-src'], (array)$sources)));
        }

        $parts = [];
        foreach ($directives as $name => $sources) $parts[] = $name.' '.implode(' ', $sources);
        return implode('; ', $parts);
    }
}
