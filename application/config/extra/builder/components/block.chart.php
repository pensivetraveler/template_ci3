<?php
/**
 * 차트 (BuilderChart, ApexCharts). 바탕은 리소스의 category list 메서드. docs/builder/components.md 7-10
 * 무엇을 어떻게 세는지는 이 settings 로만 정한다 — 집계는 그 리소스 API(widgetData)가 SQL 로 한다
 */
return [
    'name' => 'block.chart',
    'title' => 'Chart',
    'description' => 'Count, sum or average of a resource by a column or by date, aggregated on the server.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'chart',
    'extends' => 'block._base',
    'props' => [
        'type' => ['type' => 'string', 'enum' => ['line', 'bar', 'donut'], 'required' => true],
        'aggregate' => ['type' => 'string', 'enum' => ['count', 'sum', 'avg'], 'default' => 'count', 'structure' => true],
        'field' => ['type' => 'field', 'ref' => 'data_column', 'description' => 'Numeric column of the main table. sum and avg only.'],
        'group' => ['type' => 'field', 'ref' => 'data_column', 'required' => true, 'description' => 'Column of the main table to group by. With unit: a date or datetime column.'],
        'unit' => ['type' => 'string', 'enum' => ['', 'day', 'month'], 'default' => '', 'structure' => true, 'description' => 'Group a date column by day or month.'],
        'period' => ['type' => 'int', 'min' => 1, 'max' => 92, 'description' => 'With unit: last N days (30, up to 92) or months (12, up to 36), including the current one.'],
        'where' => [
            'type' => 'object', 'key_ref' => 'data_column',
            'values' => ['type' => 'mixed', 'accepts' => ['string', 'int', 'list'], 'items' => ['type' => 'mixed', 'accepts' => ['string', 'int']]],
            'description' => 'Fixed conditions, {column: value or a list of values}, on top of the rows the list shows. Same shape as where of the public section. Columns of the main table only.',
        ],
        'limit' => ['type' => 'int', 'min' => 1, 'max' => 30, 'description' => 'Without unit: largest N groups (10, donut 7 and up to 8). count and sum add the rest as Others.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_chart'],
    'js' => 'block.chart',
    'save' => [],
];
