<?php
/**
 * 검색 필터 schema (filter_{name}_config). list-filter.md 5장 (빌더-131).
 * 필터 칸은 form 칸 규칙을 그대로 따르므로 field._base props 에 filter_attributes 를 더한다.
 */
return [
    'name' => 'schema.filter',
    'description' => 'Filter config (filter_{name}_config): filters list, help block and buttons.',

    'definitions' => [
        'filter_item' => [
            'type' => 'object',
            'extends' => 'field._base',
            'props' => [
                'id' => ['type' => 'string', 'generated' => true],
                'filter_attributes' => [
                    'type' => 'object',
                    'props' => [
                        'type' => ['type' => 'string', 'enum' => ['where', 'whereIn', 'like', 'date']],
                        'subtype' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$', 'structure' => true],
                    ],
                ],
            ],
        ],
    ],

    'root' => [
        'type' => 'object',
        'props' => [
            'filters' => ['type' => 'list', 'items' => 'filter_item'],
            'help_block' => ['type' => 'object', 'ref' => 'help_block'],
            'actions' => ['type' => 'object', 'props' => ['submit' => ['type' => 'bool'], 'reset' => ['type' => 'bool']]],
            'buttons' => ['type' => 'object', 'open' => true, 'description' => 'Not read.'],
        ],
    ],
];
