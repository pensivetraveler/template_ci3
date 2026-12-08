<?php
/**
 * 폼 설정 schema (form_{name}_config): 칸 항목 목록. 항목 키는 칸 컴포넌트 field._base props 다 (빌더-131).
 * field.* 컴포넌트가 props 를 더하면(지금은 없음) 그 칸 type.subtype 에서만 받는다 — Resource_checker 가 variant 로 찾는다.
 */
return [
    'name' => 'schema.form',
    'description' => 'Form field items (form_{name}_config). Keys = field._base props (+ props of the field component).',

    'definitions' => [
        'form_item' => ['type' => 'object', 'extends' => 'field._base'],
    ],

    'root' => ['type' => 'list', 'items' => 'form_item'],
];
