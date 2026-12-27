<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

class SysCfg extends Common
{
    function __construct()
    {
        parent::__construct();

        // 비밀번호 유형의 값을 검색 결과 유무로 한 글자씩 알아낼 수 없게 조건으로 받지 않는다
        $this->deniedRequestFields[] = 'cfg_val';

        $this->routeTitle = '환경값 설정';

        $this->load->model('Model_Sys_Cfg', 'Model');

        $this->setProperties($this->Model);

        if($this->flag !== 'admin') show_404();
    }

    /** 값을 고르면 유형도 함께 조회한다. 유형을 모르면 transformView 가 값을 뺀다 */
    protected function getListSelect($select, $model): array
    {
        $select = array_map('trim', array_filter(parent::getListSelect($select, $model), 'is_string'));
        if(in_array('cfg_val', $select, true) && !in_array('cfg_type', $select, true)) $select[] = 'cfg_type';
        return $select;
    }

    /**
     * 비밀번호 유형의 값은 응답(목록·상세·내보내기)에 싣지 않고 있는지만 cfg_val_set(Y|N) 으로 알린다.
     * 유형을 함께 조회하지 않아 알 수 없으면 값을 뺀다
     */
    protected function transformView($data): object
    {
        $data = parent::transformView($data);
        if(!property_exists($data, 'cfg_val')) return $data;

        $data->cfg_val_set = (string)$data->cfg_val !== '' ? 'Y' : 'N';
        if(($data->cfg_type ?? Model_Sys_Cfg::SECRET_TYPE) === Model_Sys_Cfg::SECRET_TYPE) $data->cfg_val = '';

        return $data;
    }

    /**
     * 소구분 000 은 카테고리다. 새 big_cfg 를 직접 입력하므로 카테고리 폼 규칙으로 검증한다
     */
    private function useBigCfgForm(): void
    {
        if($this->input->post_put('sml_cfg') === Model_Sys_Cfg::CATEGORY_SML) {
            $this->formConfig = $this->resolveFormConfig($this->resourceLoader->entityConfig('form_big_cfg_config', [], false));
        }
    }

    protected function beforeRemove($key = 0, $data = []): array
    {
        $cmbCfg = (string)($this->idData['cmb_cfg'] ?? $key);
        $row = $this->Model->getData([], ['where' => ['cmb_cfg' => $cmbCfg]]);

        if($row && $row->sml_cfg === Model_Sys_Cfg::CATEGORY_SML && $this->Model->getCntWhere(['big_cfg' => $row->big_cfg]) > 1) {
            $this->response(['code' => BAD_REQUEST, 'msg' => 'You Should Delete Configs In The Category']);
        }

        return parent::beforeRemove($key, $data);
    }

    protected function beforePost($key = 0, $model = null): array
    {
        $this->useBigCfgForm();
        list($key, $data) = parent::beforePost($key, $model);
        $this->checkRowKeys($key, $data);
        $data = $this->keepSecretValue($key, $data);
        $this->checkCfgValue($key, $data);

        return [$key, $data];
    }

    protected function beforePut($key = 0, $model = null): array
    {
        $this->useBigCfgForm();
        list($key, $data) = parent::beforePut($key, $model);
        $this->checkRowKeys($key, $data);
        $data = $this->keepSecretValue($key, $data);
        $this->checkCfgValue($key, $data);

        return [$key, $data];
    }

    protected function beforePatch($key = 0, $model = null): array
    {
        list($key, $data) = parent::beforePatch($key, $model);
        $this->checkRowKeys($key, $data);
        $data = $this->keepSecretValue($key, $data);
        $this->checkCfgValue($key, $data);

        return [$key, $data];
    }

    /**
     * 등록한 행의 키·대구분·소구분은 바꿀 수 없다. 값 행을 소구분 000 으로 보내 카테고리로 바꾸는 것도 여기서 막는다
     */
    private function checkRowKeys($key, array $data): void
    {
        $row = $this->Model->getData([], ['where' => ['cmb_cfg' => (string)($this->idData['cmb_cfg'] ?? $key)]]);
        if(!$row) return;

        foreach (['cmb_cfg', 'big_cfg', 'sml_cfg'] as $field) {
            if(isset($data[$field]) && (string)$data[$field] !== $row->{$field}) {
                $this->cfgError($field, $data[$field], '키, 대구분, 소구분은 바꿀 수 없습니다.');
            }
        }
    }

    /**
     * 코드가 읽는 환경값은 쓸 수 있는 값만 받는다. 비우면 기본 동작이다
     */
    private function checkCfgValue($key, array $data): void
    {
        $this->checkDropdownValue($key, $data);

        if(!array_key_exists('cfg_val', $data)) return;

        $value = trim((string)$data['cfg_val']);
        if($value === '') return;

        $cmbCfg = $this->idData['cmb_cfg'] ?? ($data['cmb_cfg'] ?? '');
        if($cmbCfg === '') $cmbCfg = $key ?: ($data['big_cfg'] ?? '').'_'.($data['sml_cfg'] ?? '');

        switch ($cmbCfg) {
            case 'SYS_USER_TOKEN_LIFETIME' :
                // 인증 토큰 유효 시간(common_helper token_lifetime). 비우면 .env TOKEN_LIFETIME
                if(!ctype_digit($value)) $this->cfgError('cfg_val', $value, '토큰 유효 시간은 0 이상의 정수(초)로 입력하세요. 0 은 만료 없음입니다.');
                break;
            case 'SYS_USER_SIGNUP_EMAIL_YN' :
            case 'SYS_USER_SIGNUP_TEL_YN' :
            case 'SYS_USER_APPROVE_YN' :
                if(!in_array($value, ['Y', 'N'], true)) $this->cfgError('cfg_val', $value, 'Y 또는 N 으로 입력하세요.');
                break;
            case 'SYS_USER_PASSWORD_FIND_MODE' :
                if(!in_array($value, ['show', 'reset'], true)) $this->cfgError('cfg_val', $value, 'show 또는 reset 으로 입력하세요.');
                if($value === 'show' && !PASSWORD_DECRYPTABLE) $this->cfgError('cfg_val', $value, '복호화할 수 없는 저장 방식에서는 비밀번호 표시를 고를 수 없습니다.');
                break;
            case 'SYS_USER_LOG_KEEP_DAYS' :
                if(!ctype_digit($value) || (int)$value > 36500) $this->cfgError('cfg_val', $value, '로그 보관 기간은 0 이상 36500 이하의 정수(일)로 입력하세요.');
                break;
        }
    }

    /**
     * 저장된 비밀번호 유형의 값은 화면이 모르므로, 비워 보내면 그대로 두고 새로 적은 값만 저장한다.
     * 유형을 바꾸면 저장된 값이 화면에 드러나므로 값을 다시 적게 한다. 값을 없애려면 환경값을 지운다
     */
    private function keepSecretValue($key, array $data): array
    {
        $row = $this->getStoredRow($key);
        if(!$row || $row->cfg_type !== Model_Sys_Cfg::SECRET_TYPE || (string)$row->cfg_val === '') return $data;
        if(trim((string)($data['cfg_val'] ?? '')) !== '') return $data;

        if(($data['cfg_type'] ?? $row->cfg_type) !== Model_Sys_Cfg::SECRET_TYPE) {
            $this->cfgError('cfg_val', '', '비밀번호 유형을 다른 유형으로 바꾸려면 환경설정 값을 다시 입력하세요.');
        }
        unset($data['cfg_val']);
        return $data;
    }

    private function getStoredRow($key): ?object
    {
        $cmbCfg = (string)($this->idData['cmb_cfg'] ?? $key);
        if($cmbCfg === '' || $cmbCfg === '0') return null;
        $row = $this->Model->getData([], ['where' => ['cmb_cfg' => $cmbCfg]]);
        return is_object($row) ? $row : null;
    }

    /**
     * 드롭다운은 선택지가 있어야 하고 값은 선택지 중 하나여야 한다. 수정 화면은 바뀐 칸만 보내므로 보내지 않은 칸은 저장된 값으로 본다
     */
    private function checkDropdownValue($key, array $data): void
    {
        $row = $this->getStoredRow($key);

        if(($data['cfg_type'] ?? ($row->cfg_type ?? '')) !== 'dropdown') return;

        $options = Model_Sys_Cfg::parseOptions($data['cfg_options'] ?? ($row->cfg_options ?? ''));
        if(!count($options)) $this->cfgError('cfg_options', '', '드롭다운은 선택지를 입력하세요.');

        $value = trim((string)($data['cfg_val'] ?? ($row->cfg_val ?? '')));
        if(!array_key_exists($value, $options)) {
            $this->cfgError('cfg_val', $value, '환경설정 값은 선택지 중 하나여야 합니다.');
        }
    }

    private function cfgError(string $param, $value, string $msg): void
    {
        $this->responseError([
            'location' => __METHOD__,
            'param' => $param,
            'value' => $value,
            'msg' => $msg,
        ], [], RestController::HTTP_BAD_REQUEST);
    }
}
