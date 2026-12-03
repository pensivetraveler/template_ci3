<?php
/**
 * select2 고르기 (app-page-form.js initSelect2). 그룹 리피터 안 select2 는 select2-repeater. docs/builder/components.md
 */
return [
    'name' => 'field.select2',
    'title' => 'Select (select2)',
    'description' => 'Searchable select box. select2-repeater is the variant used inside group repeaters.',
    'category' => 'choice',
    'version' => 1,
    'props' => [],
    'assets' => ['select2'],
    'variants' => [
        'select.select2' => ['class' => ['form-select', 'select2'], 'remove_class' => ['form-control']],
        'select.select2-repeater' => ['class' => ['form-select', 'select2-repeater'], 'remove_class' => ['form-control']],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
