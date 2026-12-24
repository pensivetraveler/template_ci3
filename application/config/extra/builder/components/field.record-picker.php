<?php
/**
 * 다른 화면의 목록을 모달로 띄워 레코드 하나를 고르는 칸 (BuilderModal 의 pick). docs/builder/components.md 7-4
 * 저장되는 값은 고른 행의 식별자뿐이다. 보이는 글자는 화면이 source 의 API 에서 읽고, 저장 때 API 가 picker.model 에 그 행이 있는지 다시 본다.
 */
return [
    'name' => 'field.record-picker',
    'title' => 'Record picker',
    'description' => 'Opens a list of another screen in a modal and stores the identifier of the chosen row. Base group of a form only.',
    'category' => 'choice',
    'version' => 1,
    'props' => [
        'picker' => [
            'type' => 'object',
            'required' => true,
            'props' => [
                'source' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_]*/[A-Za-z][A-Za-z0-9_]*(/[a-z0-9][a-z0-9-]*)?$', 'structure' => true, 'required' => true, 'source_ref' => true, 'description' => '{class}/{method} or {class}/{method}/{widget id} of a list screen.'],
                'model' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_]*$', 'structure' => true, 'required' => true, 'description' => 'Model of the chosen row. The API looks the stored identifier up here.'],
                'text' => ['type' => 'field', 'description' => 'Field of the row shown on the form. Default: the identifier.'],
                'where' => ['type' => 'object', 'open' => true, 'key_pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'description' => 'Fixed conditions {field: value} for the list and for the check when saving. Visible in the browser.'],
            ],
        ],
    ],
    'variants' => [
        'text.record-picker' => [],
    ],
    'render' => ['path' => 'input', 'view' => 'record_picker'],
    'js' => 'field.record-picker',
    'save' => [],
];
