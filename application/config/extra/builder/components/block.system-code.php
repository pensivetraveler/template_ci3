<?php
/**
 * 시스템 코드: 대분류 탭과 그 코드 목록, 옆 폼 둘(코드·대분류) (BuilderSystemCode). docs/builder/components.md 7-8
 * 리소스를 고르지 않는다 — 늘 screen 의 화면이고, 그 화면을 볼 수 있는 사람에게만 그린다.
 */
return [
    'name' => 'block.system-code',
    'title' => 'System codes',
    'description' => 'System codes (tbl_sys_code) by category tab. System administrators add, edit and delete categories.',
    'category' => 'system',
    'version' => 1,
    'kind' => 'system_code',
    'platforms' => ['admin'],
    'props' => [
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
    ],
    'screen' => ['id' => 'sys-code', 'resource' => 'system', 'method' => 'sysCode', 'api' => 'sysCode'],
    // list 코드 목록(BuilderList), side 그 목록의 옆 폼, big 대분류 폼
    'children' => ['list', 'side', 'big'],
    'render' => ['path' => 'block', 'view' => 'block_system_code'],
    'js' => 'block.system-code',
    'save' => [],
];
