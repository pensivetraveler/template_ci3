<?php
/**
 * 칸 컴포넌트 공통 props (빌더-122, docs/builder/components.md).
 * form.md 3장 "Field item 키" 표를 데이터로 옮긴 것이다. 모든 field.* 컴포넌트가 이 props 를 받고, 컴포넌트 파일에는 더하는 것만 적는다.
 * - 값은 JSON 으로 옮길 수 있는 것만(문자열·숫자·불·null·배열). PHP 상수·함수·클래스 이름을 넣지 않는다.
 * - default 는 builder_form_config.php 의 builder_form_base·builder_form_base_form_attributes 와 같아야 한다(FieldComponentSchemaTest).
 *   런타임 기본값 병합은 지금처럼 builder_form_base 가 한다 — 이 파일은 schema(검사·문서·시각 빌더 속성 패널의 원천)다.
 * - structure: true 는 경로·함수·뷰 이름이 되는 "구조 값"(componentization-review.md 6장) — 2단계 검사기가 허용 목록·패턴으로 본다.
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
        // 예전 값 add·edit 는 2단계 리소스 로더가 create·update 로 바꿔 넣고 검사기가 경고한다(legacy).
        'mode' => [
            'type' => 'string',
            'enum' => ['create', 'read', 'update', 'filter'],
            'legacy' => ['add' => 'create', 'edit' => 'update'],
        ],
        // 컴포넌트 이름이 되는 칸 type·subtype, 뷰 파일 이름이 되는 값
        'structure_name' => ['type' => 'string', 'pattern' => '^[a-z0-9_-]+$', 'structure' => true],
    ],

    'props' => [
        'field' => ['type' => 'field', 'default' => '', 'description' => 'DB column = input name (except groups) = data key. "." becomes "_" in the element id.'],
        'label' => ['type' => 'lang', 'default' => '', 'description' => 'lang:xxx is translated. Default for placeholder and aria-label. Omitted label stays empty (no automatic lang key).'],
        'form' => ['type' => 'bool', 'default' => true, 'description' => 'false excludes the item from FORM_DATA (list-only column).'],
        'rules' => ['type' => 'rules', 'default' => '', 'description' => 'CI validation rules ("|" separated, "|" inside [] is kept). Source of HTML attributes, client and server validation. required_mod[<mode>|<mode>] takes the mode definition.', 'mode_param' => 'mode'],
        'errors' => ['type' => 'object', 'default' => [], 'description' => 'Per-rule messages {"required": "..."}.'],
        'category' => ['type' => 'string', 'default' => 'base', 'description' => 'No branching. Only adds the class form-input_{category}.'],
        'type' => ['type' => 'string', 'default' => 'text', 'ref' => 'structure_name', 'description' => 'Rendering, plugin and value branching (form.md section 4). type === subtype turns subtype into base.'],
        'subtype' => ['type' => 'string', 'default' => 'base', 'ref' => 'structure_name', 'description' => 'Plugin and custom view selection (form.md section 4). identifier marks the identifier field.'],
        'default' => ['type' => 'mixed', 'default' => '', 'description' => 'Initial value (set_value). Non-empty value is printed as data-default-value.'],
        'icon' => ['type' => 'string', 'default' => null, 'nullable' => true, 'description' => 'null: automatic by rules/type. "none": no icon. "svg:ri-xxx": SVG icon.'],
        'form_text' => ['type' => 'lang', 'default' => '', 'accepts' => ['string', 'object'], 'description' => 'Help text below the input (form.md 3-2). Object form {line, replace, icon, icon_size}.'],
        'attributes' => ['type' => 'object', 'default' => [], 'description' => 'Native HTML attributes (form.md 5-1). Automatic attributes win; class is appended after the automatic classes.'],
        'form_attributes' => [
            'type' => 'object',
            'default' => [],
            'description' => 'Custom behavior attributes printed as data-* (form.md 5-2). Merged with the defaults below.',
            // 기본값이 있는 키와 mode 를 받는 키만 적는다. 나머지 키는 form.md 5-2 표
            'props' => [
                'form_sync' => ['type' => 'bool', 'default' => true],
                'reset_value' => ['type' => 'bool', 'default' => true],
                'detect_changed' => ['type' => 'bool', 'default' => true],
                'with_btn' => ['type' => 'bool', 'default' => false],
                'with_list' => ['type' => 'bool', 'default' => false],
                'list_sorter' => ['type' => 'bool', 'default' => false],
                'list_onclick' => ['type' => 'string', 'default' => 'download'],
                'list_delete' => ['type' => 'bool', 'default' => false],
                'form_validation' => ['type' => 'bool', 'default' => true],
                'view_mod' => ['type' => 'list', 'items' => 'mode', 'accepts' => ['string', 'list'], 'description' => 'Modes that show the field ("a|b" or list). Empty = every mode.'],
                'editable' => ['type' => 'bool', 'description' => 'false: read-only in update mode.'],
                'writable' => ['type' => 'bool', 'description' => 'false: always read-only.'],
            ],
        ],
        'option_attributes' => [
            'type' => 'object',
            'default' => [],
            'description' => 'Option loading (form.md section 6). Empty = no options loaded.',
            'props' => [
                'option_field' => ['type' => 'field', 'description' => 'Option lookup key instead of field.'],
                'validate' => ['type' => 'bool', 'default' => true, 'description' => 'false skips the saved option value check (form.md 6-3).'],
            ],
        ],
        'group' => ['type' => 'string', 'default' => 'base', 'description' => 'Not "base": items with the same name render as one group block (form.md section 7).'],
        'group_attributes' => ['type' => 'object', 'default' => [], 'description' => 'Group settings (form.md section 7). Later items merge into earlier ones in the same group.'],
        'list' => ['type' => 'bool', 'default' => false, 'description' => 'Show as list column (list-filter.md).'],
        'list_attributes' => ['type' => 'object', 'default' => [], 'description' => 'List rendering settings (list-filter.md). Removed before form rendering.'],
        'tab' => ['type' => 'string', 'default' => '', 'description' => 'Tab name in tabs layout (key of tabs_{entity}_config). Wins over tab_index.'],
        'tab_index' => ['type' => 'int', 'default' => 0, 'description' => 'Tab number in tabs layout (n-th defined tab, or the number itself). Prefer tab.'],
        'colspan' => ['type' => 'int', 'enum' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], 'description' => 'Grid columns (col-md-{colspan}). Default grid 6, otherwise 12.'],
    ],

    // 설정에 쓰지 않는 자동 생성 키 (form.md 3-1) — 검사기가 설정에서 보면 경고할 대상
    'generated' => ['id', 'name', 'view', 'options'],

    'save' => [],
];
