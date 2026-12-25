<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/builder/builder_widget_helper.php';

/**
 * 달력·차트·통계 카드 블록의 데이터 (MY_Builder_API, docs/builder/components.md 7-10·7-11)
 *
 *   GET {api}/widgetData?source={class}/{method}/{widget id}[&start=Y-m-d&end=Y-m-d]
 *   → data[0] = 달력 {events, truncated} · 차트 {points, others, truncated} · 통계 카드 {value}
 *
 * - 요청이 고르는 것은 서버 설정(route_config 의 widgets)에 있는 블록과 달력의 기간뿐이다. 칸·집계 방식·조건·행 수는 그 블록의 settings 에서만 읽는다
 * - 행은 목록 API 와 같은 조건으로 고른다: 데이터 범위 → beforeList → 데이터 범위, 삭제·미사용 행 제외는 모델 where()
 * - 권한은 그 리소스 메뉴의 read (permissionEndpointModes). 목록 GET 과 달리 메뉴 표시만으로는 안 된다
 * - 메뉴 권한이 없는 플랫폼(/api/*)에서는 api_method_config 로 연 다음에도 블록이 놓인 화면과 블록 리소스 화면의 access 를 본다
 */
trait BuilderApiWidgetTrait
{
    /** 달력 한 번에 보내는 일정 수와 물을 수 있는 날 수 */
    protected int $calendarLimit = 500;
    protected int $calendarMaxDays = 62;

    /**
     * list·executeList·afterList 를 다시 만든 엔티티는 목록의 행이 모델 조회와 다를 수 있어 달력·차트·통계 카드를 내주지 않는다.
     * 같은 행을 준다고 확인한 엔티티만 true 로 연다
     */
    protected bool $allowWidgetData = false;

    /** 날짜 칸·숫자 칸으로 쓸 수 있는 DB 타입 */
    protected array $widgetDateTypes = ['date', 'datetime', 'timestamp'];
    protected array $widgetNumberTypes = WIDGET_NUMBER_TYPES;

    public function widgetData_get()
    {
        $query = $this->input->get() ?: [];
        // jQuery 의 캐시 방지 값(_)만 더 받는다. 목록 조건(filters·format·limit·_mode …)이 섞이면 조용히 무시하지 않고 거절한다
        $unknown = array_diff(array_keys($query), ['source', 'start', 'end', '_']);
        if(count($unknown)) $this->denyWidgetData('unknown parameter', (string)reset($unknown));

        [$component, $settings] = $this->getDataWidget($query['source'] ?? '');
        switch ($component) {
            case 'block.calendar' :
                $result = $this->getCalendarData($settings, $query['start'] ?? null, $query['end'] ?? null);
                break;
            case 'block.stat' :
                $result = $this->getStatData($settings);
                break;
            default :
                $result = $this->getChartData($settings);
        }

        // 차트·통계 카드는 화면을 열 때마다 저절로 불리고 레코드를 보이지 않는다 → 목록처럼 레코드가 나가는 달력만 남긴다
        if($component === 'block.calendar') $this->loggingUserlog();
        $this->response(['code' => DATA_RETRIEVED, 'data' => $result]);
    }

    /** 서버 설정에서 찾은 블록 [컴포넌트, settings]. 없거나 이 API 의 리소스가 아니면 404 (무엇이 틀렸는지는 알리지 않는다) */
    protected function getDataWidget($source): array
    {
        $widget = null;
        if(is_string($source) && preg_match('#^([A-Za-z][A-Za-z0-9_]*)/([A-Za-z][A-Za-z0-9_]*)/([a-z0-9][a-z0-9-]*)$#D', $source, $m)) {
            $widgets = $this->resourceLoader->routeEntry($m[1])['methods'][$m[2]]['widgets'] ?? [];
            foreach (is_array($widgets) ? $widgets : [] as $item) {
                if(is_array($item) && ($item['id'] ?? '') === $m[3]) { $widget = $item; break; }
            }
        }

        $component = $widget['component'] ?? '';
        $settings = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];
        $api = ($settings['api'] ?? '') ?: (($settings['resource'] ?? '') ?: ($m[1] ?? ''));
        if(!is_string($component) || !isset(WIDGET_DATA_FIELDS[$component]) || get_block_definition_error(get_builder_components()[$component] ?? [], PLATFORM_NAME) !== '' || !is_string($api) || strcasecmp($api, $this->router->class) !== 0
            || $this->isDisabledEndpoint('index', 'get') || !property_exists($this, 'Model') || !$this->Model) {
            $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
        }

        if(!in_array($this->flag, $this->permissionFlags, true) && !$this->canOpenWidgetScreens($m[1], $m[2], $settings)) {
            $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
        }

        $errors = get_widget_data_errors($component, $settings);
        if(count($errors)) $this->denyWidgetData(reset($errors), (string)key($errors), $source);

        if(!$this->allowWidgetData) {
            foreach (['list', 'executeList', 'afterList'] as $name) {
                if((new ReflectionMethod($this, $name))->getDeclaringClass()->getName() !== 'MY_Builder_API') $this->denyWidgetData("the API overrides {$name}()", 'resource', $source);
            }
        }
        return [$component, $settings];
    }

    /** 블록이 놓인 화면과 블록 리소스의 목록 화면을 이 회원이 열 수 있는지. 화면이 블록을 그리는 기준(findBlockMethod·getResourceAuth)과 같다 */
    protected function canOpenWidgetScreens(string $class, string $method, array $settings): bool
    {
        $grade = $this->getMemberGrade();
        if(!is_route_access_allowed(get_route_access($this->resourceLoader->routeEntry($class), $method), $grade)) return false;

        $resource = ($settings['resource'] ?? '') ?: $class;
        $route = is_string($resource) ? $this->resourceLoader->routeEntry($resource) : [];
        if(empty($route['methods']) || !is_array($route['methods'])) return false;
        // 화면은 기본값(route_*_base_config 의 baseMethod 등)을 채운 뒤 고른다 (getBlockRoute)
        $route = $this->fillRouteConfigProperties($resource, $route);
        $isOwn = is_string($resource) && $this->resourceLoader->routeKey($resource) === $this->resourceLoader->routeKey($class);
        $names = !empty($settings['method']) ? [$settings['method']]
            : array_merge($isOwn ? [$method] : [], [$route['properties']['baseMethod']], array_keys($route['methods']));
        foreach ($names as $name) {
            $config = $route['methods'][$name] ?? [];
            if(($config['category'] ?? '') !== 'list' || ($config['type'] ?? 'table') !== 'table') continue;
            // 권한은 화면(web/Common::canOpen)처럼 채우기 전의 설정으로 본다
            return is_route_access_allowed(get_route_access($this->resourceLoader->routeEntry($resource), (string)$name), $grade);
        }
        return false;
    }

    protected function denyWidgetData(string $message, string $param, string $source = ''): void
    {
        if($source !== '') log_message('error', "widgetData '{$source}' : {$param} - {$message}");
        // param 을 배열로 주면 msg 는 errors 에만 남고 카드에는 기본 안내가 나온다 (responseError)
        $this->responseError(['location' => __METHOD__, 'param' => ['setting' => $param], 'msg' => $message], [], RestController::HTTP_BAD_REQUEST);
    }

    /** 목록과 같은 행 조건 */
    protected function getWidgetConditions(): array
    {
        return $this->applyDataScope($this->beforeList($this->applyDataScope([])));
    }

    /** 메인 표의 칸이고 응답에 나갈 수 있으며 종류($types: DB 타입 앞부분)가 맞는지 */
    protected function checkWidgetColumn(string $param, string $field, array $types = []): void
    {
        $this->checkWidgetField($param, $field);
        if(!in_array($field, $this->Model->getRequestColumnList(), true) || !in_array($field, $this->getAllowedRequestFields(), true)) {
            $this->denyWidgetData("'{$field}' is not a column of this resource", $param, (string)$this->input->get('source'));
        }
        if(!count($types)) return;
        $type = array_column($this->db->field_data($this->Model->table), 'type', 'name')[$field] ?? '';
        if(!in_array(strtolower($type), $types, true)) $this->denyWidgetData("'{$field}' has type {$type}", $param, (string)$this->input->get('source'));
    }

    /** 차트·통계 카드가 세는 행의 조건(settings.where). 칸은 그 리소스 표의 것만. 목록의 조건(getWidgetConditions)에 섞지 않고 그 행을 거르기만 한다(getAggregateList) */
    protected function getWidgetWhere(array $settings): array
    {
        $where = $settings['where'] ?? [];
        foreach (array_keys($where) as $field) $this->checkWidgetColumn("where.{$field}", (string)$field);
        if(count($where)) foreach (get_widget_where_type_errors($where, $this->db->field_data($this->Model->table)) as $param => $message) {
            $this->denyWidgetData($message, $param, (string)$this->input->get('source'));
        }
        return $where;
    }

    /** 목록 응답에서 빼는 칸·비밀번호 칸은 쓸 수 없다 */
    protected function checkWidgetField(string $param, string $field): void
    {
        $passwords = array_column(array_filter($this->formConfig ?: [], function ($item) { return ($item['type'] ?? '') === 'password'; }), 'field');
        if(in_array($field, array_merge($this->deniedRequestFields, $this->hiddenResponseFields, $this->hiddenListFields, $passwords), true)) {
            $this->denyWidgetData("'{$field}' cannot be shown", $param, (string)$this->input->get('source'));
        }
    }

    /* --------------------------------------------------------------- */
    /* 달력                                                              */
    /* --------------------------------------------------------------- */

    protected function getCalendarData(array $settings, $from, $to): array
    {
        $from = $this->parseWidgetDate($from, 'start');
        $to = $this->parseWidgetDate($to, 'end');
        $days = (int)$from->diff($to)->format('%r%a');
        if($days < 1 || $days > $this->calendarMaxDays) $this->denyWidgetData("the period must be 1..{$this->calendarMaxDays} days", 'end');

        $end = $settings['end'] ?? '';
        $color = $settings['color'] ?? '';
        foreach (array_filter(['start' => $settings['start'], 'end' => $end]) as $param => $field) $this->checkWidgetColumn($param, $field, $this->widgetDateTypes);
        foreach (array_filter(['title_field' => $settings['title_field'], 'color' => $color]) as $param => $field) $this->checkWidgetField($param, $field);

        $keys = $this->Model->identifier ? [$this->Model->identifier] : $this->Model->primaryKeyList;
        $data = array_merge($this->getWidgetConditions(), [
            'period' => ['start' => $settings['start'], 'end' => $end, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'orderBy' => [$settings['start'] => 'ASC'] + array_fill_keys($keys, 'ASC'),
            // 하나 더 읽어 넘치는지 본다
            'limit' => ['limit' => $this->calendarLimit + 1, 'offset' => 0],
        ]);
        // 제목·색은 목록과 같은 가공(transformList)을 거친 값이다
        $list = $this->afterList($this->executeList($data), false)['list'];

        $events = [];
        foreach (array_slice($list, 0, $this->calendarLimit) as $row) {
            $row = (array)$row;
            $time = $this->getCalendarTime((string)($row['period_start'] ?? ''), (string)($row['period_end'] ?? ''));
            if($time === null) continue;
            $key = array_intersect_key($row, array_flip($keys));
            $title = $row[$settings['title_field']] ?? '';
            $value = $color === '' ? '' : ($row[$color] ?? '');
            $events[] = [
                'key' => count($keys) === 1 ? reset($key) : $key,
                'title' => is_scalar($title) ? mb_substr((string)$title, 0, 200) : '',
                'color' => (is_scalar($value) ? ($settings['colors'][(string)$value] ?? null) : null) ?? 'primary',
            ] + $time;
        }
        return ['events' => $events, 'truncated' => count($list) > $this->calendarLimit];
    }

    protected function parseWidgetDate($value, string $param): DateTime
    {
        $date = is_string($value) ? DateTime::createFromFormat('!Y-m-d', $value) : false;
        if(!$date || $date->format('Y-m-d') !== $value) $this->denyWidgetData('must be a date (Y-m-d)', $param);
        return $date;
    }

    /**
     * {start, end, allDay}. 화면(FullCalendar)의 end 는 그 시각 앞까지다 → 날짜 칸의 종료일은 그날을 포함하도록 하루 더한다.
     * 종료가 비었거나 시작보다 앞이면 시작만. 날짜로 읽을 수 없으면 null
     */
    protected function getCalendarTime(string $start, string $end): ?array
    {
        $pattern = '/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}:\d{2}))?$/D';
        if(!preg_match($pattern, $start, $s) || strpos($start, '0000') === 0) return null;
        $allDay = !isset($s[2]);
        $time = ['start' => $allDay ? $s[1] : "{$s[1]}T{$s[2]}", 'end' => null, 'allDay' => $allDay];

        if(!preg_match($pattern, $end, $e) || $e[1] < $s[1]) return $time;
        if($allDay || !isset($e[2])) {
            $next = (new DateTime($e[1]))->modify('+1 day')->format('Y-m-d');
            $time['end'] = $allDay ? $next : "{$next}T00:00:00";
        }elseif($end > $start) {
            $time['end'] = "{$e[1]}T{$e[2]}";
        }
        return $time;
    }

    /* --------------------------------------------------------------- */
    /* 차트                                                              */
    /* --------------------------------------------------------------- */

    protected function getChartData(array $settings): array
    {
        $aggregate = $settings['aggregate'] ?? 'count';
        $unit = $settings['unit'] ?? '';
        $field = $settings['field'] ?? '';
        $this->checkWidgetColumn('group', $settings['group'], $unit === '' ? [] : $this->widgetDateTypes);
        if($field !== '') $this->checkWidgetColumn('field', $field, $this->widgetNumberTypes);

        $spec = ['aggregate' => $aggregate, 'field' => $field, 'group' => $settings['group'], 'unit' => $unit, 'limit' => 0, 'where' => $this->getWidgetWhere($settings)];
        $data = $this->getWidgetConditions();
        $number = function ($value) use ($aggregate) {
            return $this->toWidgetNumber($aggregate, $value);
        };

        if($unit !== '') {
            $labels = $this->getChartDates($unit, get_widget_period($settings));
            $data['period'] = ['start' => $settings['group'], 'end' => '', 'from' => $labels['from'], 'to' => $labels['to']];
            $values = array_column($this->Model->getAggregateList($spec, $data), 'agg_result', 'agg_name');
            // 행이 없는 날도 자리를 둔다. 평균은 0 이 아니라 값 없음
            return ['points' => array_map(function ($label) use ($values, $number, $aggregate) {
                return ['label' => $label, 'value' => isset($values[$label]) ? $number($values[$label]) : ($aggregate === 'avg' ? null : 0)];
            }, $labels['list']), 'others' => null, 'truncated' => false];
        }

        $limit = (int)($settings['limit'] ?? ($settings['type'] === 'donut' ? 7 : 10));
        $rows = $this->Model->getAggregateList(['limit' => $limit + 1] + $spec, $data);
        $truncated = count($rows) > $limit;
        $names = $this->getChartLabels($settings['group']);
        $points = array_map(function ($row) use ($names, $number) {
            $name = (string)$row->agg_name;
            return ['label' => $name === '' ? (string)lang('Unregistered') : (string)($names[$name] ?? $name), 'value' => $number($row->agg_result)];
        }, array_slice($rows, 0, $limit));

        $others = null;
        if($truncated && $aggregate !== 'avg') {
            $total = $this->Model->getAggregateList(['group' => ''] + $spec, $data)[0]->agg_result ?? 0;
            $others = $number($total - array_sum(array_column($points, 'value')));
        }
        return ['points' => $points, 'others' => $others, 'truncated' => $truncated];
    }

    protected function toWidgetNumber(string $aggregate, $value)
    {
        if($value === null) return null;
        return $aggregate === 'count' ? (int)$value : (float)$value;
    }

    /* --------------------------------------------------------------- */
    /* 통계 카드                                                         */
    /* --------------------------------------------------------------- */

    /** {value}. 행이 없으면 건수·합계는 0, 평균은 null(값 없음) */
    protected function getStatData(array $settings): array
    {
        $aggregate = $settings['aggregate'] ?? 'count';
        $unit = $settings['unit'] ?? '';
        $field = $settings['field'] ?? '';
        if($field !== '') $this->checkWidgetColumn('field', $field, $this->widgetNumberTypes);

        $data = $this->getWidgetConditions();
        if($unit !== '') {
            $this->checkWidgetColumn('date', $settings['date'], $this->widgetDateTypes);
            $dates = $this->getChartDates($unit, get_widget_period($settings));
            $data['period'] = ['start' => $settings['date'], 'end' => '', 'from' => $dates['from'], 'to' => $dates['to']];
        }
        $rows = $this->Model->getAggregateList(['aggregate' => $aggregate, 'field' => $field, 'group' => '', 'unit' => '', 'limit' => 0, 'where' => $this->getWidgetWhere($settings)], $data);
        return ['value' => $this->toWidgetNumber($aggregate, $rows[0]->agg_result ?? ($aggregate === 'avg' ? null : 0))];
    }

    /** 오늘이 든 묶음까지 최근 $count 개 [list 이름들, from, to(그 앞까지)] */
    protected function getChartDates(string $unit, int $count): array
    {
        $format = $unit === 'day' ? 'Y-m-d' : 'Y-m';
        $date = new DateTime($unit === 'day' ? 'today' : 'first day of this month 00:00:00');
        $to = (clone $date)->modify("+1 {$unit}")->format('Y-m-d');
        $date->modify('-'.($count - 1)." {$unit}");
        $from = $date->format('Y-m-d');
        $list = [];
        for($i = 0; $i < $count; $i++, $date->modify("+1 {$unit}")) $list[] = $date->format($format);
        return ['list' => $list, 'from' => $from, 'to' => $to];
    }

    /** 값 → 보이는 이름: 목록과 같이 form·list 설정의 선택지 */
    protected function getChartLabels(string $field): array
    {
        foreach (array_merge($this->listConfig ?: [], $this->formConfig ?: []) as $item) {
            $attributes = $item['option_attributes'] ?? [];
            if(($item['field'] ?? '') !== $field || empty($attributes) || in_array($attributes['option_type'] ?? '', ['api', 'script'], true)) continue;
            return $this->getCachedOptions($attributes['option_field'] ?? $field, $attributes);
        }
        return [];
    }
}
