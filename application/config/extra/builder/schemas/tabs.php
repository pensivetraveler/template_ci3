<?php
/**
 * 폼 탭 정의 schema (tabs_{entity}_config). form.md 8-4 (빌더-131). 키가 탭 이름, 순서가 화면 순서.
 */
return [
    'name' => 'schema.tabs',
    'description' => 'Form tab definitions (tabs_{entity}_config): {tab name: {label, icon, user_cd, hide_empty}}.',

    'definitions' => [
        'tab_name' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_-]+$', 'structure' => true],
        'tab' => [
            'type' => 'object',
            'props' => [
                'label' => ['type' => 'lang'],
                'icon' => ['type' => 'string', 'ref' => 'css_classes'],
                'user_cd' => ['type' => 'list', 'items' => 'user_code'],
                'hide_empty' => ['type' => 'bool'],
            ],
        ],
        'user_code' => ['type' => 'string', 'pattern' => '^[A-Z0-9]+$'],
    ],

    'root' => ['type' => 'object', 'key_ref' => 'tab_name', 'values' => 'tab'],
];
