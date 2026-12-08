<?php
/**
 * 엑셀 가져오기 헤더 schema (excel_{name}_config). view-excel.md Part 2 2장 (빌더-131).
 * 그 밖의 키는 excelHeaders JSON 에 그대로 들어가므로(쓰지 않음) 모르는 키로 보지 않는다.
 */
return [
    'name' => 'schema.excel',
    'description' => 'Excel import headers (excel_{name}_config).',

    'definitions' => [
        'excel_header' => [
            'type' => 'object',
            'open' => true,
            'props' => [
                'field' => ['type' => 'field', 'required' => true],
                'label' => ['type' => 'lang'],
                'required' => ['type' => 'bool'],
            ],
        ],
    ],

    'root' => ['type' => 'list', 'items' => 'excel_header'],
];
