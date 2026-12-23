<?php
/**
 * 에디터(Quill). docs/builder/components.md
 * 칸 설정은 type textarea, subtype quill 로 쓴다. 페이지 폼에서 render.form_types 에 있는 틀이면 setFormData() 가 type 을 custom 으로 바꿔
 * custom.quill 이 그리고, 그 밖의 틀에서는 textarea.quill(일반 textarea)로 남는다. 목록 사이드 폼은 autosize 가 된다.
 * 저장 때 API(MY_Builder_API::sanitizeRichTextFields)가 HTML 을 정화한다 — save 는 그 사실의 표시일 뿐 판정에 쓰지 않는다.
 */
return [
    'name' => 'field.quill',
    'title' => 'Rich text editor (Quill)',
    'description' => 'Rich text editor for page forms. The API sanitizes the HTML on save.',
    'category' => 'text',
    'version' => 1,
    'props' => [],
    'assets' => ['quill'],
    'variants' => [
        'custom.quill' => ['class' => ['form-input_custom']],
        'textarea.quill' => [
            'class' => ['h-px-100'],
            'attributes' => ['rows' => 5],
            'form_types' => ['side' => ['attributes' => ['rows' => 3]]],
            'assets' => [],
            'render' => ['path' => 'input'],
            'js' => null,
        ],
    ],
    'render' => ['path' => 'view', 'view' => 'quill', 'form_types' => ['base', 'grid']],
    'js' => 'field.quill',
    'save' => ['sanitize' => 'rich_html'],
];
