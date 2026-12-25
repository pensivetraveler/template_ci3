<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 등록·수정·상세 화면: 입력 값, 상세 칸, 폼 스크립트 (MY_Builder_WEB)
 */
trait BuilderWebFormTrait
{
    /** 폼 화면 블록의 설정 */
    protected function addFormWidget(array $methodConfig): void
    {
        $this->formExist = true;
        $this->formColumns = $this->setFormColumns($methodConfig['resourceConfig']);
        $this->addWidgetVars($this->presetWidgetId('form'), [
            'component' => 'block.form',
            'FORM_DATA' => $this->skipHiddenTabValidation($this->setFormData()),
            'FORM_REGEXP' => $this->config->item('regexp'),
            'FORM_TYPE' => $methodConfig['subtype']??'base',
        ]);
    }

    /** 상세 화면 블록의 설정 */
    protected function addViewWidget(array $methodConfig): void
    {
        $viewId = $this->presetWidgetId('view');
        $vars = [
            'component' => 'block.view',
            'VIEW_COLUMNS' => $this->setViewColumns($viewId),
            'VIEW_TYPE' => $methodConfig['subtype'],
            // true 면 내가 만든 데이터일 때만 수정·삭제 버튼 표시 (게시판 등)
            'VIEW_CHECK_OWNER' => (bool)($methodConfig['properties']['checkOwner'] ?? false),
        ];
        // 게시글 틀의 본문: 저장 때 서버가 정화하는 칸만 HTML 로 보여 준다 (나머지는 글자로)
        if($methodConfig['subtype'] === 'article') $vars['VIEW_HTML'] = $this->getRichTextFields();
        $readApi = $methodConfig['properties']['readApi'] ?? '';
        if(is_string($readApi) && $readApi !== '') $vars['READ_API_URI'] = $this->apiUri.$readApi;
        $this->addWidgetVars($viewId, $vars);

        if(!empty($methodConfig['properties']['isComments'])) $this->addCommentWidget($viewId);
    }

    /** 저장 때 서버가 HTML 을 정화하는 칸 (MY_Builder_API::sanitizeRichTextFields 와 같은 기준: form 설정의 subtype quill) */
    protected function getRichTextFields(): array
    {
        return array_values(array_column(array_filter($this->setFormColumns($this->methodConfig['properties']['formConfig'] ?: null), function ($item) {
            return ($item['subtype'] ?? '') === 'quill';
        }), 'field'));
    }

    /**
     * 댓글 블록(block.comments)의 설정. $owner 는 이 댓글을 품은 상세의 id (KEY 를 그 상세에서 읽는다), 혼자 놓였으면 null
     */
    protected function addCommentWidget(?string $owner = null): void
    {
        $target = $this->getCommentTarget();
        if($target === null) {
            log_message('error', "comments of '{$this->router->class}/{$this->router->method}' : needs one identifier, and properties.commentApi unless it is article_id");
            return;
        }

        $this->addWidgetVars($this->presetWidgetId('comments'), [
            'component' => 'block.comments',
            'COMMENT_API_URI' => $this->apiUri.$target['api'],
            'COMMENT_FIELD' => $target['field'],
        ] + ($owner === null ? [] : ['owner' => $owner]));
    }

    /**
     * 댓글 API 와 대상 레코드를 가리키는 필드(= 레코드의 식별자). 정할 수 없으면 null.
     * 목록 API 는 모르는 조건을 버리고 전체를 주므로, 게시글 댓글(comments)을 다른 식별자로 부르지 않는다
     */
    protected function getCommentTarget(): ?array
    {
        $identifiers = array_values($this->setIdentifier());
        $api = ($this->methodConfig['properties']['commentApi'] ?? '') ?: 'comments';
        if(count($identifiers) !== 1 || !is_string($api) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $api)) return null;
        if(strcasecmp($api, 'comments') === 0 && $identifiers[0] !== 'article_id') return null;
        return ['api' => $api, 'field' => $identifiers[0]];
    }

    /**
     * 설정만으로 그리는 상세 보기 화면인지: category view + type base.
     * type 이 dashboard·statistics 처럼 다르면 컨트롤러·전용 뷰가 그리는 화면이라 이 경로를 타지 않는다.
     * subtype 은 화면 틀(view_{subtype}.php: base·grid·modal·article)
     */
    protected function isDetailView(): bool
    {
        return ($this->methodConfig['category'] ?? '') === 'view' && ($this->methodConfig['type'] ?? '') === 'base';
    }

    protected function prepareViewData($data): array
    {
        $viewId = $data['viewWidgetId'] = $this->presetWidgetId('view');
        $data['viewType'] = $this->methodConfig['subtype'];

        // 2번째 인자는 폼 형태(page), 3번째가 subtype(grid 면 12칸 행으로 나눔)
        $data['viewData'] = reformat_form_data_by_type($this->widgetVar($viewId, 'VIEW_COLUMNS', []), 'page', $data['viewType']);

        $data['identifier'] = array_filter($this->viewColumns, function ($item) {
            return array_key_exists('field', $item)&&in_array($item['field'], $this->jsVars['IDENTIFIER']);
        });

        // 목록은 항상, 수정은 수정 화면(edit 메서드)과 수정 권한이 있을 때, 삭제는 삭제 권한이 있을 때
        $data['actions'] = array_values(array_filter(reformat_bool_type_list($this->methodConfig['actions']), function ($action) {
            switch ($action) {
                case 'list' : return true;
                case 'edit' : return in_array('edit', $this->routeConfig['properties']['allows']) && is_auth_avaliable('update', $this->pageAuth);
                case 'delete' : return is_auth_avaliable('delete', $this->pageAuth);
                default : return in_array($action, $this->routeConfig['properties']['allows']);
            }
        }));
        $data['buttons'] = $this->methodConfig['buttons']??[];

        $data['isComments'] = $this->widgetVar($this->presetWidgetId('comments'), 'component') === 'block.comments';

        // 입력 요소가 있을 때만 폼 자산을 붙임 (hidden·common 은 입력 요소가 아님). 댓글 입력 폼은 prepareCommentData() 가 붙인다
        if(count(array_filter($this->viewColumns, function($item) {
            return !in_array($item['type'], ['view', 'hidden', 'common'], true);
        }))) {
            $this->addFormScripts();
        }

        if($data['isComments']) $data = $this->prepareCommentData($data);

        // subPage 를 정하지 않으면 viewApp() 이 {flag}/{class}/view → … → builder/layout/view 순으로 찾는다 (전용 뷰 우선)

        return $data;
    }

    /** 댓글 블록의 뷰 값 (layout/block_comments.php) */
    protected function prepareCommentData(array $data): array
    {
        $data['commentWidgetId'] = $this->presetWidgetId('comments');
        $data['commentField'] = $this->widgetVar($data['commentWidgetId'], 'COMMENT_FIELD');
        if(!isset($data['commentTitle'])) $data['commentTitle'] = lang('Comments');

        // 입력 폼이 FormValidation 을 쓴다
        $this->addFormScripts();
        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/class/BuilderComments.js'),
        ];
        return $data;
    }

    protected function prepareFormData($data): array
    {
        // sysCode 처럼 목록 화면이 이 메서드로 옆 폼을 준비하기도 한다
        $formId = $data['formWidgetId'] = $this->presetWidgetId($this->listForm ? 'side' : 'form');
        $data['formType'] = $this->methodConfig['type'];
        $data['formSubType'] = $this->methodConfig['subtype'];
        $data['formData'] = restructure_form_data_by_type($this->widgetVar($formId, 'FORM_DATA', []), $data['formType'], $data['formSubType'], $this->getFormTabs());

        $data['actions'] = array_values(array_filter(reformat_bool_type_list($this->methodConfig['actions']), function ($action) {
            return $action === 'delete' || in_array($action, $this->routeConfig['properties']['allows']);
        }));
        $data['buttons'] = $this->methodConfig['buttons']??[];

        if(!array_key_exists('subPage', $data))
            $data['subPage'] = 'builder/layout/form';

        $this->addFormScripts();

        return $data;
    }

    /**
     * tabs 레이아웃의 탭 정의 (resolve_form_tabs()). 찾는 순서는 다른 엔티티 설정과 같다:
     * properties.tabsConfig(없으면 resourceConfig) → tabs_{class}_{method}_config → tabs_{class}_config
     */
    protected function getFormTabs(): array
    {
        if(($this->methodConfig['type'] ?? '') !== 'tabs') return [];

        $add = ($this->methodConfig['properties']['tabsConfig'] ?? '') ?: ($this->methodConfig['resourceConfig'] ?: null);
        return resolve_form_tabs(
            $this->resourceLoader->entityConfig($this->setConfigList('tabs', $add), [], false),
            $this->session->userdata('user_cd')
        );
    }

    /**
     * 이 사용자에게 숨긴 탭의 필드는 화면 검증을 끈다 (보이지 않는 칸의 오류로 저장이 막히지 않도록, 서버도 그 값을 받지 않음)
     */
    protected function skipHiddenTabValidation(array $formData): array
    {
        $hidden = get_hidden_tab_fields($formData, $this->getFormTabs());
        if(!count($hidden)) return $formData;

        return array_map(function ($item) use ($hidden) {
            if(isset($item['field']) && in_array($item['field'], $hidden, true)) $item['form_attributes']['form_validation'] = false;
            return $item;
        }, $formData);
    }

    /**
     * @param string|null $widgetId 칸 id 접두가 될 폼 widget id (없으면 이 화면의 기본 폼)
     */
    protected function setFormData($formColumns = [], ?string $widgetId = null): array
    {
        $idPrefix = ($widgetId ?? $this->presetWidgetId($this->listForm ? 'side' : 'form')).'-';
        if(empty($formColumns)) $formColumns = $this->formColumns;

        $result = [];
        $groups = [];
        $attr = [];
        foreach ($formColumns as $i=>$item) {
            if(isset($item['type']) && $item['type'] === 'common') {
                $result[] = $item;
                continue;
            }

            if (!$item['form']) continue;

            if ($item['subtype'] === 'identifier' && !in_array($this->router->method, ['index', 'list'])){
                // page type form 에 identifier default 값 부여. widgets 블록은 화면 주소와 상관없으므로 settings.key 만
                if($this->currentBlock !== null)
                    $item['default'] = is_array($this->currentBlock['key']) ? ($this->currentBlock['key'][$item['field']] ?? '') : $this->currentBlock['key'];
                elseif(end($this->uri->segments) !== $this->router->method)
                    $item['default'] = end($this->uri->segments);
            }

            /**
             * 예외 처리 : textarea 가 wysiwyg quill 인 경우
             */
            if($this->listForm && $item['type'] === 'textarea' && $item['subtype'] !== 'autosize'){
                $item['subtype'] = 'autosize';
            }

            // 페이지 폼의 textarea + quill 은 에디터(field.quill 의 custom.quill)로 그린다.
            // 화면이 custom 칸을 폼 subtype(base·grid)으로 그리므로 같은 이름으로 확인하고, 에디터가 그 틀을 받지 않으면 textarea 그대로
            if(!$this->listForm && $item['type'] === 'textarea' && $item['subtype'] === 'quill') {
                $pageFormSubType = $this->methodConfig['subtype'] ?? 'base';
                if(get_field_unit_view('custom', 'quill', $pageFormSubType) !== '') $item['type'] = 'custom';
            }

            if ($item['group'] !== 'base') {
                if(!in_array($item['group'], $groups)) {
                    $groups[] = $item['group'];
                    $attr = array_merge($this->config->get("builder_form_base_group_attributes", []), $item['group_attributes']);
                }else{
                    $attr = array_merge(
                        $attr,
                        $item['group_attributes'],
                    );
                }

                // repeater base
                if($attr['type'] === 'base' && $attr['group_repeater']) {
                    $attr['type'] = 'repeater_'.$attr['repeater_type'];
                }

                $item['group_attributes'] = $attr;

                $item['id'] = get_group_field_id($item['group_attributes'], $item['group'], $item['field'], 0, $idPrefix);
                $item['name'] = get_group_field_name($item['group_attributes'], $item['group'], $item['field']);

                $item['form_attributes'] = array_merge(
                    $item['form_attributes'],
                    [
                        'group_name' => $item['group'],
                        'group_field' => $item['field'],
                        'group_key' => $item['group_attributes']['key'],
                        'group_view' => $attr['type'],
                    ]
                );
            }else{
                // group category 예외처리
                $item['group_attributes'] = [];
                $item['id'] = get_form_item_id($item['field'], $idPrefix);
                $item['name'] = $item['field'];
            }

            // view type
            $item['view'] = $item['subtype'];

            if(is_record_picker($item)) $item['picker'] = $this->preparePicker($item);

            $result[] = $item;
        }

        return $result;
    }

    /**
     * 레코드 고르기 칸(field.record-picker)이 화면에 쓸 값. 고를 목록을 열 권한이 없으면 allowed 가 false 라 고르기 버튼이 없다.
     * 그룹 안의 칸은 저장 때 검사하지 않으므로(validateOptionValues 와 같음) 고르게 하지 않는다
     */
    protected function preparePicker(array $item): array
    {
        $picker = is_array($item['picker'] ?? null) ? $item['picker'] : [];
        $source = $picker['source'] ?? '';
        $allowed = $item['group'] === 'base' && $this->canOpenSource($source);
        if($item['group'] !== 'base') log_message('error', "record-picker '{$item['field']}' : not supported in a group");

        return [
            'source' => $source,
            'text' => $picker['text'] ?? '',
            'where' => (object)($picker['where'] ?? []),
            'allowed' => $allowed,
            // 저장된 값의 글자를 읽을 곳
            'api' => $allowed ? $this->apiUri.$this->getSourceApi($source) : '',
        ];
    }

    /** @param string $widgetId 칸 id 접두가 될 상세 widget id */
    protected function setViewColumns(string $widgetId, $name = null, $add = null): array
    {
        $config = [];
        if(isset($name)) {
            $config = $this->config->get($name, []);
        }else{
            // view 설정: resourceConfig(또는 $add) → view_{class}_{method}_config → view_{class}_config 순
            $config = $this->resourceLoader->entityConfig($this->setConfigList('view', $add ?? ($this->methodConfig['resourceConfig'] ?: null)), [], false);
            if(empty($config)) {
                // view 설정이 없으면 form 설정의 필드를 읽기 전용(view)으로 보여 준다
                $config = array_values(array_map(function($item) {
                    if(!in_array($item['type'], ['hidden', 'common'], true)) {
                        $item['type'] = 'view';
                        $item['subtype'] = 'base';
                    }
                    return $item;
                }, array_filter($this->setFormColumns($this->methodConfig['properties']['formConfig'] ?: null), function ($item) {
                    return !array_key_exists('form', $item) || $item['form'];
                })));
            }
        }

        if(!empty($config)) {
            $config = array_map(function ($item) use ($widgetId) {
                if(isset($item['subtype']) && $item['subtype'] === 'identifier') $item['type'] = 'hidden';
                if(!isset($item['category'])) $item['category'] = 'base';
                if(!isset($item['type'])) $item['type'] = 'view';
                if(!isset($item['subtype'])) $item['subtype'] = 'base';

                if($item['type'] === 'common') return $item;

                $item['id'] = get_form_item_id($item['field'], $widgetId.'-');
                // 뷰 템플릿은 lang($item['label']) 로 출력하므로 'lang:' 접두어를 뗀다 (form 설정은 setFormColumn 이 이미 뗌)
                if(isset($item['label']) && is_string($item['label']) && sscanf($item['label'], 'lang:%s', $line) === 1) $item['label'] = $line;
                if($item['type'] === 'hidden'){
                    $item = array_merge($this->config->get('builder_view_hidden_config'), $item);
                }else{
                    if($item['type'] !== 'view') {
                        $item = $this->setFormColumn($item);
                        // 돌려받는 것은 항목 전체다 (전에는 attributes 에 통째로 넣어 label·rules 등이 HTML 속성으로 나왔다, 빌더-283)
                        $item['name'] = $item['name'] ?? $item['field'];
                        $item = get_admin_form_attributes($item, 'page');
                    }
                    $item = array_merge($this->config->get('builder_view_base'), $item);
                }

                return $item;
            }, $config);
        }

        return $this->viewColumns = $config;
    }

    /** field.dropzone 은 정의의 assets 로 붙는다. 컴포넌트가 없는 dropzone-* subtype(파생 프로젝트 전용 뷰)도 같은 에셋을 쓰게 접두로 한 번 더 본다 */
    protected function addDropzoneAssets(): void
    {
        if(!$this->formExist) return;
        $usesDropzone = count(array_filter(array_column($this->formColumns, 'subtype'), function ($subtype) {
            return is_string($subtype) && strpos($subtype, 'dropzone') === 0;
        })) > 0;
        if($usesDropzone) $this->addFormAssets('dropzone');
    }

    protected function addFormScripts()
    {
        $this->addCSS[] = [
            base_url('public/assets/builder/vendor/libs/@form-validation/form-validation.css'),
            base_url('public/assets/builder/vendor/libs/bootstrap-maxlength/bootstrap-maxlength.css'),
        ];

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/vendor/libs/autosize/autosize.js'),
            base_url('public/assets/builder/vendor/libs/@form-validation/popular.js'),
            base_url('public/assets/builder/vendor/libs/@form-validation/bootstrap5.js'),
            base_url('public/assets/builder/vendor/libs/@form-validation/auto-focus.js'),
            base_url('public/assets/builder/vendor/libs/bootstrap-maxlength/bootstrap-maxlength.js'),
            base_url('public/assets/builder/vendor/libs/jquery-repeater/jquery-repeater.js'),
            base_url('public/assets/builder/vendor/libs/jquery-repeater/jquery-repeater-plugins.js'),
        ];
    }

    public function addFormAssets($assetName)
    {
        if(!in_array($assetName, $this->formAssets)) {
            $this->formAssets[] = $assetName;

            switch($assetName) {
                case 'select2' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_VENDOR_URI.'/libs/select2/select2.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url(BUILDER_ASSET_VENDOR_URI.'/libs/select2/select2.js'),
                    ];
                    break;
                case 'tagify' :
                    $this->addCSS[] = [
                        base_url('public/assets/builder/vendor/libs/tagify/tagify.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url('public/assets/builder/vendor/libs/tagify/tagify.js'),
                    ];
                    break;
                case 'dropzone' :
                    $this->addCSS[] = [
                        base_url('public/assets/builder/vendor/libs/dropzone/dropzone.css'),
                        base_url(BUILDER_ASSET_LIBS_URI.'/dropzone/style.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url('public/assets/builder/vendor/libs/dropzone/dropzone.js'),
                        base_url(BUILDER_ASSET_LIBS_URI.'/dropzone/common.js'),
                    ];
                    break;
                case 'quill' :
                    $this->addCSS[] = [
                        base_url('public/assets/builder/vendor/libs/quill/typography.css'),
                        base_url('public/assets/builder/vendor/libs/quill/katex.css'),
                        base_url('public/assets/builder/vendor/libs/quill/editor.css'),
                    ];

                    // app-page-preset.js: 툴바 구성 toolbarDefault (app-page-field-types.js 의 field.quill 이 쓴다)
                    $this->addJS['tail'][] = [
                        base_url('public/assets/builder/vendor/libs/quill/katex.js'),
                        base_url('public/assets/builder/vendor/libs/quill/quill.js'),
                        base_url('public/assets/builder/js/app-page-preset.js'),
                    ];
                    break;
                case 'coloris' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/coloris/coloris.min.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/coloris/coloris.min.js'),
                    ];
                    break;
                case 'custom-toggle' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/custom-toggle/style.css'),
                    ];

//                    $this->addJS['tail'][] = [
//                        base_url(BUILDER_ASSET_LIBS_URI.'/custom-toggle/common.js'),
//                    ];
                    break;
                case 'custom-carousel-simple' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/custom-carousel-simple/style.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/custom-carousel-simple/common.js'),
                    ];
                    break;
                case 'domain-register' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/domain-register/style.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/domain-register/common.js'),
                    ];
                    break;
                case 'ip-register' :
                    $this->addCSS[] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/ip-register/style.css'),
                    ];

                    $this->addJS['tail'][] = [
                        base_url(BUILDER_ASSET_LIBS_URI.'/ip-register/common.js'),
                    ];
                    break;
            }
        }
    }
}
