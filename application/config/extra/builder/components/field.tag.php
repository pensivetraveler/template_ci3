<?php
/**
 * 태그 입력 (Tagify). 목록 사이드 폼 전용. 옵션은 appPlugins.form.tagify[name]. docs/builder/components.md
 */
return [
    'name' => 'field.tag',
    'title' => 'Tags (Tagify)',
    'description' => 'Tag input for side forms.',
    'category' => 'input',
    'version' => 1,
    'props' => [],
    'assets' => ['tagify'],
    'variants' => [
        'custom.tag-base' => ['class' => ['form-input_custom', 'tagify', 'h-auto']],
    ],
    'render' => ['path' => 'view', 'view' => 'tag', 'form_types' => ['side']],
    'js' => 'field.tag',
    'save' => [],
];
