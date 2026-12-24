<?php
/**
 * 상세 (BuilderView). 화면이 연 레코드 또는 settings.key 의 레코드를 보여 준다. docs/builder/components.md 7장
 */
return [
    'name' => 'block.view',
    'title' => 'View',
    'description' => 'Read-only record of a resource.',
    'category' => 'data',
    'version' => 1,
    'extends' => 'block._base',
    'props' => [
        'actions' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value', 'description' => 'list, edit, delete.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button'],
        'key' => ['type' => 'mixed', 'accepts' => ['int', 'string'], 'description' => 'Record to show. Empty: the record of the screen.'],
        'subtype' => ['type' => 'string', 'enum' => ['base', 'grid', 'article']],
        'formConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['form']],
        'checkOwner' => ['type' => 'bool'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_view'],
    'js' => 'block.view',
    'save' => [],
];
