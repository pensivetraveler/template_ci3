<?php
/**
 * 통계 숫자 카드 (BuilderStat). 바탕은 리소스의 category list 메서드. docs/builder/components.md 7-11
 * 무엇을 세는지는 이 settings 로만 정한다 — 집계는 그 리소스 API(widgetData)가 목록과 같은 행으로 한다
 */
return [
    'name' => 'block.stat',
    'title' => 'Statistic card',
    'description' => 'One number of a resource: count, sum or average, optionally of the last days or months. Links to the list screen when the user may open it.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'stat',
    'extends' => 'block._base',
    'props' => [
        'aggregate' => ['type' => 'string', 'enum' => ['count', 'sum', 'avg'], 'default' => 'count', 'structure' => true],
        'field' => ['type' => 'field', 'ref' => 'data_column', 'description' => 'Numeric column of the main table. sum and avg only.'],
        'date' => ['type' => 'field', 'ref' => 'data_column', 'description' => 'Date or datetime column of the main table. With unit only.'],
        'unit' => ['type' => 'string', 'enum' => ['', 'day', 'month'], 'default' => '', 'structure' => true, 'description' => 'Count only the last days or months. Empty: all rows.'],
        'period' => ['type' => 'int', 'min' => 1, 'max' => 92, 'description' => 'With unit: last N days (30, up to 92) or months (12, up to 36), including the current one.'],
        'where' => [
            'type' => 'object', 'key_ref' => 'data_column',
            'values' => ['type' => 'mixed', 'accepts' => ['string', 'int', 'list'], 'items' => ['type' => 'mixed', 'accepts' => ['string', 'int']]],
            'description' => 'Fixed conditions, {column: value or a list of values}, on top of the rows the list shows. Same shape as where of the public section. Columns of the main table only.',
        ],
        'icon' => ['type' => 'string', 'pattern' => '^ri-[a-z0-9-]+$', 'description' => 'Remix icon class, for example ri-article-line.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_stat'],
    'js' => 'block.stat',
    'save' => [],
];
