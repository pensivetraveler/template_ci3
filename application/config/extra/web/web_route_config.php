<?php
$config['route_config_loaded'] = true;

// 사용자 페이지. 항목 형식은 admin_route_config.php 와 같다 (docs/builder/route-method-nav.md).
// 화면마다 access 를 적는다: 'public' 누구나 | 'guest' 비로그인만 | 'member' 로그인한 회원 | ['USR010'] 그 등급만. 적지 않으면 'member' (v5-web-pages.md 2-4)
// 제목·검색 정보는 seo: title | description | image(사이트 안 경로 또는 http(s) 주소) | noindex (v5-web-pages.md 2-6)
// 블록으로 만든 화면은 여기가 아니라 화면마다 파일 하나에 적는다: resources/home.php, resources/about.php
$config['route_config'] = [
	// 로그인·가입·로그아웃·찾기·재설정(controllers/web/Auth.php). .env WEB_AUTH_API 를 켜야 열린다. 찾기·재설정은 메일을 보낼 수 있어야 한다 (docs/builder/api-hooks.md 8-6)
	'auth' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'properties' => [
			'baseMethod' => 'login',
		],
		'methods' => [
			'login' => [
				'category' => 'blank',
				'access' => 'guest',
				'seo' => ['title' => 'lang:member.login'],
			],
			'signup' => [
				'category' => 'blank',
				'access' => 'guest',
				'seo' => ['title' => 'lang:member.signup'],
			],
			'logout' => [
				'category' => 'blank',
				'access' => 'member',
				'seo' => ['title' => 'lang:member.logout'],
			],
			'findId' => [
				'category' => 'blank',
				'access' => 'guest',
				'seo' => ['title' => 'lang:member.find_id'],
			],
			'findPassword' => [
				'category' => 'blank',
				'access' => 'guest',
				'seo' => ['title' => 'lang:member.find_password'],
			],
			'resetPassword' => [
				'category' => 'blank',
				'access' => 'guest',
				'seo' => ['title' => 'lang:member.reset_password'],
			],
		],
	],
	// 내 정보·비밀번호 변경·탈퇴(controllers/web/Myinfo.php). .env WEB_AUTH_API 를 켜야 열린다 (docs/builder/api-hooks.md 8-5)
	'myinfo' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'properties' => [
			'baseMethod' => 'index',
		],
		'methods' => [
			'index' => [
				'category' => 'blank',
				'access' => 'member',
				'seo' => ['title' => 'lang:member.myinfo'],
			],
			'password' => [
				'category' => 'blank',
				'access' => 'member',
				'seo' => ['title' => 'lang:member.change_password'],
			],
			'withdraw' => [
				'category' => 'blank',
				'access' => 'member',
				'seo' => ['title' => 'lang:member.withdraw'],
			],
		],
	],
];

// 이 프로젝트가 쓰지 않는 화면. 위 메뉴·바닥글(web_nav_config.php)에서 그 화면으로 가는 링크를 숨긴다: 'class' 전체 | 'class/method' 하나 (docs/builder/components.md 7-16).
// 화면을 닫는 것은 컨트롤러다(Auth·Myinfo 의 isEnabled, 가입은 signup_user_cd). 컨트롤러가 없는 404 화면도 이 파일을 읽는다 → 헬퍼 함수(web_auth_enabled())를 쓰지 않는다
$config['web_closed_screens'] = array_merge(
	filter_var(getenv('WEB_AUTH_API'), FILTER_VALIDATE_BOOLEAN) ? [] : ['auth', 'myinfo'],
	getenv('SIGNUP_USER_CD') ? [] : ['auth/signup']
);
