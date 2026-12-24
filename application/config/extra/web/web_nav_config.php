<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 모든 사용자 페이지의 위 메뉴와 바닥글 (docs/builder/components.md 7-16). 프로젝트는 값만 바꾼다.
 * - links: [text, url, new_tab, access]. url 이 사이트 안 화면이면 그 화면을 열 수 있는 사람에게만 보인다(route 의 access).
 *   access 는 여기서 더 좁힐 때만 적는다: 'guest' 비로그인에게만 | 'member' 회원에게만 | ['USR010'] 그 등급만
 * - 한 화면에서만 끄기: 메서드 설정에 'layout' => ['menu' => false, 'footer' => false]
 * 관리자 메뉴(tbl_menu, admin_nav_config.php)와는 상관없다. 확인: php index.php module/cli resource_check web
 */
// 컨트롤러가 없는 404 화면도 이 파일을 읽는다 → 헬퍼 함수(web_auth_enabled())를 쓰지 않는다
$hasLogin = filter_var(getenv('WEB_AUTH_API'), FILTER_VALIDATE_BOOLEAN);
$config['web_nav_config'] = [
    // logo: 이미지 주소. 비우면 사이트 이름(.env APP_NAME_KR·APP_NAME)을 글자로 보인다
    'menu' => [
        'logo' => '',
        'align' => 'end',
        // 로그인·가입은 비로그인에게만, 내 정보·로그아웃은 회원에게만 보인다(화면의 access). 로그인·가입을 쓰지 않는 프로젝트(.env)에는 넣지 않는다
        'links' => array_merge([
            ['text' => '홈', 'url' => '/home'],
            ['text' => '소개', 'url' => '/about'],
        ], !$hasLogin ? [] : [
            ['text' => '로그인', 'url' => '/auth/login'],
            ['text' => '내 정보', 'url' => '/myinfo'],
            ['text' => '로그아웃', 'url' => '/auth/logout'],
        ], !$hasLogin || !getenv('SIGNUP_USER_CD') ? [] : [
            ['text' => '회원가입', 'url' => '/auth/signup'],
        ]),
    ],
    'footer' => [
        'html' => '<p>상호명 · 대표자 이름 · 사업자등록번호<br>주소 · 전화번호 · 이메일</p>',
        'links' => [
            ['text' => '소개', 'url' => '/about'],
        ],
    ],
];
