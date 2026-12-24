<?php
/**
 * 공개 데이터 schema (public_{resource}_config, 통합형의 public 섹션). v5-web-pages.md 2-5, resources.md 9장.
 * 여기서는 키와 값의 모양만 본다. 칸 이름·검색·정렬의 규칙은 Public_reader::getSectionErrors() — 화면을 그릴 때도 같은 것으로 본다.
 */
return [
    'name' => 'schema.public',
    'description' => 'What anonymous visitors may read of a resource (public_{resource}_config). web only.',

    'definitions' => [
        'public_field' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'structure' => true],
        'public_value' => ['type' => 'mixed', 'accepts' => ['string', 'int']],
        'public_direction' => ['type' => 'string', 'enum' => ['asc', 'desc']],
    ],

    'root' => [
        'type' => 'object',
        'props' => [
            'model' => ['type' => 'string', 'pattern' => '^Model_[A-Za-z0-9_]+$', 'structure' => true, 'required' => true],
            'where' => [
                'type' => 'object', 'key_ref' => 'public_field',
                'values' => ['type' => 'mixed', 'accepts' => ['string', 'int', 'list'], 'items' => 'public_value'],
                'description' => 'Fixed conditions. A request cannot change or drop them. Deleted and unused rows are always left out.',
            ],
            'fields' => ['type' => 'list', 'items' => 'public_field', 'required' => true, 'description' => 'The only columns selected.'],
            'sort' => [
                'type' => 'object', 'key_ref' => 'public_field',
                'values' => ['type' => 'mixed', 'accepts' => ['string', 'object'], 'enum' => ['asc', 'desc'], 'key_ref' => 'public_field', 'values' => 'public_direction'],
                'description' => '{column: asc|desc} or {name: {column: asc|desc, ...}}. The first one is the default; a request picks one by name.',
            ],
            'search' => ['type' => 'list', 'items' => 'public_field'],
            'limit' => ['type' => 'int', 'min' => 1, 'max' => 100, 'default' => 20, 'description' => 'Rows per page. A screen may lower it, never raise it.'],
        ],
    ],
];
