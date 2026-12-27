<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 시스템 설정(block.system-config)·시스템 코드(block.system-code) 블록의 설정과 화면 값 (MY_Builder_WEB, docs/builder/components.md 7-8).
 * 자기 화면(admin/System.php)과 widgets·fragment 의 블록(BuilderWebBlockTrait)이 함께 쓴다. 볼 수 있는지는 부르는 쪽이 먼저 본다
 */
trait BuilderWebSystemBlockTrait
{
    /** withBlock 안에서: 시스템 설정과 옆 폼 둘의 설정 */
    protected function addSystemConfigWidget(array $methodConfig): void
    {
        $this->addFormWidget($methodConfig);
        $this->addWidgetVars($this->presetWidgetId('form'), ['owner' => $this->presetWidgetId('config')]);
        $this->addSystemConfigVars();
    }

    protected function addSystemConfigVars(): void
    {
        $id = $this->presetWidgetId('config');
        $bigId = $this->presetWidgetId('bigConfig');
        $this->addBigFormWidget($bigId, 'big_cfg', $id);
        $this->addWidgetVars($id, [
            'component' => 'block.system-config',
            'form' => $this->presetWidgetId('form'),
            'big' => $bigId,
            // 복호화할 수 없는 저장 방식에서는 비밀번호 표시를 고를 수 없다 (서버 검사는 SysCfg::checkCfgValue)
            'DISABLED_OPTIONS' => PASSWORD_DECRYPTABLE ? [] : ['SYS_USER_PASSWORD_FIND_MODE' => ['show']],
            'SECRET_PLACEHOLDER' => lang('Config Value Is Set, Enter To Change'),
        ]);
    }

    /** layout/block_system_config.php 가 쓰는 값. 환경값은 이 HTML 로만 나가고 common.WIDGETS 에는 넣지 않는다 */
    protected function prepareSystemConfigData(array $data): array
    {
        $data = $this->prepareFormData($data);
        $data['configWidgetId'] = $this->presetWidgetId('config');
        $data['bigFormWidgetId'] = $this->presetWidgetId('bigConfig');
        $data['bigFormData'] = restructure_form_data_by_type($this->widgetVar($data['bigFormWidgetId'], 'FORM_DATA', []));

        $this->load->model('Model_Sys_Cfg');
        $data['category'] = $this->Model_Sys_Cfg->getBigCfgList();
        $data['data'] = $this->Model_Sys_Cfg->getListByBig() ?? [];
        $data['isSystemAdmin'] = $this->isSystemAdmin;

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-system-config.js'),
        ];

        return $data;
    }

    /** withBlock 안에서: 시스템 코드와 그 목록·옆 폼 둘의 설정 */
    protected function addSystemCodeWidget(array $methodConfig): void
    {
        $this->addListWidget($methodConfig);
        $this->addListSideWidgets($methodConfig);
        $this->addWidgetVars($this->presetWidgetId('list'), ['owner' => $this->presetWidgetId('code')]);
        $this->addSystemCodeVars();
    }

    protected function addSystemCodeVars(): void
    {
        $id = $this->presetWidgetId('code');
        $listId = $this->presetWidgetId('list');
        $bigId = $this->presetWidgetId('bigCode');

        // 대분류를 고치고 지우는 버튼은 시스템 관리자만
        if(!$this->isSystemAdmin) {
            $this->addWidgetVars($listId, ['LIST_BUTTONS' => array_filter($this->widgetVar($listId, 'LIST_BUTTONS', []), function ($item) {
                return !is_array($item);
            })]);
        }

        $this->addBigFormWidget($bigId, 'big_code', $id);
        $this->addWidgetVars($id, ['component' => 'block.system-code', 'list' => $listId, 'big' => $bigId]);
    }

    /** 코드 목록의 첫 조회 조건: 첫 대분류. 탭을 누르면 화면이 바꾼다 */
    protected function getSystemCodeParams()
    {
        $this->load->model('Model_Sys_Code');
        $category = $this->Model_Sys_Code->getBigCodeList();
        return count($category) ? ['big_cd' => $category[0]->big_cd] : '';
    }

    /** layout/block_system_code.php 가 쓰는 값 */
    protected function prepareSystemCodeData(array $data): array
    {
        $data = $this->prepareFormData($data);
        $data['codeWidgetId'] = $this->presetWidgetId('code');
        $data['listWidgetId'] = $this->presetWidgetId('list');
        $data['bigFormWidgetId'] = $this->presetWidgetId('bigCode');
        $data['bigFormData'] = restructure_form_data_by_type($this->widgetVar($data['bigFormWidgetId'], 'FORM_DATA', []));
        $data['columns'] = $this->widgetVar($data['listWidgetId'], 'LIST_COLUMNS', []);

        $this->load->model('Model_Sys_Code');
        $data['category'] = $this->Model_Sys_Code->getBigCodeList();
        $data['isSystemAdmin'] = $this->isSystemAdmin;

        $this->addListScripts('datatable');
        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-system-code.js'),
        ];

        return $data;
    }

    /** 카테고리·대분류(소구분 000)를 등록·수정하는 둘째 폼 */
    protected function addBigFormWidget(string $id, string $formConfig, string $owner): void
    {
        $this->addWidgetVars($id, [
            'component' => 'block.form',
            'owner' => $owner,
            'FORM_DATA' => $this->setFormData($this->setFormColumns($formConfig), $id),
            'FORM_REGEXP' => $this->config->item('regexp'),
        ]);
    }
}
