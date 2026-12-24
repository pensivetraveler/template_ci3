<?php
/**
 * 블록 정의의 controls = 시각 빌더의 속성 패널과 블록 패널 (빌더-223, docs/builder/v6-visual-builder.md 3-7).
 * 읽는 곳: Resource_checker::checkControls 와 편집 화면(controllers/admin/PageEditor.php)뿐이다. 화면을 그릴 때는 쓰지 않는다.
 */
return [
    'name' => 'schema.controls',
    'description' => 'controls of a block definition. A block with controls can be added in the page editor.',

    'definitions' => [
        'prop_name' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$'],
        'prop_names' => ['type' => 'list', 'items' => 'prop_name'],
    ],

    'root' => [
        'type' => 'object',
        'props' => [
            'groups' => [
                'type' => 'object',
                'required' => true,
                'description' => 'Order of the inputs. advanced is folded. Props left out are added to advanced.',
                'props' => ['content' => ['ref' => 'prop_names'], 'data' => ['ref' => 'prop_names'], 'style' => ['ref' => 'prop_names'], 'advanced' => ['ref' => 'prop_names']],
            ],
            'show_if' => ['type' => 'object', 'key_ref' => 'prop_name', 'values' => 'prop_name', 'description' => '{prop: other}: shown while other has a value. A hidden value is kept.'],
            'inputs' => ['type' => 'object', 'key_ref' => 'prop_name', 'values' => ['type' => 'string', 'enum' => ['textarea', 'rich_text']], 'description' => 'Only where the type of the prop does not tell the input.'],
            'items' => [
                'type' => 'object', 'key_ref' => 'prop_name',
                'description' => '{list prop: show_if and inputs of the props of one item}.',
                'values' => ['type' => 'object', 'props' => [
                    'show_if' => ['type' => 'object', 'key_ref' => 'prop_name', 'values' => 'prop_name'],
                    'inputs' => ['type' => 'object', 'key_ref' => 'prop_name', 'values' => ['type' => 'string', 'enum' => ['textarea']]],
                ]],
            ],
            'sample' => ['type' => 'object', 'description' => 'settings of a new block. It has to be savable as it is.'],
        ],
    ],
];
