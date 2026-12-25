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
    'kind' => 'view',
    'extends' => 'block._base',
    'props' => [
        'actions' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value', 'description' => 'list, edit, delete.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button'],
        'key' => ['type' => 'mixed', 'accepts' => ['int', 'string'], 'description' => 'Record to show. Empty: the record of the screen.'],
        'subtype' => ['type' => 'string', 'enum' => ['base', 'grid', 'article']],
        'formConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['form']],
        'checkOwner' => ['type' => 'bool'],
        // 아래 셋은 화면 메서드의 properties 에도 적는다. 화면에 놓은 상세(widgets)는 그 값을 물려받지 않고 여기 적은 것만 쓴다
        'isComments' => ['type' => 'bool', 'default' => false, 'description' => 'Comments below the record (block.comments as {id}-comments).'],
        'commentApi' => ['type' => 'string', 'pattern' => '^([A-Za-z][A-Za-z0-9_]*)?$', 'structure' => true, 'description' => 'commentApi of block.comments.'],
        'readApi' => ['type' => 'string', 'pattern' => '^([A-Za-z][A-Za-z0-9_]*)?$', 'structure' => true, 'callable' => 'read_apis', 'default' => '', 'description' => 'API called with PUT {identifier: key} when the record is opened (view count, read mark).'],
    ],
    // 상세에 딸려 {id}-comments 가 되는 블록
    'children' => ['comments'],
    'render' => ['path' => 'block', 'view' => 'block_view'],
    'js' => 'block.view',
    'save' => [],
];
