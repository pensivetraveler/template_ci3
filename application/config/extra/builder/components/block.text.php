<?php
/**
 * 제목과 글. docs/builder/components.md 7-15
 * title 은 글자 그대로(이스케이프), html 은 그릴 때마다 sanitize_rich_html 을 거친다
 */
return [
    'name' => 'block.text',
    'title' => 'Text',
    'description' => 'A heading and rich text. The HTML is sanitized every time it is drawn.',
    'category' => 'content',
    'version' => 1,
    'kind' => 'static',
    'props' => [
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Heading as plain text.'],
        'level' => ['type' => 'string', 'enum' => ['h1', 'h2', 'h3'], 'default' => 'h2', 'overridable' => true, 'description' => 'Level of title. One h1 per screen.'],
        'html' => ['type' => 'string', 'overridable' => true, 'description' => 'Body. Only the tags and attributes of the rich text editor remain.'],
        'align' => ['type' => 'string', 'enum' => ['start', 'center', 'end'], 'default' => 'start', 'overridable' => true],
    ],
    'render' => ['path' => 'block', 'view' => 'block_text'],
    'controls' => [
        'groups' => ['content' => ['title', 'html'], 'style' => ['align', 'level']],
        'show_if' => ['level' => 'title'],
        'inputs' => ['html' => 'rich_text'],
        'sample' => ['title' => 'New heading', 'html' => '<p>Write your text here.</p>'],
    ],
    'save' => [],
];
