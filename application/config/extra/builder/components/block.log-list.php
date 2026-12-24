<?php
/**
 * 로그 목록 (BuilderLogList). 바탕은 리소스의 category list · type log 메서드. docs/builder/components.md 7-5
 * 무엇을 읽을지는 resource·method(그 화면의 메뉴 권한과 API)로만 정한다 — API 주소·파일 이름을 적는 자리는 두지 않는다.
 */
return [
    'name' => 'block.log-list',
    'title' => 'Log list',
    'description' => 'Log entries of a log screen (list method of type log) with its search form, paging and auto refresh.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'log',
    'platforms' => ['admin'],
    'children' => ['filter'],
    'definitions' => [
        // 항목 템플릿의 {필드} 자리가 된다
        'log_field' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_]+$', 'structure' => true],
    ],
    'props' => [
        'resource' => ['type' => 'string', 'ref' => 'url_name', 'route_ref' => true, 'description' => 'route_config class of the log screen. Empty: the resource of the screen. Checked against the menu permission of that log screen.'],
        'method' => ['type' => 'string', 'ref' => 'url_name', 'description' => 'Which log: a list method of type log. Its API is {class}/{method}. Empty: first log method.'],
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
        'filterConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['filter'], 'description' => 'Search form config name. Empty: filter_{class}_{method}_config.'],
        'display' => ['type' => 'string', 'overridable' => true, 'enum' => ['list', 'timeline'], 'default' => 'list'],
        'badge' => ['type' => 'string', 'ref' => 'log_field', 'default' => 'level', 'description' => 'Field shown as the coloured badge. message and time are always shown.'],
        'details' => ['type' => 'list', 'items' => 'log_field', 'default' => [], 'description' => 'Fields of the detail row, shown unless the entry has display d-none.'],
        'limit' => ['type' => 'int', 'overridable' => true, 'enum' => [10, 25, 50, 100], 'default' => 10, 'description' => 'Entries per page.'],
        'interval' => ['type' => 'int', 'overridable' => true, 'min' => 1000, 'max' => 3600000, 'default' => 5000, 'description' => 'Auto refresh (Play) interval in milliseconds.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_log'],
    'js' => 'block.log-list',
    'save' => [],
];
