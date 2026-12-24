<?php
/** 카드 반복. 지금은 설정에 적은 항목만 그린다(공개 데이터 연결은 v5-web-pages.md W9). docs/builder/components.md 7-15 */
return [
    'name' => 'block.repeat',
    'title' => 'Repeated cards',
    'description' => 'Cards of the same shape, from the items written here.',
    'category' => 'content',
    'version' => 1,
    'kind' => 'static',
    'props' => [
        'items' => [
            'type' => 'list',
            'required' => true,
            'items' => [
                'type' => 'object',
                'props' => [
                    'title' => ['type' => 'lang', 'required' => true],
                    'text' => ['type' => 'lang', 'description' => 'Plain text. Line breaks are kept.'],
                    'image' => ['type' => 'string', 'url_ref' => 'image'],
                    'alt' => ['type' => 'lang', 'description' => 'Required with image. Empty string: decorative.'],
                    'url' => ['type' => 'string', 'url_ref' => 'link', 'description' => 'The whole card becomes the link.'],
                    'new_tab' => ['type' => 'bool', 'default' => false],
                ],
            ],
        ],
        'card' => ['type' => 'string', 'enum' => ['card', 'plain'], 'default' => 'card', 'overridable' => true, 'description' => 'plain: no background and border.'],
        'columns' => ['type' => 'int', 'enum' => [1, 2, 3, 4], 'default' => 3, 'overridable' => true, 'description' => 'Cards in a row from 992px. Up to two from 768px, one below.'],
        'level' => ['type' => 'string', 'enum' => ['h2', 'h3'], 'default' => 'h3', 'overridable' => true, 'description' => 'Heading level of the item titles.'],
        'ratio' => ['type' => 'string', 'enum' => ['1x1', '4x3', '16x9'], 'default' => '16x9', 'overridable' => true, 'description' => 'Images are cropped to this ratio.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_repeat'],
    'save' => [],
];
