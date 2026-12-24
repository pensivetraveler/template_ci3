<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$config['web_base_config_loaded'] = true;

$config['platform_config'] = [
	'loggedInRedirect' => 'home',
	// 로그인을 쓰지 않는 프로젝트(.env WEB_AUTH_API)는 로그인 화면이 404 라 첫 화면으로 보낸다
	'noLoginRedirect' => web_auth_enabled() ? 'auth' : 'home',
];
