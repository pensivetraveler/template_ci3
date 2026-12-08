<?php
/**
 * 메뉴 항목 schema ({flag}_nav_menu, 통합형 nav). route-method-nav.md 5장, resources.md 4장 (빌더-131).
 * 기본값은 builder_nav_config.php builder_nav_menu_base — 검사만 여기서 한다.
 */
return [
    'name' => 'schema.nav',
    'description' => 'Menu tree items ({flag}_nav_menu) and the nav section of merged resource files.',

    'definitions' => [
        'nav_item' => [
            'type' => 'object',
            'props' => [
                'code' => ['type' => 'string'],
                'icon' => ['type' => 'string', 'ref' => 'css_classes'],
                'title' => ['type' => 'lang'],
                'class' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_]*$', 'structure' => true, 'route_ref' => true],
                'method' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_]*$', 'structure' => true, 'route_method_ref' => true],
                'attr' => [
                    'type' => 'object',
                    'props' => [
                        'className' => ['type' => 'list', 'items' => 'css_class'],
                        'target' => ['type' => 'string', 'enum' => ['_self', '_blank', '_parent', '_top']],
                        'href' => ['type' => 'string'],
                    ],
                ],
                'params' => ['type' => 'object', 'open' => true],
                'authParams' => ['type' => 'list', 'description' => 'Saved to DB only (not read).'],
                'subMenu' => ['type' => 'list', 'items' => 'nav_item', 'max_depth' => 2],
                'isSubMenu' => ['type' => 'bool', 'description' => 'Ignored (recomputed from subMenu).'],
                'isLogin' => ['type' => 'bool', 'description' => 'Saved to DB only (not read).'],
                'isAuth' => ['type' => 'bool'],
                'isSuper' => ['type' => 'bool'],
                'isUse' => ['type' => 'bool'],
            ],
        ],
        // 통합형 nav: 메뉴 항목 키 + 트리에 넣을 자리(parent·order)
        'merged_nav' => [
            'type' => 'object',
            'extends' => 'nav_item',
            'props' => [
                'parent' => ['type' => 'string'],
                'order' => ['type' => 'int'],
            ],
        ],
        'css_classes' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_:/. -]*$'],
    ],

    'root' => ['type' => 'list', 'items' => 'nav_item'],
];
