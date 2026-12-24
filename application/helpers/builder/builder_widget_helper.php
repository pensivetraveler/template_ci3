<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** 데이터 API(widgetData)를 쓰는 블록과 그 settings 중 칸 이름을 적는 키 */
const WIDGET_DATA_FIELDS = [
    'block.calendar' => ['start', 'end', 'title_field', 'color'],
    'block.chart' => ['group', 'field'],
    'block.stat' => ['date', 'field'],
];

/** 달력·차트·통계 카드가 쓸 수 없는 칸. API 컨트롤러의 deniedRequestFields·hiddenResponseFields·hiddenListFields 는 요청 때 더 본다 */
const WIDGET_DATA_DENIED_FIELDS = ['password', 'user_api_key', 'api_key', 'token', 'secret', 'salt', 'active_id', 'active_email'];

/** 달력 일정의 색 이름 (fullcalendar.css 의 fc-event-{이름}) */
const WIDGET_CALENDAR_COLORS = ['primary', 'secondary', 'success', 'info', 'warning', 'danger'];

/** 날짜 단위(unit)를 적은 차트·통계 카드가 보는 최근 묶음 수 */
function get_widget_period(array $settings): int
{
    return (int)($settings['period'] ?? ($settings['unit'] === 'day' ? 30 : 12));
}

/**
 * 달력·차트·통계 카드 블록의 settings 가 맞는지 [설정 키 => 문제]. 맞으면 [].
 * 설정 검사기(Resource_checker)·화면(resolveBlock)·데이터 API(widgetData_get)가 같은 규칙을 쓴다. CI 에 기대지 않는다.
 */
function get_widget_data_errors(string $component, array $settings): array
{
    $errors = [];
    $fields = WIDGET_DATA_FIELDS[$component];
    $required = ['block.calendar' => ['start', 'title_field'], 'block.chart' => ['type', 'group']][$component] ?? [];

    foreach ($required as $name) if(($settings[$name] ?? '') === '') $errors[$name] = 'required';
    foreach ($fields as $name) {
        $value = $settings[$name] ?? '';
        if($value === '') continue;
        if(!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $value)) $errors[$name] = 'must be a column name of the resource';
        elseif(in_array(strtolower($value), WIDGET_DATA_DENIED_FIELDS, true)) $errors[$name] = "field '{$value}' cannot be shown";
    }
    // 데이터 주소의 한 마디가 되고, API 가 자기 이름과 견준다
    $api = $settings['api'] ?? '';
    if($api !== '' && (!is_string($api) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $api))) $errors['api'] = 'must be one API name';

    if($component === 'block.calendar') {
        $colors = $settings['colors'] ?? [];
        if(!is_array($colors) || array_filter($colors, function ($color) { return !in_array($color, WIDGET_CALENDAR_COLORS, true); })) {
            $errors['colors'] = 'colours must be one of: '.implode(', ', WIDGET_CALENDAR_COLORS);
        }
        return $errors;
    }

    $icon = $settings['icon'] ?? '';
    if($component === 'block.stat' && $icon !== '' && (!is_string($icon) || !preg_match('/^ri-[a-z0-9-]+$/D', $icon))) $errors['icon'] = 'must be one ri-... class';

    $type = $settings['type'] ?? '';
    $aggregate = $settings['aggregate'] ?? 'count';
    $unit = $settings['unit'] ?? '';
    if($type !== '' && !in_array($type, ['line', 'bar', 'donut'], true)) $errors['type'] = 'must be line, bar or donut';
    if(!in_array($aggregate, ['count', 'sum', 'avg'], true)) $errors['aggregate'] = 'must be count, sum or avg';
    if(!in_array($unit, ['', 'day', 'month'], true)) $errors['unit'] = 'must be day or month';
    if($errors) return $errors;

    if($aggregate !== 'count' && ($settings['field'] ?? '') === '') $errors['field'] = "required for {$aggregate}";
    if($aggregate === 'count' && ($settings['field'] ?? '') !== '') $errors['field'] = 'count does not use a field';
    if($component === 'block.stat' && $unit !== '' && ($settings['date'] ?? '') === '') $errors['date'] = 'required with unit';
    if($component === 'block.stat' && $unit === '' && ($settings['date'] ?? '') !== '') $errors['date'] = 'only with unit';
    if($type === 'line' && $unit === '') $errors['unit'] = 'line needs a date unit (day or month)';
    if($type === 'donut' && $unit !== '') $errors['unit'] = 'donut shows parts of a whole, not dates';
    if($type === 'donut' && $aggregate === 'avg') $errors['aggregate'] = 'averages are not parts of a whole';

    // 묶음 수: 날짜면 최근 period 개, 아니면 큰 것부터 limit 개
    $ranges = $unit === '' ? ['limit' => $type === 'donut' ? 8 : 30] : ['period' => $unit === 'day' ? 92 : 36];
    foreach (['limit' => 'only without unit', 'period' => 'only with unit'] as $name => $message) {
        if(!array_key_exists($name, $settings)) continue;
        if(!isset($ranges[$name])) $errors[$name] = $message;
        elseif(!is_int($settings[$name]) || $settings[$name] < 1 || $settings[$name] > $ranges[$name]) $errors[$name] = "must be 1..{$ranges[$name]}";
    }
    return $errors;
}
