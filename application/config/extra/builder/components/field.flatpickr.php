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
        // 다른 flatpickr 칸과 같게 컴포넌트 기본 에셋(flatpickr)을 붙인다 (v3 734a029 에서 고침)
        'year_month.flatpickr' => ['class' => ['flatpickr flatpickr-year-month']],
    ],
    'render' => ['path' => 'input'],
    'js' => null,
    'save' => [],
];
