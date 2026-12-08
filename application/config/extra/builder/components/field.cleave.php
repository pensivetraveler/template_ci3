<?php
/**
 * Cleave.js 입력 꾸밈 (app-page-utils.js setCleave 가 cleave-* 클래스로 형식을 건다). docs/builder/components.md
 * variants: "{type}.{subtype}" => 그 칸에 더하는 것. 형식은 field._base 의 props 그대로, 마크업은 일반 경로(get_form_input_by_type).
 */
return [
    'name' => 'field.cleave',
    'title' => 'Formatted input (Cleave)',
    'description' => 'Text-like input formatted by Cleave.js: business number, phone, date and time parts, version.',
    'category' => 'input',
    'version' => 1,
    'props' => [],
    'assets' => ['cleave'],
    'variants' => [
        'text.cleave-bizno' => ['class' => ['cleave cleave-bizno'], 'attributes' => ['placeholder' => '123-45-67890']],
        // 칸 설정에 placeholder 가 없을 때만 형식 예시 1.0.0 (v3 734a029 에서 고침 — 전에는 붙은 적이 없었다)
        'text.cleave-version' => ['class' => ['cleave form-input_text-cleave-version'], 'default_attributes' => ['placeholder' => '1.0.0']],
        'tel.cleave-hp' => ['class' => ['cleave cleave-hp'], 'attributes' => ['placeholder' => '010-1234-5678']],
        'tel.cleave-fulldate' => ['class' => ['cleave cleave-fulldate'], 'attributes' => ['placeholder' => 'YYYY-MM-DD']],
        'date.cleave-year' => ['class' => ['cleave cleave-year'], 'attributes' => ['placeholder' => 'YYYY']],
        'date.cleave-month' => ['class' => ['cleave cleave-month'], 'attributes' => ['placeholder' => 'MM']],
        'date.cleave-date' => ['class' => ['cleave cleave-date'], 'attributes' => ['placeholder' => 'DD']],
        'time.cleave-time' => ['class' => ['cleave cleave-time'], 'attributes' => ['placeholder' => 'hh:mm']],
        'time.cleave-hour' => ['class' => ['cleave cleave-hour'], 'attributes' => ['placeholder' => 'hh']],
        'time.cleave-minute' => ['class' => ['cleave cleave-minute'], 'attributes' => ['placeholder' => 'mm']],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
