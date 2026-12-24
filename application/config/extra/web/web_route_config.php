<?php
$config['route_config_loaded'] = true;

// 사용자 페이지. 항목 형식은 admin_route_config.php 와 같다 (docs/builder/route-method-nav.md, v5-web-pages.md 2장)
$config['route_config'] = [
	'home' => [
		'category' => 'page',
		'type' => 'page',
		'subtype' => 'base',
		'methods' => [
			'index' => [
				'category' => 'blank',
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
			'allowNoLogin' => true,
		],
		'methods' => [
			'login' => [
				'category' => 'form',
				'type' => 'auth',
				'subtype' => 'login',
			],
			'findId' => [
				'category' => 'form',
				'type' => 'auth',
				'subtype' => 'find_id',
			],
			'findPassword' => [
				'category' => 'form',
				'type' => 'auth',
				'subtype' => 'find_password',
			],
			'resetPassword' => [
				'category' => 'form',
				'type' => 'auth',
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
				'resourceConfig' => 'myinfo',
				'mode' => 'update',
			],
		],
	],
];
