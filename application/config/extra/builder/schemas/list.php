<?php
/**
 * 목록 컬럼 schema (list_{name}_config 의 항목, form 항목의 list_attributes). list-filter.md 2·3장 (빌더-131).
 * 기본값은 builder_list_config.php builder_list_base — 검사만 여기서 한다.
 */
return [
    'name' => 'schema.list',
    'description' => 'List column items (list_{name}_config) and list_attributes of form items.',

    'definitions' => [
        'list_column' => [
            'type' => 'object',
            'props' => [
                'field' => ['type' => 'field'],
                'label' => ['type' => 'lang'],
                'list' => ['type' => 'bool'],
                // 셀 그리기 (row_num·actions 는 화면이 붙이는 내부용)
                'type' => ['type' => 'string', 'enum' => ['hidden', 'text', 'button', 'icon', 'img', 'checkbox', 'select', 'row_num', 'actions']],
                'subtype' => ['type' => 'string', 'ref' => 'structure_name'],
                'format' => ['type' => 'string', 'description' => 'Not read (rendering is decided by type).'],
                'icon' => ['type' => 'string', 'ref' => 'css_classes'],
                'text' => ['type' => 'lang'],
                'classes' => ['type' => 'list', 'items' => 'css_class'],
                'onclick' => ['type' => 'object', 'ref' => 'list_onclick'],
                'onClick' => ['type' => 'object', 'ref' => 'list_onclick'],
                // select 셀 change 시 부를 전역 함수 이름 (문자열만)
                'onchange' => ['type' => 'string', 'ref' => 'screen_function', 'callable' => 'onchange_functions'],
                'onChange' => ['type' => 'string', 'ref' => 'screen_function', 'callable' => 'onchange_functions'],
                'render' => ['type' => 'object', 'props' => ['callback' => ['type' => 'string', 'ref' => 'screen_function'], 'params' => ['type' => 'mixed']]],
                'option_attributes' => ['type' => 'object', 'component_prop' => 'field._base.option_attributes'],
                'options' => ['type' => 'object', 'open' => true, 'generated' => true],
                'orderable' => ['type' => 'bool'],
                'list_attributes' => ['type' => 'object', 'ref' => 'list_column'],
            ],
        ],
        'list_onclick' => [
            'type' => 'object',
            'props' => [
                // view·popup·redirect·download·bs, 그 밖은 window[kind](element, params)
                'kind' => ['type' => 'string', 'required' => true, 'ref' => 'screen_function', 'callable' => 'onclick_kinds'],
                'attrs' => ['type' => 'object', 'open' => true, 'props' => ['href' => ['type' => 'mixed']]],
                'params' => ['type' => 'mixed'],
                'noValue' => ['type' => 'bool'],
            ],
        ],
    ],

    'root' => ['type' => 'list', 'items' => 'list_column'],
];
