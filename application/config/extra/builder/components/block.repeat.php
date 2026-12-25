<?php
/**
 * 카드 반복. 설정에 적은 항목(items) 또는 공개 리소스의 행(resource) — 둘 중 하나. docs/builder/components.md 7-15·7-17
 * 행은 prepare 가 items 와 같은 모양으로 만든다 (BuilderWebPublicBlockTrait, web 만)
 */
return [
    'name' => 'block.repeat',
    'title' => 'Repeated cards',
    'description' => 'Cards of the same shape, from the items written here or from the public rows of a resource.',
    'category' => 'content',
    'version' => 1,
    'kind' => 'static',
    'prepare' => 'repeat',
    'props' => [
        'items' => [
            'type' => 'list',
            'overridable' => true,
            'description' => 'Required without resource.',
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
        'resource' => ['type' => 'string', 'ref' => 'url_name', 'description' => 'Resource with a public section. Instead of items. web only.'],
        'bind' => [
            'type' => 'object',
            'description' => 'With resource: {slot: column}. Columns of public.fields only. Shown as plain text.',
            'props' => [
                'title' => ['ref' => 'public_field', 'required' => true, 'description' => 'A row with an empty title is not drawn.'],
                'text' => ['ref' => 'public_field'],
                'image' => ['ref' => 'public_field'],
                'alt' => ['ref' => 'public_field', 'description' => 'Without it the image is decorative.'],
                'key' => ['ref' => 'public_field', 'description' => 'Identifier. Required with link.'],
            ],
        ],
        'link' => ['type' => 'string', 'pattern' => '^(?:/[A-Za-z0-9_-]+)+$', 'structure' => true, 'description' => 'With resource: screen of one record, /class/method. The key is added to it.'],
        'filter' => ['ref' => 'public_field', 'description' => 'With resource: only rows whose column has the value in the address (/board/3). Columns of public.fields only. A wrong value is 404.'],
        'limit' => ['type' => 'int', 'min' => 1, 'max' => 100, 'description' => 'With resource: rows per page. Never more than public.limit.'],
        'paging' => ['type' => 'bool', 'default' => false, 'description' => 'With resource: page links, and a search form when public.search is set. One list of a screen.'],
        'card' => ['type' => 'string', 'enum' => ['card', 'plain'], 'default' => 'card', 'overridable' => true, 'description' => 'plain: no background and border.'],
        'columns' => ['type' => 'int', 'enum' => [1, 2, 3, 4], 'default' => 3, 'overridable' => true, 'description' => 'Cards in a row from 992px. Up to two from 768px, one below.'],
        'level' => ['type' => 'string', 'enum' => ['h2', 'h3'], 'default' => 'h3', 'overridable' => true, 'description' => 'Heading level of the item titles.'],
        'ratio' => ['type' => 'string', 'enum' => ['1x1', '4x3', '16x9'], 'default' => '16x9', 'overridable' => true, 'description' => 'Images are cropped to this ratio.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_repeat'],
    'controls' => [
        'groups' => [
            'content' => ['items'],
            'data' => ['resource', 'bind', 'link', 'filter', 'limit', 'paging'],
            'style' => ['columns', 'card', 'ratio'],
            'advanced' => ['level'],
        ],
        'show_if' => ['bind' => 'resource', 'link' => 'resource', 'filter' => 'resource', 'limit' => 'resource', 'paging' => 'resource'],
        'items' => ['items' => ['show_if' => ['alt' => 'image', 'new_tab' => 'url'], 'inputs' => ['text' => 'textarea']]],
        'sample' => ['columns' => 3, 'items' => [
            ['title' => 'Item title', 'text' => 'Describe the item.'],
            ['title' => 'Item title', 'text' => 'Describe the item.'],
            ['title' => 'Item title', 'text' => 'Describe the item.'],
        ]],
    ],
    'save' => [],
];
