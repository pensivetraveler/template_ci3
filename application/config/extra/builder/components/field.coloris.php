<?php
/**
 * Coloris 색 고르기. input type 을 text 로 바꿔 그린다(브라우저 기본 색 입력 대신). docs/builder/components.md
 */
return [
    'name' => 'field.coloris',
    'title' => 'Color picker (Coloris)',
    'description' => 'Color input rendered as text with the Coloris picker.',
    'category' => 'input',
    'version' => 1,
    'props' => [],
    'assets' => ['coloris'],
    'variants' => [
        'color.coloris' => ['input_type' => 'text', 'class' => ['coloris'], 'attributes' => ['data-coloris' => 1]],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
