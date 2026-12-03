<?php
/**
 * flatpickr 날짜·시간 고르기 (app-page-utils.js setFlatpickr 가 flatpickr-* 클래스로 건다). docs/builder/components.md
 */
return [
    'name' => 'field.flatpickr',
    'title' => 'Date / time picker (flatpickr)',
    'description' => 'Date, time or year-month input with the flatpickr picker.',
    'category' => 'input',
    'version' => 1,
    'props' => [],
    'assets' => ['flatpickr'],
    'variants' => [
        'date.flatpickr' => ['class' => ['flatpickr flatpickr-date'], 'attributes' => ['placeholder' => 'YYYY-MM-DD']],
        'time.flatpickr' => ['class' => ['flatpickr flatpickr-time']],
        // 예전 switch 대로 에셋을 붙이지 않는다(monthSelectPlugin 은 화면 쪽에서 읽음) — 출력 그대로 옮김
        'year_month.flatpickr' => ['class' => ['flatpickr flatpickr-year-month'], 'assets' => []],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
