<?php
/**
 * 칸 컴포넌트 공통 props (빌더-122, docs/builder/components.md).
 * form.md 3장 "Field item 키" 표를 데이터로 옮긴 것이다. 모든 field.* 컴포넌트가 이 props 를 받고, 컴포넌트 파일에는 더하는 것만 적는다.
 * - 값은 JSON 으로 옮길 수 있는 것만(문자열·숫자·불·null·배열). PHP 상수·함수·클래스 이름을 넣지 않는다.
 * - default 는 builder_form_config.php 의 builder_form_base·builder_form_base_form_attributes 와 같아야 한다(FieldComponentSchemaTest).
 *   런타임 기본값 병합은 지금처럼 builder_form_base 가 한다 — 이 파일은 schema(검사·문서·시각 빌더 속성 패널의 원천)다.
 * - structure: true 는 경로·함수·뷰 이름이 되는 "구조 값"(componentization-review.md 6장) — 검사기(Resource_checker, 빌더-131)가 허용 목록·패턴으로 본다.
 * - 쓰이지 않는 키(form.md 의 "미구현")도 지우지 않고 적어 둔다 — 확장 지점이고, 검사기에는 "알려진 키"다.
 * - ref 는 이 파일이나 config/extra/builder/schemas/*.php 의 definitions 이름이다(list_column 등).
 */
return [
    'name' => 'field._base',
    'title' => 'Field (common props)',
    'description' => 'Props every form field component accepts (form.md section 3).',
    'category' => 'base',
    'version' => 1,

    // 여러 prop 이 같이 쓰는 값 모양
    'definitions' => [
        // 칸 규칙 mode = 데이터 동작 (componentization-review.md 5-5). filter 는 검색 폼.
        // 예전 값 add·edit 는 리소스 로더가 create·update 로 바꿔 넣고(Resource_loader::normalizeConfigs) 검사기가 경고한다(legacy).
        'mode' => [
            'type' => 'string',
            'enum' => ['create', 'read', 'update', 'filter'],
            'legacy' => ['add' => 'create', 'edit' => 'update'],
        ],
        // 컴포넌트 이름이 되는 칸 type·subtype, 뷰 파일 이름이 되는 값
        'structure_name' => ['type' => 'string', 'pattern' => '^[a-z0-9_-]+$', 'structure' => true],
        // 함수 이름의 모양. 선택지의 method 는 option_type 에 따라 다른 목록을 보므로 Resource_checker::checkObject 가 본다
        'function_name' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'structure' => true],
        // window[이름] 으로 부르는 화면 함수 이름 (render.callback·change_after.callback 등). string_ref 로도 쓰므로 ref 없이 적는다
        'screen_function' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'structure' => true, 'callable' => 'screen_functions'],
        // {callback, params} 또는 함수 이름 문자열
        'callback' => [
            'type' => 'object',
            'accepts' => ['string', 'object'],
            'string_ref' => 'screen_function',
            'props' => [
                'callback' => ['type' => 'string', 'ref' => 'screen_function'],
                'params' => ['type' => 'mixed'],
            ],
        ],
        // 네이티브 HTML 속성: 이름은 속성 이름 모양만, on* 이벤트 속성은 받지 않는다(CSP — 인라인 코드 없음)
        'html_attributes' => [
            'type' => 'object',
            'open' => true,
            'key_pattern' => '^[a-zA-Z_:][-a-zA-Z0-9_:.]*$',
            'deny_key_pattern' => '^on',
            'values' => ['type' => 'mixed', 'items' => ['type' => 'mixed']],
        ],
        // 이 설정 안의 다른 칸 이름 (show_if_field 등) — 검사기가 같은 설정에 있는지 본다
        'field_ref' => ['type' => 'field', 'same_config' => true],
    ],

    'props' => [
        'field' => ['type' => 'field', 'default' => '', 'description' => 'DB column = input name (except groups) = data key. "." becomes "_" in the element id.'],
        'label' => ['type' => 'lang', 'default' => '', 'description' => 'lang:xxx is translated. Default for placeholder and aria-label. Omitted label stays empty (no automatic lang key).'],
        'form' => ['type' => 'bool', 'default' => true, 'description' => 'false excludes the item from FORM_DATA (list-only column).'],
        'rules' => ['type' => 'rules', 'default' => '', 'description' => 'CI validation rules ("|" separated, "|" inside [] is kept). Source of HTML attributes, client and server validation. required_mod[<mode>|<mode>] takes the mode definition.', 'mode_param' => 'mode'],
        'errors' => ['type' => 'object', 'default' => [], 'open' => true, 'values' => ['type' => 'mixed'], 'description' => 'Per-rule messages {"required": "..."}.'],
        'category' => ['type' => 'string', 'default' => 'base', 'description' => 'No branching. Only adds the class form-input_{category}.'],
        'type' => ['type' => 'string', 'default' => 'text', 'ref' => 'structure_name', 'description' => 'Rendering, plugin and value branching (form.md section 4). type === subtype turns subtype into base.'],
        'subtype' => ['type' => 'string', 'default' => 'base', 'ref' => 'structure_name', 'description' => 'Plugin and custom view selection (form.md section 4). identifier marks the identifier field.'],
        'default' => ['type' => 'mixed', 'default' => '', 'description' => 'Initial value (set_value). Non-empty value is printed as data-default-value.'],
        'icon' => ['type' => 'string', 'default' => null, 'nullable' => true, 'description' => 'null: automatic by rules/type. "none": no icon. "svg:ri-xxx": SVG icon.'],
        'form_text' => [
            'type' => 'lang', 'default' => '', 'accepts' => ['string', 'object'],
            'description' => 'Help text below the input (form.md 3-2). Object form {line, replace, icon, icon_size}.',
            'props' => [
                'line' => ['type' => 'lang'],
                'replace' => ['type' => 'mixed', 'items' => ['type' => 'mixed'], 'values' => ['type' => 'mixed']],
                'icon' => ['type' => 'string'],
                'icon_size' => ['type' => 'mixed'],
            ],
        ],
        'attributes' => ['type' => 'object', 'default' => [], 'ref' => 'html_attributes', 'description' => 'Native HTML attributes (form.md 5-1). Automatic attributes win; class is appended after the automatic classes.'],
        'form_attributes' => [
            'type' => 'object',
            'default' => [],
            'description' => 'Custom behavior attributes printed as data-* (form.md 5-2). Merged with the defaults below.',
            // form.md 5-2 표의 키 전부 (default 가 있는 키 = builder_form_base_form_attributes)
            'props' => [
                'form_sync' => ['type' => 'bool', 'default' => true],
                'reset_value' => ['type' => 'bool', 'default' => true],
                'detect_changed' => ['type' => 'bool', 'default' => true],
                'with_btn' => ['type' => 'bool', 'default' => false],
                'with_list' => ['type' => 'bool', 'default' => false],
                'list_sorter' => ['type' => 'bool', 'default' => false],
                'list_onclick' => ['type' => 'string', 'default' => 'download'],
                'list_delete' => ['type' => 'mixed', 'accepts' => ['bool', 'string'], 'default' => false, 'description' => 'Delete button on list items; a string is the file type sent to deleteFile (default: field).'],
                'form_validation' => ['type' => 'bool', 'default' => true],
                'view_mod' => ['type' => 'list', 'items' => 'mode', 'accepts' => ['string', 'list'], 'description' => 'Modes that show the field ("a|b" or list). Empty = every mode.'],
                'editable' => ['type' => 'bool', 'description' => 'false: read-only in update mode.'],
                'writable' => ['type' => 'bool', 'description' => 'false: always read-only.'],
                'text_type' => ['type' => 'string', 'description' => 'Strip characters other than eng / num / eng|num on input.'],
                'btn_type' => ['type' => 'string', 'enum' => ['dup_check', 'addr_daum'], 'structure' => true, 'description' => 'Button next to the input (dup_check only is wired).'],
                'btn_params' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'dup_check' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'list_type' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'List item template: thumbnail / youtube / reply_list / file.'],
                'list_field' => ['type' => 'field', 'description' => 'Key to read list data from.'],
                'list_sorter_params' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'list_click' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'list_click_params' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'max_file_uploads' => ['type' => 'int', 'description' => 'Not read (form.md 5-2).'],
                'onchange_upload' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'onchange_preview' => ['type' => 'mixed', 'description' => 'Not read (form.md 5-2).'],
                'show_if_field' => ['type' => 'field', 'ref' => 'field_ref', 'description' => 'Field whose unit is shown only when this value equals show_if_value.'],
                'show_if_value' => ['type' => 'mixed'],
                'change_after' => ['type' => 'object', 'ref' => 'callback', 'description' => 'select2 change: window[callback](node, params).'],
                'set_default_first' => ['type' => 'bool', 'description' => 'First option becomes the default.'],
                'option_stack' => ['type' => 'string', 'enum' => ['horizon', 'vertical'], 'description' => 'Checkbox / radio layout.'],
                'wrap_with_border' => ['type' => 'bool'],
                'unit' => ['type' => 'lang', 'description' => 'number/unit unit text.'],
                'sample_file' => ['type' => 'string', 'description' => 'Sample download link after form_text.'],
                'check_delete' => ['type' => 'bool', 'description' => 'Include deleted rows in the unique check.'],
                // 자동 생성 (form.md 3-1) — 설정에 쓰면 검사기가 경고
                'form_field' => ['type' => 'field', 'generated' => true],
                'group_name' => ['type' => 'string', 'generated' => true],
                'group_field' => ['type' => 'string', 'generated' => true],
                'group_key' => ['type' => 'string', 'generated' => true],
                'group_view' => ['type' => 'string', 'generated' => true],
            ],
        ],
        'option_attributes' => [
            'type' => 'object',
            'default' => [],
            'description' => 'Option loading (form.md section 6). Empty = no options loaded.',
            'props' => [
                'option_type' => ['type' => 'string', 'pattern' => '^[a-z0-9_]*$', 'description' => 'field (default), static, method, code, db, model, custom, api, script, blank, none, or a key of config options.'],
                'option_data' => [
                    'type' => 'object', 'open' => true,
                    'description' => 'Source of option_type (form.md 6-2). method/custom/script take a function name, db a table, model a model class.',
                    'props' => [
                        'method' => ['type' => 'string', 'ref' => 'function_name'],
                        'function' => ['type' => 'string', 'ref' => 'function_name'],
                        'params' => ['type' => 'mixed'],
                        'table' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$', 'structure' => true],
                        'model' => ['type' => 'string', 'pattern' => '^[A-Z][A-Za-z0-9_]*$', 'structure' => true],
                        'url' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_/-]+$', 'structure' => true],
                        'select' => ['type' => 'object', 'open' => true],
                    ],
                ],
                'render' => [
                    'type' => 'object',
                    'description' => 'Option column mapping and per-option callback.',
                    'props' => [
                        'id' => ['type' => 'field'],
                        'text' => ['type' => 'field'],
                        'add' => ['type' => 'field'],
                        'extra' => ['type' => 'list', 'accepts' => ['string', 'list']],
                        'callback' => ['type' => 'string', 'ref' => 'screen_function'],
                        'params' => ['type' => 'mixed'],
                    ],
                ],
                'option_stack' => ['type' => 'string', 'description' => 'Not read (form_attributes.option_stack is used).'],
                'option_field' => ['type' => 'field', 'description' => 'Option lookup key instead of field.'],
                'validate' => ['type' => 'bool', 'default' => true, 'description' => 'false skips the saved option value check (form.md 6-3).'],
                'seperator' => ['type' => 'string', 'description' => 'Not read on save (always ","). View splits by it.'],
                'extra' => ['type' => 'list', 'accepts' => ['string', 'list']],
                'onload' => ['type' => 'object', 'ref' => 'callback'],
                'onchange' => ['type' => 'object', 'ref' => 'callback'],
            ],
        ],
        'group' => ['type' => 'string', 'default' => 'base', 'pattern' => '^[A-Za-z0-9_-]+$', 'description' => 'Not "base": items with the same name render as one group block (form.md section 7).'],
        'group_attributes' => [
            'type' => 'object',
            'default' => [],
            'description' => 'Group settings (form.md section 7). Later items merge into earlier ones in the same group.',
            'props' => [
                'label' => ['type' => 'lang'],
                'form_text' => ['type' => 'lang', 'accepts' => ['string', 'object']],
                'type' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'Group view form_{x}_group_{type}.'],
                'key' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_]*$'],
                'envelope_name' => ['type' => 'bool'],
                'group_repeater' => ['type' => 'bool'],
                'repeater_type' => ['type' => 'string', 'enum' => ['base', 'jquery', 'manual']],
                'repeater_id' => ['type' => 'field'],
                'repeater_count' => ['type' => 'int'],
                'colspan' => ['type' => 'int', 'enum' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]],
                'tab' => ['type' => 'string'],
                'tab_index' => ['type' => 'int'],
            ],
        ],
        'list' => ['type' => 'bool', 'default' => false, 'description' => 'Show as list column (list-filter.md).'],
        'list_attributes' => ['type' => 'object', 'default' => [], 'ref' => 'list_column', 'description' => 'List rendering settings (list-filter.md). Removed before form rendering.'],
        'tab' => ['type' => 'string', 'default' => '', 'description' => 'Tab name in tabs layout (key of tabs_{entity}_config). Wins over tab_index.'],
        'tab_index' => ['type' => 'int', 'default' => 0, 'description' => 'Tab number in tabs layout (n-th defined tab, or the number itself). Prefer tab.'],
        'colspan' => ['type' => 'int', 'enum' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], 'description' => 'Grid columns (col-md-{colspan}). Default grid 6, otherwise 12.'],
    ],

    // 설정에 쓰지 않는 자동 생성 키 (form.md 3-1) — 검사기가 설정에서 보면 경고할 대상
    'generated' => ['id', 'name', 'view', 'options'],

    'save' => [],
];
