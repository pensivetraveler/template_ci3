<?php
/**
 * 목록 표 (BuilderList). 바탕은 리소스의 category list 메서드. docs/builder/components.md 7장
 */
return [
    'name' => 'block.list',
    'title' => 'List (table)',
    'description' => 'DataTables list of a resource. The side form and modal view belong to the list.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'list',
    'extends' => 'block._base',
    'props' => [
        'actions' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value', 'description' => 'Row actions: edit, view, delete, duplicate.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button'],
        'exports' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'bool_value'],
        'fields' => ['type' => 'list', 'items' => ['type' => 'field'], 'description' => 'Columns to show, in this order: field names of the list config. Empty: all. The list API still returns the other columns - this does not hide data.'],
        'filter' => ['type' => 'string', 'widget_ref' => 'block.filter', 'description' => 'Widget id of the block.filter on the same screen.'],
        'limit' => ['type' => 'int', 'overridable' => true, 'min' => 1, 'max' => 100, 'description' => 'Rows per page. With paging false: first rows only.'],
        'paging' => ['type' => 'bool', 'overridable' => true],
        'isCheckbox' => ['type' => 'bool'],
        'isRowNumber' => ['type' => 'bool', 'overridable' => true],
        'formExist' => ['type' => 'bool', 'description' => 'Side form for add and edit.'],
        'formConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['form']],
        'formSubType' => ['type' => 'string', 'ref' => 'structure_name'],
        'formStyle' => ['type' => 'string', 'ref' => 'structure_name'],
        'viewConfig' => ['type' => 'mixed', 'accepts' => ['bool', 'string'], 'string_ref' => 'config_name', 'config_ref' => ['view', 'form'], 'description' => 'Modal view.'],
        'checkOwner' => ['type' => 'bool'],
    ],
    // 목록에 딸려 {id}-side·{id}-modal 이 되는 블록
    'children' => ['side', 'modal'],
    'render' => ['path' => 'block', 'view' => 'block_list'],
    'js' => 'block.list',
    'save' => [],
];
