<?php
/** 사용자 페이지의 바닥글. 값은 {플랫폼}_nav_config 의 footer 에 한 번만 적고 바깥 틀이 그린다. docs/builder/components.md 7-16 */
return [
    'name' => 'block.footer',
    'title' => 'Footer',
    'description' => 'Text and links at the bottom of every page.',
    'category' => 'layout',
    'version' => 1,
    'kind' => 'static',
    'platforms' => ['web'],
    'prepare' => 'site_links',
    'props' => [
        'html' => ['type' => 'string', 'overridable' => true, 'description' => 'Sanitized every time it is drawn, like block.text.'],
        'links' => ['type' => 'list', 'items' => 'site_link'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_footer'],
    'save' => [],
];
