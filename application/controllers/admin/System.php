<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Common.php';

class System extends Common
{
    // 아래 두 함수는 화면 준비만 하고, 같은 일을 블록(block.menu-list·block.menu-auth)도 한다. 권한은 블록이 이 화면의 메뉴로 다시 본다
    protected array $fragmentMethods = ['menuList', 'menuAuth'];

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
        $data = $this->prepareFormData($data);

        $bigCfgColumns = $this->setFormColumns('big_cfg');
        $bigCfgFormData = $this->setFormData($bigCfgColumns, 'big-cfg-form');

        $this->load->model('Model_Sys_Cfg');
        $data['category'] = $this->Model_Sys_Cfg->getBigCfgList();
        $data['data'] = $this->Model_Sys_Cfg->getListByBig()??[];
        $data['bigCfgFormData'] = restructure_form_data_by_type($bigCfgFormData);

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-system-config.js'),
        ];

        $this->addWidgetVars('big-cfg-form', ['component' => 'block.form', 'FORM_DATA' => $bigCfgFormData, 'FORM_REGEXP' => $this->config->item('regexp')]);
        $this->addJsVars([
            'API_URI' => $this->apiUri.'sysCfg',
            // 복호화할 수 없는 저장 방식에서는 비밀번호 표시를 고를 수 없다 (서버 검사는 SysCfg::checkCfgValue)
            'CFG_DISABLED_OPTIONS' => PASSWORD_DECRYPTABLE ? [] : ['SYS_USER_PASSWORD_FIND_MODE' => ['show']],
        ]);

        $this->viewApp($data);
    }

    public function sysCode()
    {
        $this->titleList[] = 'SysCode';

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = 'builder/system/system_codes';
        $data = $this->prepareFormData($data);

        $bigCdColumns = $this->setFormColumns('big_code');
        $bigCdFormData = $this->setFormData($bigCdColumns, 'big-cd-form');

        $this->load->model('Model_Sys_Code');
        $data['category'] = $this->Model_Sys_Code->getBigCodeList();
        $data['data'] = $this->Model_Sys_Code->getListByBig()??[];
        $data['bigCdFormData'] = restructure_form_data_by_type($bigCdFormData);

        $this->addCSS[] = [
            base_url('public/assets/builder/vendor/libs/datatables-bs5/datatables.bootstrap5.css'),
            base_url('public/assets/builder/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.css'),
            base_url('public/assets/builder/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.css'),
            base_url('public/assets/builder/vendor/libs/datatables-checkboxes-jquery/datatables.checkboxes.css'),
        ];

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/vendor/libs/datatables-bs5/datatables-bootstrap5.js'),
        ];

        $listId = $data['listWidgetId'] = $this->presetWidgetId('list');
        if(!$this->isSystemAdmin) {
            $buttons = array_filter($this->widgetVar($listId, 'LIST_BUTTONS', []), function ($item) {
                return !is_array($item);
            });
            $this->addWidgetVars($listId, ['LIST_BUTTONS' => $buttons]);
        }

        $data['columns'] = $this->widgetVar($listId, 'LIST_COLUMNS', []);

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-list.js'),
            base_url('public/assets/builder/js/app-page-system-code.js'),
        ];

        $this->addWidgetVars('big-cd-form', ['component' => 'block.form', 'FORM_DATA' => $bigCdFormData, 'FORM_REGEXP' => $this->config->item('regexp')]);
        $this->addJsVars([
            'API_PARAMS' => count($data['category'])>0?['big_cd' => $data['category'][0]->big_cd]:'',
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
