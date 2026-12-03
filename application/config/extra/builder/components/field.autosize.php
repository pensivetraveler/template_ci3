<?php
/**
 * 내용에 맞춰 높이가 늘어나는 textarea (autosize). 목록 사이드 폼의 textarea 는 모두 이것으로 바뀐다(BuilderWebFormTrait::setFormData). docs/builder/components.md
 */
return [
    'name' => 'field.autosize',
    'title' => 'Textarea (autosize)',
    'description' => 'Textarea that grows with its content. Side forms turn every textarea into this.',
    'category' => 'text',
    'version' => 1,
    'props' => [],
    'assets' => [],
    'variants' => [
        'textarea.autosize' => ['class' => ['textarea-autosize'], 'attributes' => ['rows' => 2]],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
