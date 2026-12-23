<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Common.php';

class System extends Common
{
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
        $bigCfgFormData = $this->setFormData($bigCfgColumns);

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
            'FORM_REGEXP' => $this->config->item('regexp'),
            'EXTRA_FORMDATA' => $bigCfgFormData,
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
        $bigCdFormData = $this->setFormData($bigCdColumns);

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
            $this->addJsVars(['LIST_BUTTONS' => $buttons]);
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
            'FORM_REGEXP' => $this->config->item('regexp'),
            'EXTRA_FORMDATA' => $bigCdFormData,
        ]);

        $this->viewApp($data);
    }

    public function menuList()
    {
        $this->titleList[] = 'MenuList';

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = 'builder/system/'.snakeize($this->router->method);
        $data = $this->prepareFormData($data);

        $data['menuConfList'] = $this->getMenuList();
        $data['menuCachedList'] = $this->cache->file->get('menu_done')===false?[]:$this->cache->file->get('menu_done');
        $data['isMenuCached'] = !empty($data['menuCachedList']);
        $data['btnDisabled'] = $data['isMenuCached']?'':'disabled';

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-menu-list.js'),
        ];

        $this->addJsVars([
            'API_URI' => $this->apiUri.'menuList',
            'FORM_REGEXP' => $this->config->item('regexp'),
        ]);

        $this->viewApp($data);
    }

    public function menuAuth()
    {
        $this->titleList[] = 'MenuAuth';

        $this->addJsVars([
            'API_URI' => $this->apiUri.'menuAuth',
            'FORM_REGEXP' => $this->config->item('regexp'),
            'API_PARAMS' => [
                'grade_cd' => 'USR001'
            ],
            'LIST_PAGING' => false,
        ]);

        $data['backLink'] = WEB_HISTORY_BACK;
        $data = $this->prepareListData($data);

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-menu-auth.js'),
            base_url('public/assets/builder/js/app-page-list.js'),
        ];

        $this->viewApp($data);
    }
}
