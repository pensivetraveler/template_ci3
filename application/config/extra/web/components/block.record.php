<?php
/**
 * 공개 레코드 하나. 주소의 키로 찾고 서버에서 그린다(BuilderWebPublicBlockTrait). 없거나 공개하지 않은 것은 404. docs/builder/components.md 7-17
 * 한 레코드를 여러 칸에 나눠 놓으려면 같은 resource 의 블록을 여러 개 둔다
 */
return [
    'name' => 'block.record',
    'title' => 'Public record',
    'description' => 'One public row of a resource, found by the key in the address.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'static',
    'platforms' => ['web'],
    'prepare' => 'record',
    'props' => [
        'resource' => ['type' => 'string', 'ref' => 'url_name', 'required' => true, 'description' => 'Resource with a public section.'],
        'bind' => [
            'type' => 'object',
            'required' => true,
            'not_empty' => true,
            'description' => '{slot: column}. Columns of public.fields only. Escaped, except text with format html.',
            'props' => [
                'title' => ['ref' => 'public_field'],
                'text' => [
                    'type' => 'mixed', 'accepts' => ['string', 'object'], 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'structure' => true,
                    'props' => [
                        'field' => ['ref' => 'public_field', 'required' => true],
                        'format' => ['type' => 'string', 'enum' => ['html'], 'required' => true],
                    ],
                    'description' => 'Column, or {field, format: html} for rich text. The HTML is sanitized every time it is drawn.',
                ],
                'image' => ['ref' => 'public_field'],
                'alt' => ['ref' => 'public_field', 'description' => 'Without it the image is decorative.'],
            ],
        ],
        'files' => ['type' => 'string', 'pattern' => '^(?:/[A-Za-z0-9_-]+)+$', 'structure' => true, 'description' => 'Lists the files of the row (public.files). Screen that sends one, /class/method: the key and the file number are added to it.'],
        'back' => [
            'type' => 'object',
            'description' => 'Link to the list the row belongs to: link (/class/method) + the value of the column key.',
            'props' => [
                'link' => ['type' => 'string', 'pattern' => '^(?:/[A-Za-z0-9_-]+)+$', 'structure' => true, 'required' => true],
                'key' => ['ref' => 'public_field', 'required' => true],
            ],
        ],
        'level' => ['type' => 'string', 'enum' => ['h1', 'h2', 'h3'], 'default' => 'h1', 'overridable' => true, 'description' => 'Level of title. One h1 per screen.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_record'],
    'save' => [],
];
