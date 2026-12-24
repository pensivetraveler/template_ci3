<?php
/**
 * 블록 컴포넌트 공통 props = widgets 항목의 settings (빌더-158, docs/builder/components.md 7장).
 * 블록마다 더하는 것은 block.{이름}.php 에 적는다. 값은 JSON 으로 옮길 수 있는 것만.
 * 적지 않은 값은 바탕이 되는 화면 메서드의 설정(actions·buttons·properties)을 그대로 쓴다.
 */
return [
    'name' => 'block._base',
    'title' => 'Block (common props)',
    'description' => 'Settings every block component accepts.',
    'category' => 'base',
    'version' => 1,
    'props' => [
        'resource' => ['type' => 'string', 'ref' => 'url_name', 'route_ref' => true, 'description' => 'route_config class. Empty: the resource of the screen. Another resource is checked against its own menu permission.'],
        'method' => ['type' => 'string', 'ref' => 'url_name', 'description' => 'Method of the resource whose config is the base. Empty: first matching method.'],
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
        'config' => ['type' => 'string', 'ref' => 'config_name', 'description' => 'Entity config name used before {class} (resourceConfig).'],
        'api' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_/]*$', 'structure' => true, 'description' => 'API path when it differs from the class name.'],
    ],
    'definitions' => [
        // 스타일 토큰 이름 (components.md 7-14). 색이 아닌 묶음은 쓰는 prop 이 token_ref 를 font·space·radius 로 바꾼다. 색 코드·길이는 받지 않는다
        'token' => ['type' => 'string', 'token_ref' => 'color'],
    ],
    'save' => [],
];
