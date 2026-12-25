<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 요청 값 검증: form 규칙, 옵션 값, 식별자·행 존재, 고유 값 (MY_Builder_API)
 */
trait BuilderApiValidationTrait
{
    /**
     * PATCH는 일부 필드만 보내므로(목록 인라인 수정 등) 본문에 있는 필드의 form rules만 검증한다.
     */
    protected function validatePatchFormRules(array $data): void
    {
        if(is_empty($this->formConfig)) return;

        $formConfig = $this->formConfig;
        $this->formConfig = array_values(array_filter($formConfig, function ($item) use ($data) {
            $group = $item['group'] ?? '';
            return array_key_exists($item['field'] ?? '', $data) || ($group && $group !== 'base' && array_key_exists($group, $data));
        }));

        if(count($this->formConfig)) $this->validateFormRules('', $data);

        $this->formConfig = $formConfig;
    }

    /**
     * 선택형 필드(select·radio·checkbox) 값이 선택지에 있는지 검사한다 (등록·수정·부분 수정, form 규칙 검사 뒤).
     * - 요청에 값이 있는 기본 그룹 필드만. 빈 값은 required 규칙이 맡는다
     * - $allowStored: 수정이면 지금 저장된 값은 통과 (선택지가 사용 중인 것만이라 그 사이 빠진 값으로 저장이 막히지 않도록)
     * 검사 대상·제외 기준은 getValidatableOptionValues()
     */
    protected function validateOptionValues($data, bool $allowStored = false): void
    {
        if(!is_array($data) || !count($data) || is_empty($this->formConfig)) return;

        $fieldConfig = array_values(array_filter($this->formConfig, function ($item) use ($data) {
            $group = $item['group'] ?? '';
            return isset($item['field']) && array_key_exists($item['field'], $data) && (!$group || $group === 'base');
        }));

        $stored = null;
        // 지금 저장된 값인지
        $isStored = function (string $field, string $one, string $seperator = '') use (&$stored, $allowStored): bool {
            if(!$allowStored || !count($this->idData) || !property_exists($this, 'Model') || !$this->Model) return false;
            if($stored === null) $stored = (array)($this->Model->getDataWhere([], $this->idData) ?: []);
            $value = (string)($stored[$field] ?? '');
            return in_array($one, array_map('trim', $seperator === '' ? [$value] : explode($seperator, $value)), true);
        };
        $errors = [];
        $addError = function (string $field, $value, string $label) use (&$errors) {
            $errors[] = [
                'location' => 'BuilderApiValidationTrait::validateOptionValues',
                'param' => $field,
                'value' => $value,
                'type' => 'in_list',
                'msg' => $this->josa->__conv(lang(str_replace('lang:', '', $label))."{은} 선택할 수 있는 값이 아닙니다."),
            ];
        };
        foreach ($this->getValidatableOptionValues($fieldConfig) as $field => [$values, $seperator, $label]) {
            $value = $data[$field];
            if($value === null) continue;
            $list = is_array($value) ? $value : explode($seperator, (string)$value);

            foreach ($list as $one) {
                $one = is_scalar($one) ? trim((string)$one) : null;
                if($one === '' || ($one !== null && in_array($one, $values, true))) continue;

                if($one !== null && $isStored($field, $one, $seperator)) continue;

                $addError($field, $one, $label);
                break;
            }
        }

        // 레코드 고르기 칸: 화면을 거치지 않고 보낸 값일 수 있으므로 그 행이 있는지 다시 본다
        foreach ($fieldConfig as $item) {
            $value = $data[$item['field']];
            if(!is_record_picker($item) || $value === null || $value === '') continue;
            $one = is_scalar($value) ? trim((string)$value) : null;
            if($one !== null && ($isStored($item['field'], $one) || $this->isPickable($item, $one))) continue;
            $addError($item['field'], $one, $item['label'] ?? $item['field']);
        }

        if(count($errors)) {
            $this->responseError($errors, [
                'data' => $data,
            ], RestController::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * 레코드 고르기 칸의 값이 picker.model 에 있는 행의 식별자인지 (picker.where 조건까지).
     * 식별자는 글자까지 같아야 한다 — 숫자 컬럼은 DB 가 '7x' 를 7 로 읽는다. 모델을 적지 않은 칸은 확인할 수 없으므로 거부한다
     */
    protected function isPickable(array $item, string $value): bool
    {
        static $checked = [];

        $picker = is_array($item['picker'] ?? null) ? $item['picker'] : [];
        $model = $picker['model'] ?? '';
        if(!is_string($model) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $model)) {
            log_message('error', "record-picker '{$item['field']}' : picker.model is required to check the value");
            return false;
        }

        $where = is_array($picker['where'] ?? null) ? $picker['where'] : [];
        $cacheKey = json_encode([$model, $where, $value]);
        if(!isset($checked[$cacheKey])) {
            if(!isset($this->$model)) $this->load->model($model);
            $identifier = $this->$model->identifier;
            $row = (array)($this->$model->getDataWhere([], array_merge($where, [$identifier => $value])) ?: []);
            $checked[$cacheKey] = isset($row[$identifier]) && (string)$row[$identifier] === $value;
        }
        return $checked[$cacheKey];
    }

    /**
     * 선택지를 검사할 필드와 선택지 값: [필드 => [값 목록(문자열), 구분자, label]]
     * 서버가 선택지를 알 수 없거나 믿을 수 없는 필드는 뺀다:
     *   option_type 이 없음·none·blank·api·script(브라우저가 채움), 옵션 설정이 없어 기본 더미(Option 1/2)가 되는 field·static,
     *   선택지가 빈 필드, option_attributes.validate === false (직접 입력도 받는 select 등)
     * 일반 등록·수정(validateOptionValues)과 엑셀 가져오기(validateExcelData)가 같이 쓴다
     */
    protected function getValidatableOptionValues(array $fieldConfig): array
    {
        $result = [];
        foreach ($fieldConfig as $item) {
            if(!isset($item['field']) || !in_array($item['type'] ?? '', ['select', 'radio', 'checkbox'], true)) continue;

            $attr = $item['option_attributes'] ?? [];
            if(!is_array($attr) || !count($attr) || ($attr['validate'] ?? true) === false) continue;

            $type = $attr['option_type'] ?? '';
            if($type === '' || in_array($type, ['none', 'blank', 'api', 'script'], true)) continue;
            if($type === 'field' && is_empty(config_item('options')[$item['field']] ?? [])) continue;
            if($type === 'static' && is_empty($attr['option_data'] ?? [])) continue;

            $options = $this->getOptions($item['field'], $attr);
            if(!is_array($options) || !count($options)) continue;

            $result[$item['field']] = [array_map('strval', array_keys($options)), $attr['seperator'] ?? ',', $item['label'] ?? $item['field']];
        }
        return $result;
    }

    protected function validate($data = [], $model = null, $validate = true, $configName = '', $exceptRequiredKeys = [])
    {
        if($validate) $this->validateFormRules($configName, $data);

        $this->validateManually(
            $data,
            $model ?? $this->Model,
            $this->validateMessages,
            $this->validateCallback,
            $exceptRequiredKeys,
        );
    }

    protected function validateFormRules($configName = '', $data = []): array
    {
        $method = __METHOD__;
        $errors = [];
        $config = $this->config->get($configName, $this->formConfig, false);
        if(empty($data)) $data = $this->input->post_put();

        // base rule validation
        $config = array_map(function ($item) {
            if(!array_key_exists('rules', $item) || !$item['rules']) $item['rules'] = 'do_nothing';
            if(is_empty($item, 'group')) $item['group'] = 'base';
            return $item;
        }, array_filter($config, function ($item) {
            return ($item['type'] ?? '') !== 'common';
        }));
        // MY_Builder_WEB::setFormData 와 같이 그룹 항목의 group_attributes 를 순서대로 누적 병합
        $groups = [];
        foreach ($config as $item) {
            $group = $item['group'];
            if(!array_key_exists($group, $groups)) $groups[$group] = $group === 'base' ? [] : $this->config->get('builder_form_base_group_attributes');
            if($group !== 'base') $groups[$group] = array_merge($groups[$group], $item['group_attributes'] ?? []);
        }
        foreach ($groups as $group => $attr) {
            $groupConfig = array_filter($config, function($item) use ($group) {
                return $item['group'] === $group;
            });
            // CI3 set_rules()는 POST가 아니고 검증 데이터가 비어 있으면 규칙을 등록하지 않는다.
            // PUT·PATCH에서도 규칙이 등록되도록 요청 데이터를 먼저 넣고, 아래 분기에서 그룹별 데이터로 바꾼다.
            // 그룹마다 새로 검증한다. 앞 그룹 규칙이 남아 있으면 다음 그룹 run() 에서 다시 검사돼 같은 오류가 두 번 들어간다
            $this->form_validation->reset_validation();
            $this->form_validation->set_data(count($data) ? $data : ['_' => '']);
            $this->form_validation->set_rules($group === 'base' ? set_array_checkbox_rule_fields($groupConfig, $data) : $groupConfig);

            if($group === 'base') {
                $targetData = [];
                foreach ($data as $field => $value) {
                    if(in_array($field, array_column($groupConfig, 'field'))){
                        $targetData[$field] = $value;
                    }
                }
                $this->form_validation->set_data($targetData);
                if($this->form_validation->run() === false) {
                    $errors = array_merge(
                        $errors,
                        $this->setValidateFormErrors(validation_errors_array(), $method),
                    );
                }
            }else{
                $enveloped = $attr['envelope_name'];
                $targetData = [];
                if($enveloped) {
                    if(!array_key_exists($group, $data)) continue;
                    $targetData = $data[$group];
                    // 글자로 온 묶음도 검사한다: 반복 묶음은 행 하나로(빈 값이면 행 없음), 아니면 빈 묶음으로 본다 (v3.4 감사)
                    if(!is_array($targetData)) {
                        if($attr['group_repeater']) $targetData = in_array($targetData, [null, ''], true) ? [] : [$targetData];
                        else $targetData = ['_' => ''];
                    }
                }else{
                    foreach ($data as $field => $value) {
                        if(in_array($field, array_column($groupConfig, 'field'))){
                            $targetData[$field] = $value;
                        }
                    }
                }

                if($attr['group_repeater']) {
                    $rows = $targetData;
                    if(!$enveloped) {
                        // field[행 번호] 로 온 값을 행으로 모은다. 행을 지운 화면은 번호가 띄엄띄엄 온다
                        $rows = [];
                        foreach ($targetData as $field => $values) {
                            foreach ((array)$values as $i => $value) $rows[$i][$field] = $value;
                        }
                    }
                    foreach ($rows as $i => $row) {
                        if($enveloped && $this->isBlankRepeaterRow($row, $groupConfig, $_FILES[$group]['name'][$i] ?? [])) continue;
                        // 행마다 새로 검사한다. 앞 행의 오류와 값이 남으면 뒤 행의 오류가 되거나, 뒤 행에 빠진 칸이 앞 행의 값으로 통과한다 (빌더-279)
                        $this->form_validation->reset_validation();
                        // 글자로 온 행은 빈 행으로 본다. 빈 배열을 넣으면 CI 가 $_POST 전체를 대신 검사한다
                        if(!is_array($row)) $row = [];
                        $this->form_validation->set_data(count($row) ? $row : ['_' => '']);
                        $this->form_validation->set_rules(set_array_checkbox_rule_fields($groupConfig, $row));
                        if($this->form_validation->run() === false) {
                            $errors = array_merge(
                                $errors,
                                $this->setValidateFormErrors($this->form_validation->error_array(), $method, $group, $attr, $i),
                            );
                        }
                    }
                }else{
                    $this->form_validation->set_data($targetData);
                    if($this->form_validation->run() === false) {
                        $errors = array_merge(
                            $errors,
                            $this->setValidateFormErrors(validation_errors_array(), $method, $group, $attr),
                        );
                    }
                }
            }
        }

        // file rule validation
        foreach ($config as $item) {
            // Check if 'rules' exists in the array item
            if (isset($item['rules'])) {
                // Use regex to check
                foreach ($this->config->item('file_rules') as $rule=>$ruleData) {
                    if (preg_match("/{$ruleData['exp']}/{$ruleData['flags']}", $item['rules'], $matches)) {
                        $param = $matches[2]??null;
                        if($this->form_validation->{$rule}($item['field'], $matches[2]) === false){
                            $errors[] = [
                                'location' => $method,
                                'param' => $item['field'],
                                'value' => $param,
                                'type' => $rule,
                                'msg' => $this->form_validation->get_error_msg($rule, $item['label'], $param),
                            ];
                        }
                    }
                }
            }
        }

        if(count($errors)) {
            $this->responseError($errors, [
                'data' => $this->input->post(),
            ], RestController::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $data;
    }

    /**
     * 새로 더하고 채우지 않은 반복 행인지: 모든 칸이 비었거나 화면의 처음 값 그대로이고, 고른 파일도 없다.
     * 처음 값은 설정의 default, 없는 select 는 브라우저가 고르는 첫 선택지다.
     * 검사만 건너뛴다. 행은 요청 값에 남으므로 저장하는 컨트롤러가 버릴지 정한다
     */
    protected function isBlankRepeaterRow($row, array $groupConfig, $files): bool
    {
        if(!is_array($row) || count(array_filter((array)$files))) return false;

        $initials = [];
        foreach ($groupConfig as $item) {
            $default = (string)($item['default'] ?? '');
            if(($item['type'] ?? '') === 'select' && ($default === '' || !empty($item['form_attributes']['set_default_first']))) {
                $options = $item['options'] ?? [];
                // 묶은 선택지(optgroup)는 묶음 이름이 아니라 그 안의 첫 값이 골라진다
                foreach ($options as $group) {
                    if(!is_array($group)) break;
                    if(!count($group)) continue;
                    $options = $group;
                    break;
                }
                $default = (string)key($options);
            }
            $initials[$item['field']] = $default;
        }
        foreach ($row as $field => $value) {
            if($value === [] || $value === ['']) continue; // 모두 해제한 다중 체크박스
            if(is_array($value)) return false;
            $value = trim((string)$value);
            if($value !== '' && $value !== ($initials[$field] ?? '')) return false;
        }
        return true;
    }

    protected function setValidateFormErrors($errors, $method, $group = 'base', $attr = [], $i = 0)
    {
        return array_reduce($errors, function ($carry, $item) use ($method, $group, $attr, $i) {
            $param = preg_replace('/\[\]$/', '', $item['field']);
            if(!empty($attr)) {
                if($attr['envelope_name']) {
                    $param = $group.($attr['group_repeater']?"[$i]":'')."[$param]";
                }else{
                    $param = $param.($attr['group_repeater']?"[$i]":'');
                }
            }

            $carry[] = [
                'location' => $method,
                'param' => $param,
                'value' => $item['value'],
                'type' => $item['rule'],
                'msg' => $item['message'],
            ];
            return $carry;
        }, []);
    }

    protected function validateJson($required = [], $optional = [], $strList = [], $intList = [], $msgList = [], $callbacks = [])
    {
        $json_data = $this->input->raw_input_stream;
        $parsed_data = (array)json_decode($json_data);
        if(empty($required)) $required = array_keys($parsed_data);

        $dto = new class {};
        $dto->table = '';
        $dto->identifier = '';
        $dto->primaryKeyList = [];
        $dto->notNullList = empty($required)?array_keys($parsed_data):$required;
        $dto->nullList = $optional;
        $dto->strList = $strList;
        $dto->intList = $intList;
        $dto->fileList = [];

        $this->validateManually($parsed_data, $dto, $msgList, $callbacks);

        return $parsed_data;
    }

    protected function validateManually($data = [], $model = null, $msgList = [], $callbacks = [], $exceptRequiredKeys = [])
    {
        if($model === null || !isset($model->notNullList))
            $this->responseError([
                'location' => __METHOD__,
                'type' => 'required',
            ], [
                'code' => EMPTY_REQUIRED_DATA,
                'data' => $data,
            ]);

        if($this->input->method() === 'post') {
            foreach ($model->notNullList as $key) {
                if ($model->identifier && $key === $model->identifier) {
                    continue;
                }

                if (in_array($key, $model->primaryKeyList, true)) {
                    continue;
                }

                if (in_array($key, $exceptRequiredKeys, true)) {
                    continue;
                }

                if (array_key_exists($key, $callbacks)) {
                    $this->{$callbacks[$key]}();
                    continue;
                }

                $errorMsg = '';
                $value = null;
                $msg = '';

                if(array_key_exists($key, $msgList)) {
                    $msg = $msgList[$key];
                }else{
                    $lang = $model->table ? lang($model->table.'.'.$key) : $key;

                    // 파일 컬럼은 업로드 여부로 검사 (수정은 기존 파일이 유지되므로, 값이 이미 있으면 통과)
                    if(count($model->fileList) > 0 && in_array($key, $model->fileList)){
                        if(!is_file_posted($key) && is_empty($data, $key) && !count($this->idData)) {
                            $errorMsg = "File Data {$key} Is Missing.";
                            $data = uploaded_files_summary();
                            $msg = $this->josa->__conv("$lang{을} 업로드하세요.");
                        }
                    }else{
                        if(!array_key_exists($key, $data)) {
                            $errorMsg = 'Required';
                        }else if(is_empty($data, $key)) {
                            $value = $data[$key];
                            $errorMsg = 'empty';
                        }

                        if($errorMsg)
                            $msg = $this->josa->__conv("$lang{은} 필수 입력값 입니다.");
                    }
                }

                if($errorMsg) {
                    $this->responseError([
                        'location' => __METHOD__,
                        'param' => $key,
                        'value' => $value,
                        'type' => 'required',
                        'msg' => $errorMsg,
                    ], [
                        'code' => EMPTY_REQUIRED_DATA,
                        'msg' => array_key_exists($key, $msgList) ? $msgList[$key] : $msg,
                        'data' => $data,
                    ]);
                }
            }
        }

        return $data;
    }

    protected function checkIdentifierExist($key = 0, $strict = false, $model = null): array
    {
        if (!$model && property_exists($this, 'Model')) {
            $model = $this->Model;
        }

        if (is_null($model)) {
            if ($strict) {
                $this->responseError([
                    'location' => __METHOD__,
                    'param' => [
                        'class' => $this->router->class,
                    ],
                    'msg' => "Model is not defined",
                ]);
            }else{
                return $this->idData;
            }
        }

        $this->idData = [];

        if ($model->isAutoIncrement) {
            if (!$model->identifier) {
                if ($strict) {
                    $this->responseError([
                        'location' => __METHOD__,
                        'param' => [
                            'class' => $this->router->class,
                        ],
                        'msg' => "Identifier is not defined",
                    ]);
                }
            }

            $value = $key ?: $this->input->get($model->identifier);

            if ($value !== null && $value !== '') {
                // 자동 증가 식별자는 숫자만 받는다 — '7e0'·'7x' 도 DB 비교에서 7 로 맞았다 (v3.0 재감사)
                if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
                    $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
                }
                $this->idData[$model->identifier] = $value;
            }

            if ($strict && !count($this->idData)) {
                $this->responseError([
                    'location' => __METHOD__,
                    'param' => [
                        'class' => $this->router->class,
                    ],
                    'msg' => "Identifier value is missing",
                ]);
            }

            return $this->idData;
        }

        if (count($model->primaryKeyList) > 0) {
            $found = [];

            // 기본키가 하나뿐이면 URL 키(/sysCode/ABC001)를 그 값으로 쓴다. 없으면 쿼리 파라미터
            // (전에는 URL 키를 무시해 SysCode::beforeRemove 처럼 idData 와 $key 가 다른 출처에서 올 수 있었음)
            if (count($model->primaryKeyList) === 1 && $key !== null && $key !== '' && $key !== 0 && $key !== '0') {
                $this->idData = $this->useStoredKeyValues($model, [$model->primaryKeyList[0] => $key]);
                return $this->idData;
            }

            foreach ($model->primaryKeyList as $field) {
                $value = $this->input->get($field);

                if ($value !== null && $value !== '') {
                    $found[$field] = $value;
                }
            }

            if (count($found) === count($model->primaryKeyList)) {
                $this->idData = $this->useStoredKeyValues($model, $found);
                return $this->idData;
            }

            if (count($found) > 0 && $strict) {
                $this->responseError([
                    'location' => __METHOD__,
                    'param' => [
                        'table' => $model->table,
                    ],
                    'msg' => "ID Field and Values is not equivalent counts",
                ]);
            }

            return [];
        }

        if ($strict) {
            $this->responseError([
                'location' => __METHOD__,
                'param' => [
                    'table' => $model->table,
                ],
                'msg' => "There\'s No Columns for Identifying",
            ]);
        }

        return [];
    }

    /**
     * 문자열 키는 DB 비교(utf8mb4_general_ci)가 대소문자·끝 공백을 가리지 않아, 'BRD000 ' 처럼 보내면 행은 찾고
     * PHP 의 보호 조건(SysCode 카테고리 삭제 금지 등)은 다른 값으로 봐서 지났다 (v3.0 재감사).
     * 행이 있으면 저장된 키 값으로 바꿔 쓴다. 배열 값은 받지 않는다
     */
    protected function useStoredKeyValues($model, array $idData): array
    {
        foreach ($idData as $value) {
            if (!is_scalar($value)) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
        }
        $row = $this->db->select(array_keys($idData))->where($idData)->limit(1)->get($model->table)->row_array();
        if (!is_array($row)) return $idData;
        foreach (array_keys($idData) as $field) {
            if (array_key_exists($field, $row)) $idData[$field] = $row[$field];
        }
        return $idData;
    }

    protected function checkDataExist($data, $model = null, $exit = false): bool
    {
        if(is_null($model)) $model = $this->Model;
        $result = $this->checkCnt($data, $model);

        if($exit && !$result) {
            $this->response([
                'code' => DATA_NOT_EXIST,
            ], RestController::HTTP_NOT_FOUND);
        }

        return $result;
    }

    protected function checkUniqueExist($dto, $model = null)
    {
        // 등록 여부: _mode=add 이거나, 수정 대상 식별자가 없을 때(afterPost/afterPut 이 add 로 처리)
        $modeAdd = $this->mode === 'add' || !count($this->idData);

        if(is_null($model)) $model = $this->Model;
        if(count($model->uniqueKeyList) > 0){
            foreach ($model->uniqueKeyList as $key) {
                if(array_search($key, array_column($this->formConfig, 'field')) === false) continue;
                if(!array_key_exists($key, $dto)) continue;

                $idx = array_search($key, array_column($this->formConfig, 'field'));
                $config = $this->formConfig[$idx];
                if(!$modeAdd && (!array_key_exists('editable', $config['form_attributes']) || !$config['form_attributes']['editable'])) continue;

                $isIncludeDeleted = false;
                if(array_key_exists('form_attributes', $this->formConfig[$idx]) && !is_empty($this->formConfig[$idx]['form_attributes'], 'check_delete')) {
                    $isIncludeDeleted = $config['form_attributes']['check_delete'];
                }

                if($this->checkDuplicate([$key => $dto[$key]], $model, !$modeAdd?$dto:[], $isIncludeDeleted)){
                    $lang = $model?lang($model->table.'.'.$key):$key;
                    $this->response([
                        'code' => DATA_ALREADY_EXIST,
                        'msg' => $this->josa->__conv("동일 $lang{이} 이미 존재합니다."),
                    ], RestController::HTTP_CONFLICT);
                    break;
                }
            }
        }
    }

    protected function checkDuplicate($unique, $model = null, $dto = [], $isIncludeDeleted = false)
    {
        foreach ($unique as $key=>$val) {
            if(is_null($model)) {
                if(property_exists($this, 'Model_Parent') && in_array($key, $this->Model_Parent->uniqueKeyList)) {
                    $model = $this->Model_Parent;
                }else if(property_exists($this, 'Model_Child') && in_array($key, $this->Model_Child->uniqueKeyList)) {
                    $model = $this->Model_Child;
                }else if(property_exists($this, 'Model')){
                    $model = $this->Model;
                }
            }

            // 수정 중인 자기 행은 제외. 메인 Model은 URL·쿼리로 확인한 idData, 그 외에는 dto의 식별자 값
            $whereNot = [];
            if(!is_empty($dto) && $model->identifier) {
                $isMainModel = property_exists($this, 'Model') && $model === $this->Model;
                $selfId = ($isMainModel ? ($this->idData[$model->identifier] ?? null) : null) ?? ($dto[$model->identifier] ?? null);
                if($selfId !== null && $selfId !== '') $whereNot = [$model->identifier => $selfId];
            }
            return $model->checkDuplicate($unique, $whereNot, $isIncludeDeleted);
        }
    }

    protected function checkCnt($dto, $model = null)
    {
        if(is_null($model)) $model = $this->Model;
        return $model->getCnt($dto) > 0;
    }
}
