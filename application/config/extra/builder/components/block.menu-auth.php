<?php
/**
 * 메뉴 권한: 등급을 고르는 검색 폼과 메뉴별 권한 체크 목록 (BuilderList). docs/builder/components.md 7-6
 * 리소스를 고르지 않는다 — 늘 screen 의 화면이고, 그 화면을 볼 수 있는 사람에게만 그린다.
 */
return [
    'name' => 'block.menu-auth',
    'title' => 'Menu permissions',
    'description' => 'Menu permissions of a user grade: grade filter and a checkbox list of the menus.',
    'category' => 'system',
    'version' => 1,
    'kind' => 'list',
    'platforms' => ['admin'],
    'props' => [
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
        'buttons' => ['type' => 'object', 'accepts' => ['object', 'bool'], 'key_ref' => 'url_name', 'values' => 'method_button', 'description' => 'fillDefault, resetDB. false hides a button of the screen.'],
    ],
    // params: 처음 조회할 등급
    'screen' => ['id' => 'list-table', 'resource' => 'system', 'method' => 'menuAuth', 'api' => 'menuAuth', 'params' => ['grade_cd' => 'USR001']],
    'children' => ['filter'],
    'render' => ['path' => 'block', 'view' => 'block_list'],
    'js' => 'block.menu-auth',
    'save' => [],
];
