<?php
$config['route_config_loaded'] = true;

// 사용자 페이지. 항목 형식은 admin_route_config.php 와 같다 (docs/builder/route-method-nav.md).
// 화면마다 access 를 적는다: 'public' 누구나 | 'guest' 비로그인만 | 'member' 로그인한 회원 | ['USR010'] 그 등급만. 적지 않으면 'member' (v5-web-pages.md 2-4)
// 제목·검색 정보는 seo: title | description | image(사이트 안 경로 또는 http(s) 주소) | noindex (v5-web-pages.md 2-6)
$config['route_config'] = [
	'home' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'methods' => [
			'index' => [
				'category' => 'blank',
				'access' => 'public',
				'seo' => ['title' => '홈', 'description' => '사용자 페이지의 첫 화면입니다.'],
			],
		],
	],
	// auth·myinfo: 화면(controllers/web/Auth.php·MyInfo.php)은 아직 없다 (v5-web-pages.md 3장 W11~W13)
	'auth' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'properties' => [
			'baseMethod' => 'login',
		],
		'methods' => [
			'login' => [
				'category' => 'form',
				'type' => 'auth',
				'access' => 'guest',
				'subtype' => 'login',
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
	'myinfo' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'properties' => [
			'baseMethod' => 'edit',
		],
		'methods' => [
			'edit' => [
				'category' => 'form',
				'type' => 'base',
				'subtype' => 'base',
				'access' => 'member',
				'resourceConfig' => 'myinfo',
				'mode' => 'update',
			],
		],
	],
];
