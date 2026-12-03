<?php
/**
 * bootstrap-select 고르기 (app-page-form.js initSelectpicker). docs/builder/components.md
 */
return [
    'name' => 'field.selectpicker',
    'title' => 'Select (bootstrap-select)',
    'description' => 'Select box styled by bootstrap-select. Disabled in update mode when editable is false.',
    'category' => 'choice',
    'version' => 1,
    'props' => [],
    'assets' => ['selectpicker'],
    'variants' => [
        'select.selectpicker' => ['class' => ['form-select', 'w-100', 'selectpicker'], 'remove_class' => ['form-control']],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
