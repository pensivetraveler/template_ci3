<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$config['web_base_config_loaded'] = true;

$config['platform_config'] = [
	'loggedInRedirect' => 'home',
	// 로그인 화면(auth)이 아직 없다. 만들면 'auth' 로 바꾼다 (docs/builder/v5-web-pages.md W11)
	'noLoginRedirect' => 'home',
];
