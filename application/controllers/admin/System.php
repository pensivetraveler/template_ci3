<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Common.php';

class System extends Common
{
    // 아래 함수들은 화면 준비만 하고, 같은 일을 블록(block.system-config·system-code·menu-list·menu-auth)도 한다. 권한은 블록이 이 화면의 메뉴로 다시 본다
    protected array $fragmentMethods = ['sysCfg', 'sysCode', 'menuList', 'menuAuth'];

    public function __construct()
    {
        parent::__construct();

        $this->titleList[] = 'System Management';
    }

    public function sysCfg()
    {
        $this->titleList[] = 'SysCfg';

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = 'builder/system/system_config';
        $this->addSystemConfigVars();
        $data = $this->prepareSystemConfigData($data);

        $this->addJsVars([
            'API_URI' => $this->apiUri.'sysCfg',
        ]);

        $this->viewApp($data);
    }

    public function sysCode()
    {
        $this->titleList[] = 'SysCode';

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = 'builder/system/system_codes';
        $this->addSystemCodeVars();
        $data = $this->prepareSystemCodeData($data);

        $this->addJsVars([
            'API_PARAMS' => $this->getSystemCodeParams(),
            'API_URI' => $this->apiUri.'sysCode',
        ]);

        $this->viewApp($data);
    }

    public function menuList()
    {
        $this->titleList[] = 'MenuList';

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = 'builder/system/'.snakeize($this->router->method);
        $data = $this->prepareMenuListData($data);
        $this->addMenuListVars();

        $this->addJsVars([
            'API_URI' => $this->apiUri.'menuList',
        ]);

        $this->viewApp($data);
    }

    public function menuAuth()
    {
        $this->titleList[] = 'MenuAuth';

        $this->addJsVars([
            'API_URI' => $this->apiUri.'menuAuth',
            'API_PARAMS' => [
                'grade_cd' => 'USR001'
            ],
        ]);
        $this->addWidgetVars($this->presetWidgetId('list'), ['component' => 'block.menu-auth', 'LIST_PAGING' => false]);

        $data['backLink'] = WEB_HISTORY_BACK;
        $data = $this->prepareListData($data);

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-menu-auth.js'),
            base_url('public/assets/builder/js/app-page-list.js'),
        ];

        $this->viewApp($data);
    }
}
