<?php
/**
 * 메뉴 관리: 메뉴 트리(수정·순서·캐시 비교)와 옆 폼 (BuilderMenuList). docs/builder/components.md 7-6
 * 리소스를 고르지 않는다 — 늘 screen 의 화면이고, 그 화면을 볼 수 있는 사람에게만 그린다.
 */
return [
    'name' => 'block.menu-list',
    'title' => 'Menu editor',
    'description' => 'Tree of the menus saved in the database: add, edit, order, cache and compare with the nav config.',
    'category' => 'system',
    'version' => 1,
    'kind' => 'menu_list',
    'platforms' => ['admin'],
    'props' => [
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
    ],
    'screen' => ['id' => 'menu-list', 'resource' => 'system', 'method' => 'menuList', 'api' => 'menuList'],
    'children' => ['form'],
    'render' => ['path' => 'block', 'view' => 'block_menu_list'],
    'js' => 'block.menu-list',
    'save' => [],
];
