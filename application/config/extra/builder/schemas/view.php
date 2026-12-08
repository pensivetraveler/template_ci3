<?php
/**
 * 상세 화면 항목 schema (view_{name}_config). view-excel.md Part 1 4장 (빌더-131).
 * 항목은 form 칸 키를 그대로 받는다(type 이 view 가 아니면 입력 위젯으로 그림) + help_block.
 */
return [
    'name' => 'schema.view',
    'description' => 'View items (view_{name}_config). Form field keys plus help_block.',

    'definitions' => [
        'view_item' => [
            'type' => 'object',
            'extends' => 'field._base',
            'props' => [
                'help_block' => ['type' => 'object', 'ref' => 'help_block'],
            ],
        ],
        // 제목·칸 아래 도움말 {tag, text, attr} → get_help_block(). tag 는 태그 이름이 되는 구조 값
        'help_block' => [
            'type' => 'object',
            'props' => [
                'tag' => ['type' => 'string', 'ref' => 'html_tag'],
                'text' => ['type' => 'lang'],
                'attr' => ['type' => 'object', 'ref' => 'html_attributes'],
            ],
        ],
        'html_tag' => ['type' => 'string', 'enum' => ['span', 'div', 'p', 'small', 'strong', 'em', 'b', 'i', 'label', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], 'structure' => true],
    ],

    'root' => ['type' => 'list', 'items' => 'view_item'],
];
