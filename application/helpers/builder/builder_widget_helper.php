<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Public_reader.php';

/** 숫자 칸의 DB 타입 */
const WIDGET_NUMBER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double'];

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

/**
 * 블록 정의(components/block.*.php)의 kind. static 말고는 BuilderWebBlockTrait 에 그 종류를 준비하는 코드가 있다.
 * static 은 리소스 없이 settings 와 뷰만으로 그린다 — 새 블록은 정의 파일과 뷰만 더하면 된다 (docs/builder/components.md 7-13)
 */
const BLOCK_KINDS = [
    'static', 'list', 'filter', 'form', 'view', 'trigger', 'log', 'menu_list', 'comments', 'excel', 'system_config', 'system_code', 'calendar', 'chart', 'stat',
];

/** 폭 구간 이름 => Bootstrap 클래스의 가운데. base 는 768px 미만, md 는 768~991px, lg 는 992px 이상 */
const WIDGET_BREAKPOINTS = ['base' => '', 'md' => '-md', 'lg' => '-lg'];

/** 구역(sections)이 고를 수 있는 이름. 첫째가 기본이고 화면에는 builder-section-{키}-{이름} 클래스로만 나간다. schemas/route.php 의 section 과 같다 */
const SECTION_OPTIONS = [
    'width' => ['base', 'narrow', 'full'],
    'background' => ['none', 'primary', 'primary-soft', 'muted', 'dark'],
    'space' => ['base', 'none', 'sm', 'lg'],
];

/** 블록 정의를 이 플랫폼에서 쓸 수 있는지. platforms 를 적지 않으면 모두, 적었는데 모양이 틀리면 아무 데서도 못 쓴다 */
function is_block_allowed_on(array $definition, string $platform): bool
{
    if(!array_key_exists('platforms', $definition)) return true;
    return is_array($definition['platforms']) && in_array($platform, $definition['platforms'], true);
}

/**
 * 블록 정의로 그릴 수 없는 이유, 그릴 수 있으면 ''. 설정 검사기·화면·데이터 API 가 함께 쓴다.
 * 뷰 이름은 여기서 통과한 정의의 것만 쓴다 — 화면 설정(widgets)의 값은 뷰 이름이 되지 않는다
 */
function get_block_definition_error(array $definition, string $platform): string
{
    $name = $definition['name'] ?? '';
    $kind = $definition['kind'] ?? '';
    if(!in_array($kind, BLOCK_KINDS, true)) return "definition of '{$name}' needs a kind: ".implode(', ', BLOCK_KINDS);
    if(!is_block_allowed_on($definition, $platform)) return "component '{$name}' cannot be used on '{$platform}'";

    $view = $definition['render']['view'] ?? '';
    if(!is_string($view) || !preg_match('/^block_[a-z0-9_]+$/D', $view)) return "definition of '{$name}' needs render.view: block_{name}";
    $dir = defined('VIEWPATH') ? VIEWPATH : APPPATH.'views/';
    if(!is_file("{$dir}{$platform}/layout/{$view}.php") && !is_file("{$dir}builder/layout/{$view}.php")) return "view file of '{$name}' is missing: {$platform}/layout/{$view}.php";

    $prepare = $definition['prepare'] ?? '';
    if($prepare !== '' && ($kind !== 'static' || !is_string($prepare) || !preg_match('/^[a-z][a-z0-9_]*$/D', $prepare))) return "definition of '{$name}': prepare is a lower-case name and only for kind static";
    return '';
}

/** 숨길 구간(hide) → 클래스. 모양만 숨기고 HTML 은 그대로 나간다 */
function get_widget_hide_class($hide): string
{
    $classes = [];
    $isHidden = false;
    foreach (WIDGET_BREAKPOINTS as $name => $infix) {
        $hides = is_array($hide) && in_array($name, $hide, true);
        // 좁은 폭의 값이 넓은 폭으로 이어지므로 바뀌는 구간에만 적는다
        if($hides !== $isHidden) $classes[] = "d{$infix}-".($hides ? 'none' : 'block');
        $isHidden = $hides;
    }
    return implode(' ', $classes);
}

/** 블록 칸의 클래스. colspan 이 정수면 768px 부터 그 칸수(그 아래는 한 줄), {base, md, lg} 면 구간마다. 적지 않은 구간은 더 좁은 구간의 값, base 가 없으면 12 */
function get_widget_column_class(array $widget): string
{
    $colspan = $widget['colspan'] ?? 12;
    $clamp = function ($value): int {
        return min(12, max(1, (int)$value));
    };
    if(is_array($colspan)) {
        $classes = [];
        foreach (WIDGET_BREAKPOINTS as $name => $infix) {
            if(isset($colspan[$name])) $classes[] = "col{$infix}-".$clamp($colspan[$name]);
            elseif($name === 'base') $classes[] = 'col-12';
        }
        $class = implode(' ', $classes);
    }else{
        $class = 'col-md-'.$clamp($colspan);
    }
    return trim($class.' '.get_widget_hide_class($widget['hide'] ?? []));
}

/** 메서드 설정 sections → 그릴 구역 [['id' =>, 'class' =>], …]. id 가 틀렸거나 겹치면 빼고, 모르는 이름은 기본값으로 */
function get_widget_sections($sections): array
{
    $list = [];
    foreach (is_array($sections) ? $sections : [] as $section) {
        $id = is_array($section) ? ($section['id'] ?? '') : '';
        if(!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $id) || in_array($id, array_column($list, 'id'), true)) continue;

        $classes = ['builder-section'];
        foreach (SECTION_OPTIONS as $name => $options) {
            $value = $section[$name] ?? $options[0];
            $classes[] = "builder-section-{$name}-".(in_array($value, $options, true) ? $value : $options[0]);
        }
        $list[] = ['id' => $id, 'class' => trim(implode(' ', $classes).' '.get_widget_hide_class($section['hide'] ?? []))];
    }
    return $list;
}

/** 블록이 놓일 구역 id. 적지 않으면 첫 구역(구역이 없는 화면은 ''), 없는 구역을 가리키면 null */
function get_widget_section_id(array $widget, array $sections): ?string
{
    $ids = array_column($sections, 'id');
    $id = $widget['section'] ?? '';
    if($id === '') return $ids[0] ?? '';
    return in_array($id, $ids, true) ? $id : null;
}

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

    // 세는 행의 조건. 비밀 칸은 숫자가 있고 없음만으로도 값을 알 수 있다
    $where = $settings['where'] ?? [];
    $errors += Public_reader::getWhereErrors($where);
    foreach (is_array($where) ? array_keys($where) : [] as $field) {
        if(Public_reader::isClosedField((string)$field) || in_array(strtolower((string)$field), WIDGET_DATA_DENIED_FIELDS, true)) $errors["where.{$field}"] = "'{$field}' looks like personal or secret data and cannot be a condition";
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

/*
 * 정적 블록(kind static)의 뷰가 settings 를 읽는 함수. 설정은 그릴 때 schema 로 다시 보지 않으므로 이것이 마지막 검사다 (docs/builder/components.md 7-15)
 */

/** 보일 글자('lang:' 이면 번역). 이스케이프 전이다. 글자가 아니면 '' */
function get_block_text($value): string
{
    if(!is_string($value)) return '';
    return strpos($value, 'lang:') === 0 ? (string)lang(substr($value, 5)) : $value;
}

/** 정의(components/{이름}.php)의 enum 에 있는 값만. 아니면 정의의 default — 클래스·태그 이름이 되는 값에 쓴다 */
function get_block_option(string $component, string $name, array $settings)
{
    $prop = get_builder_components()[$component]['props'][$name];
    return in_array($settings[$name] ?? null, $prop['enum'], true) ? $settings[$name] : $prop['default'];
}

/**
 * 화면에 낼 수 있는 주소인지. 설정 검사기(url_ref)와 뷰가 함께 쓴다.
 *  - link: http(s), mailto, tel, '/' 로 시작하는 사이트 안 경로, '#이름'.  image: http(s) 와 사이트 안 경로
 *  - 브라우저가 지우거나 바꿔 읽는 글자(공백·제어 문자·보이지 않는 글자·역슬래시)와 HTML 엔티티가 있으면 받지 않는다
 *  - '//호스트' 와 '아이디@호스트'(앞의 이름으로 다른 사이트를 속인다)도 받지 않는다
 */
function is_block_url($url, string $kind = 'link'): bool
{
    if(!is_string($url) || preg_match('/[\p{C}\p{Z}\\\\]|&#?\w+;/u', $url) !== 0) return false;
    if(preg_match('~^(?:https?://[\p{L}\p{N}.-]+(?::\d+)?(?:[/?#].*)?|/(?!/).*)$~iuD', $url)) return true;
    return $kind === 'link' && preg_match('~^(?:mailto:[^@:/?]+@[^@:/?]+(?:\?.*)?|tel:\+?[0-9().-]+|#.+)$~iuD', $url) === 1;
}

/** href·src 에 넣을 주소(이스케이프 전). 사이트 안 경로에는 사이트 주소를 붙인다. 쓸 수 없으면 '' */
function get_block_url($url, string $kind = 'link'): string
{
    if(!is_block_url($url, $kind)) return '';
    return $url[0] === '/' ? rtrim(base_url(), '/').$url : $url;
}

/** get_block_url() 이 준 주소의 <a> 속성 */
function get_block_link_attributes(string $url, $isNewTab): string
{
    return ' href="'.html_escape($url).'"'.($isNewTab === true ? ' target="_blank" rel="noopener"' : '');
}

/*
 * 공개 데이터 블록(block.repeat 의 resource, block.record)이 레코드의 칸을 자리에 잇는 것 (docs/builder/components.md 7-17)
 */

/** bind 의 값 하나가 가리키는 칸 이름: '칸' 또는 ['field' => '칸', 'format' => 'html']. 모양이 틀리면 '' */
function get_bind_field($bind): string
{
    if(is_array($bind)) $bind = $bind['field'] ?? '';
    return is_string($bind) ? $bind : '';
}

/** bind 가 공개 칸(public 섹션의 fields)만 가리키는지 [자리 => 문제]. 맞으면 []. 설정 검사기와 화면이 함께 쓴다 */
function get_bind_errors($bind, array $fields): array
{
    if(!is_array($bind) || !count($bind)) return ['' => 'must be {slot: column}'];
    $errors = [];
    foreach ($bind as $slot => $value) {
        $field = get_bind_field($value);
        if(!in_array($field, $fields, true)) $errors[$slot] = "'{$field}' is not in the public fields of the resource";
    }
    return $errors;
}

/** 공개 행에서 bind 의 값이 가리키는 칸의 글자(이스케이프 전). 행에 없는 칸이면 '' */
function get_bind_value(array $row, $bind): string
{
    $value = $row[get_bind_field($bind)] ?? '';
    return is_scalar($value) ? (string)$value : '';
}

/** 레코드 하나를 여는 사이트 안 경로: '/class/method' + 인코딩한 키. 주소 한 마디로 보낼 수 없는 키(/ 나 \ 가 있거나 . ..)면 '' */
function get_record_path($link, string $key): string
{
    if(!is_string($link) || !preg_match('~^(?:/[A-Za-z0-9_-]+)+$~D', $link)) return '';
    return preg_match('~^\.{0,2}$|[/\\\\]~D', $key) ? '' : $link.'/'.rawurlencode($key);
}

/** 주소의 마지막 값(키)으로 그리는 블록인지: block.record, filter 를 적은 block.repeat. 이런 블록이 있는 화면은 값마다 다른 화면이고 값이 없으면 404 다 */
function is_address_key_block($widget): bool
{
    $component = is_array($widget) ? ($widget['component'] ?? '') : '';
    return $component === 'block.record' || ($component === 'block.repeat' && ($widget['settings']['filter'] ?? '') !== '');
}

/** 쪽 번호 줄에 보일 것: 처음·지금의 앞뒤·끝. 건너뛴 자리는 0 */
function get_page_numbers(int $page, int $pages): array
{
    $numbers = [];
    foreach (array_unique([1, $page - 1, $page, $page + 1, $pages]) as $number) {
        if($number < 1 || $number > $pages) continue;
        $last = count($numbers) ? end($numbers) : 0;
        // 한 쪽만 건너뛰면 점 대신 그 번호
        if($number === $last + 2) $numbers[] = $number - 1;
        elseif($number > $last + 2) $numbers[] = 0;
        $numbers[] = $number;
    }
    return $numbers;
}

/**
 * 조건(settings.where)의 값이 칸의 DB 타입과 맞는지 [위치 => 이유]. DB 는 숫자 칸을 '' 나 'abc' 와 견주면 0 으로 읽어 값이 0 인 행을 센다
 * @param array $columns $this->db->field_data() 의 값
 */
function get_widget_where_type_errors(array $where, array $columns): array
{
    $types = array_column($columns, 'type', 'name');
    $errors = [];
    foreach ($where as $field => $value) {
        if(!in_array(strtolower($types[$field] ?? ''), WIDGET_NUMBER_TYPES, true)) continue;
        foreach ((array)$value as $item) {
            if(!preg_match('/^-?\d+(?:\.\d+)?$/D', (string)$item)) $errors["where.{$field}"] = "'{$field}' is a number column - write numbers only";
        }
    }
    return $errors;
}
