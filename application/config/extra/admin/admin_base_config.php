<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$config['admin_base_config_loaded'] = true;

$config['platform_config'] = [
    'loggedInRedirect' => 'dashboard',
    'noLoginRedirect' => 'auth',
    'navDefaultParams' => [
        'layout' => 'side-menu',
    ],
    'notAllowAccess' => [
        'common',
    ],
    // 관리자 화면에 로그인할 수 있는 회원 등급(user_cd). 없는 등급은 로그인 직후 로그아웃된다
    // (사용자 페이지의 로그인 WEB_AUTH_API 를 켰으면 로그아웃하지 않고 첫 화면 / 로 보낸다. 첫 주소가 관리자 화면인 프로젝트는 그대로 로그아웃). 관리자 API 도 403 이다
    // 업무 등급(영업·출고 등)을 관리자 화면에서 메뉴 권한으로 쓰는 프로젝트는 그 코드를 더한다 (예: 'USR003', 'USR004')
    'allowedUserCds' => ['USR000', 'USR001', 'USR002'],
];
