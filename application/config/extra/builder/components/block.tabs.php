<?php
/**
 * 탭 폼. block.form 과 같고 칸을 탭 정의(tabs_{이름}_config)로 나눈다. docs/builder/components.md 7장
 */
return [
    'name' => 'block.tabs',
    'title' => 'Form with tabs',
    'description' => 'Form whose fields are grouped by tabs_{name}_config.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'form',
    'extends' => 'block._base',
    'props' => [
        'actions' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value', 'description' => 'list, delete. list false: stay on the screen after saving.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button'],
        'key' => ['type' => 'mixed', 'accepts' => ['int', 'string'], 'description' => 'Record to update. Empty: the record of the screen, or create.'],
        'tabsConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['tabs']],
    ],
    'render' => ['path' => 'block', 'view' => 'block_form'],
    'js' => 'block.tabs',
    'save' => [],
];
