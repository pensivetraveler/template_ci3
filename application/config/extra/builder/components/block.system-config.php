<?php
/**
 * 시스템 설정: 카테고리 탭마다 환경값(tbl_sys_cfg) 목록과 옆 폼 둘(환경값·카테고리) (BuilderSystemConfig). docs/builder/components.md 7-8
 * 리소스를 고르지 않는다 — 늘 screen 의 화면이고, 그 화면을 볼 수 있는 사람에게만 그린다. 환경값에는 비밀번호·키가 있다.
 */
return [
    'name' => 'block.system-config',
    'title' => 'System settings',
    'description' => 'System settings by category tab. System administrators add, edit and delete settings and categories.',
    'category' => 'system',
    'version' => 1,
    'kind' => 'system_config',
    'platforms' => ['admin'],
    'props' => [
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
    ],
    'screen' => ['id' => 'sys-cfg', 'resource' => 'system', 'method' => 'sysCfg', 'api' => 'sysCfg'],
    // form 환경값 폼, big 카테고리 폼
    'children' => ['form', 'big'],
    'render' => ['path' => 'block', 'view' => 'block_system_config'],
    'js' => 'block.system-config',
    'save' => [],
];
