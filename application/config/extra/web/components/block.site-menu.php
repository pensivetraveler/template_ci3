<?php
/** 사용자 페이지의 위 메뉴. 값은 {플랫폼}_nav_config 의 menu 에 한 번만 적고 바깥 틀이 그린다. docs/builder/components.md 7-16 */
return [
    'name' => 'block.site-menu',
    'title' => 'Site menu',
    'description' => 'Logo and links on top of every page. Links to screens the visitor cannot open are left out.',
    'category' => 'layout',
    'version' => 1,
    'kind' => 'static',
    'platforms' => ['web'],
    'prepare' => 'site_links',
    'definitions' => [
        'site_link' => [
            'type' => 'object',
            'props' => [
                'text' => ['type' => 'lang', 'required' => true],
                'url' => ['type' => 'string', 'url_ref' => 'link', 'required' => true],
                'new_tab' => ['type' => 'bool', 'default' => false],
                'access' => ['type' => 'mixed', 'accepts' => ['string', 'list'], 'enum' => ['public', 'guest', 'member'], 'items' => 'user_code', 'description' => 'Narrows who sees the link. The access of the screen itself always applies.'],
            ],
        ],
    ],
    'props' => [
        'logo' => ['type' => 'string', 'url_ref' => 'image', 'description' => 'Empty: the site name as text.'],
        'align' => ['type' => 'string', 'enum' => ['end', 'start', 'center'], 'default' => 'end', 'overridable' => true, 'description' => 'Place of the links from 992px. Below that they are behind a button.'],
        'links' => ['type' => 'list', 'items' => 'site_link'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_site_menu'],
    'save' => [],
];
