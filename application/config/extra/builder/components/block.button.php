<?php
/** 링크 버튼. 색은 스타일 토큰을 따른다. docs/builder/components.md 7-15 */
return [
    'name' => 'block.button',
    'title' => 'Link button',
    'description' => 'A link that looks like a button.',
    'category' => 'action',
    'version' => 1,
    'kind' => 'static',
    'props' => [
        'text' => ['type' => 'lang', 'required' => true, 'overridable' => true],
        'url' => ['type' => 'string', 'url_ref' => 'link', 'required' => true, 'overridable' => true, 'description' => 'http(s), mailto:, tel:, a path of this site starting with /, or #id.'],
        'style' => ['type' => 'string', 'enum' => ['primary', 'outline-primary', 'label-primary'], 'default' => 'primary', 'overridable' => true, 'description' => 'Filled, outlined or soft. All follow the primary token.'],
        'align' => ['type' => 'string', 'enum' => ['start', 'center', 'end'], 'default' => 'start', 'overridable' => true],
        'new_tab' => ['type' => 'bool', 'default' => false, 'overridable' => true],
    ],
    'render' => ['path' => 'block', 'view' => 'block_button'],
    'controls' => [
        'groups' => ['content' => ['text', 'url', 'new_tab'], 'style' => ['style', 'align']],
        'sample' => ['text' => 'Button', 'url' => '/'],
    ],
    'save' => [],
];
