<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$config['builder_base_config_loaded'] = true;

$config['platform_config'] = [
    'loggedInRedirect' => 'dashboard',
    'noLoginRedirect' => 'auth',
    'navDefaultParams' => [
        'layout' => 'side-menu',
    ],
    'notAllowAccess' => [
        'common',
    ],
    // 다른 화면의 블록을 띄운 모달을 겹쳐 열 수 있는 단 수 (BuilderModal)
    'modalMaxDepth' => 3,
];
