<?php
/**
 * 달력 (BuilderCalendar, FullCalendar). 바탕은 리소스의 category list 메서드. docs/builder/components.md 7-10
 * 보이는 기간의 레코드만 그 리소스 API 의 widgetData 로 받는다. 보기 전용이다
 */
return [
    'name' => 'block.calendar',
    'title' => 'Calendar',
    'description' => 'Records of a resource on a calendar. Read only; a click opens the record detail in a modal.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'calendar',
    'extends' => 'block._base',
    'definitions' => [
        'data_column' => ['type' => 'field', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$', 'structure' => true],
        'calendar_color' => ['type' => 'string', 'enum' => ['primary', 'secondary', 'success', 'info', 'warning', 'danger'], 'structure' => true],
    ],
    'props' => [
        'start' => ['type' => 'field', 'ref' => 'data_column', 'required' => true, 'description' => 'Date or datetime column of the main table.'],
        'end' => ['type' => 'field', 'ref' => 'data_column', 'description' => 'Last date (inclusive) or end datetime column. Empty: one-day entries.'],
        'title_field' => ['type' => 'field', 'ref' => 'data_column', 'required' => true, 'description' => 'Field of the list API shown as the entry text.'],
        'color' => ['type' => 'field', 'ref' => 'data_column', 'description' => 'Field whose value picks the colour in colors.'],
        'colors' => ['type' => 'object', 'accepts' => ['object', 'list'], 'values' => 'calendar_color', 'items' => 'calendar_color', 'default' => [], 'description' => 'Value => colour name. Other values are primary.'],
        'view' => ['type' => 'string', 'enum' => ['month', 'list'], 'default' => 'month', 'description' => 'View shown first.'],
        'viewConfig' => ['type' => 'mixed', 'accepts' => ['bool', 'string'], 'string_ref' => 'config_name', 'config_ref' => ['view', 'form'], 'description' => 'Modal detail. Empty: the detail of the list screen.'],
    ],
    // 레코드 상세 {id}-modal
    'children' => ['modal'],
    'render' => ['path' => 'block', 'view' => 'block_calendar'],
    'js' => 'block.calendar',
    'save' => [],
];
