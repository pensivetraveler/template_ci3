<?php
/**
 * 기본 textarea. docs/builder/components.md
 * 예전 get_admin_form_textarea() 는 부르는 곳이 없고 $item['sub_type'] 오타로 quill 분기가 늘 건너뛰어졌다 — 빌더-122 에서 지웠다.
 * quill 은 이 컴포넌트가 아니다: 페이지 폼의 textarea.quill 은 custom/quill 뷰로 바뀌고(BuilderWebFormTrait::setFormData), 사이드 폼은 autosize 가 된다.
 */
return [
    'name' => 'field.textarea',
    'title' => 'Textarea',
    'description' => 'Plain multi-line text. 3 rows in side forms, 5 elsewhere.',
    'category' => 'text',
    'version' => 1,
    'props' => [],
    'assets' => [],
    'variants' => [
        'textarea.base' => [
            'class' => ['h-px-100'],
            'attributes' => ['rows' => 5],
            'form_types' => ['side' => ['attributes' => ['rows' => 3]]],
        ],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
