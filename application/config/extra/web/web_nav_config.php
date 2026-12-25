<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 모든 사용자 페이지의 위 메뉴와 바닥글 (docs/builder/components.md 7-16). 프로젝트는 값만 바꾼다.
 * - links: [text, url, new_tab, access]. url 이 사이트 안 화면이면 그 화면을 열 수 있는 사람에게만 보인다(route 의 access).
 *   access 는 여기서 더 좁힐 때만 적는다: 'guest' 비로그인에게만 | 'member' 회원에게만 | ['USR010'] 그 등급만
 * - 한 화면에서만 끄기: 메서드 설정에 'layout' => ['menu' => false, 'footer' => false]
 * - 값만 적는다. 계산하는 값(상수·함수·.env)을 넣으면 화면은 그대로 나오지만 편집기의 "사이트 모양"에서는 보기만 된다
 * - 로그인·가입 링크는 web_route_config.php 의 web_closed_screens 와 한 쌍이다. 그 목록이 없으면 쓰지 않는 프로젝트에도 링크가 보인다
 * 관리자 메뉴(tbl_menu, admin_nav_config.php)와는 상관없다. 확인: php index.php module/cli resource_check web
 */
$config['web_nav_config'] = [
    // logo: 이미지 주소. 비우면 사이트 이름(.env APP_NAME_KR·APP_NAME)을 글자로 보인다
    'menu' => [
        'logo' => '',
        'align' => 'end',
        // 로그인·가입은 비로그인에게만, 내 정보·로그아웃은 회원에게만 보인다(화면의 access). 로그인·가입을 쓰지 않는 프로젝트(.env)에서는 숨긴다(web_route_config.php 의 web_closed_screens)
        'links' => [
            ['text' => '홈', 'url' => '/home'],
            ['text' => '소개', 'url' => '/about'],
            ['text' => '로그인', 'url' => '/auth/login'],
            ['text' => '내 정보', 'url' => '/myinfo'],
            ['text' => '로그아웃', 'url' => '/auth/logout'],
            ['text' => '회원가입', 'url' => '/auth/signup'],
        ],
    ],
    'footer' => [
        'html' => '<p>상호명 · 대표자 이름 · 사업자등록번호<br>주소 · 전화번호 · 이메일</p>',
        'links' => [
            ['text' => '소개', 'url' => '/about'],
        ],
    ],
];
