<?php
$config['route_config_loaded'] = true;

// 사용자 페이지. 항목 형식은 admin_route_config.php 와 같다 (docs/builder/route-method-nav.md).
// 화면마다 access 를 적는다: 'public' 누구나 | 'guest' 비로그인만 | 'member' 로그인한 회원 | ['USR010'] 그 등급만. 적지 않으면 'member' (v5-web-pages.md 2-4)
// 제목·검색 정보는 seo: title | description | image(사이트 안 경로 또는 http(s) 주소) | noindex (v5-web-pages.md 2-6)
// 블록으로 만든 화면은 여기가 아니라 화면마다 파일 하나에 적는다: resources/home.php, resources/about.php
$config['route_config'] = [
	// 로그인·가입·로그아웃(controllers/web/Auth.php). .env WEB_AUTH_API 를 켜야 열린다. 찾기·재설정 화면은 아직 없다 (v5-web-pages.md 3장 W12)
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
				'category' => 'form',
				'type' => 'auth',
				'access' => 'guest',
				'subtype' => 'find_id',
			],
			'findPassword' => [
				'category' => 'form',
				'type' => 'auth',
				'access' => 'guest',
				'subtype' => 'find_password',
			],
			'resetPassword' => [
				'category' => 'form',
				'type' => 'auth',
				'access' => 'guest',
				'subtype' => 'reset_password',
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
