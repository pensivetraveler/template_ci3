<?php
/**
 * 등록·수정 폼 (BuilderForm). 레코드 키가 있으면 수정, 없으면 등록. docs/builder/components.md 7장
 */
return [
    'name' => 'block.form',
    'title' => 'Form',
    'description' => 'Create or update form of a resource.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'form',
    'extends' => 'block._base',
    'props' => [
        'actions' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value', 'description' => 'list, delete. list false: stay on the screen after saving.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button'],
        'key' => ['type' => 'mixed', 'accepts' => ['int', 'string'], 'description' => 'Record to update. Empty: the record of the screen, or create.'],
        'subtype' => ['type' => 'string', 'enum' => ['base', 'grid']],
    ],
    'render' => ['path' => 'block', 'view' => 'block_form'],
    'js' => 'block.form',
    'save' => [],
];
