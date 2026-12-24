<?php
/**
 * 다른 화면의 블록을 모달로 띄우는 버튼 (BuilderModal). docs/builder/components.md 7-3
 * 그 화면을 열 권한이 없으면 그리지 않는다. 모달 안에 놓을 것을 여기서 새로 정의하지 않고 이미 있는 화면의 블록을 가리킨다.
 */
return [
    'name' => 'block.modal-trigger',
    'title' => 'Modal button',
    'description' => 'Button that opens a block of another screen in a modal.',
    'category' => 'action',
    'version' => 1,
    'kind' => 'trigger',
    'props' => [
        'label' => ['type' => 'lang', 'overridable' => true, 'required' => true],
        'source' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_]*/[A-Za-z][A-Za-z0-9_]*(/[a-z0-9][a-z0-9-]*)?$', 'structure' => true, 'required' => true, 'source_ref' => true, 'description' => '{class}/{method} or {class}/{method}/{widget id} of an existing screen.'],
        'mode' => ['type' => 'string', 'enum' => ['browse', 'pick', 'manage'], 'default' => 'browse', 'description' => 'For a list. browse: look only. pick: choose one row, the result is {id, text}. manage: add, edit and delete too.'],
        'layout' => ['type' => 'string', 'overridable' => true, 'enum' => ['modal', 'offcanvas'], 'default' => 'modal'],
        'text' => ['type' => 'field', 'description' => 'pick: field of the row used as text.'],
        'params' => [
            'type' => 'object',
            'props' => [
                'filter' => ['type' => 'object', 'open' => true, 'key_pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'description' => 'Fixed list conditions {field: value}. "{key}" is the record the screen has opened. Not a permission check.'],
            ],
        ],
        'reload' => ['type' => 'string', 'widget_ref' => 'block.list', 'description' => 'Widget id of a list to reload when something was changed in the modal.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_trigger'],
    'js' => 'block.modal-trigger',
    'save' => [],
];
