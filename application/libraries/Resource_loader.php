<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 파일 설정 위에 덮을 값을 돌려주는 공급자 ("파일 원본 + DB 덮어쓰기", 빌더-180, docs/builder/resources.md 8장).
 * 사용자 페이지의 게시한 값은 Page_publish 가 그 화면 하나의 것만 준다. 플랫폼 전체는 BuilderCommonTrait::resourceOverrideProvider() 가 자리다.
 */
interface Resource_override_provider
{
    /**
     * 이 플랫폼에서 덮을 것: [클래스 => [메서드 => [widget id => [settings 키 => 값]]]]. 없으면 [].
     * applyOverrides() 마다 한 번 부른다. 값은 믿지 않고 로더가 검사한다.
     */
    public function overrides(string $flag): array;
}

/**
 * 빌더 리소스(엔티티) 설정을 찾는 곳.
 *
 * WEB(MY_Builder_WEB)과 API(MY_Builder_API)가 엔티티별 설정을 찾을 때 모두 이 클래스를 거친다.
 * - route 설정  : route_config[{class}]
 * - 엔티티 설정 : {kind}_{name}_config (kind = form | list | filter | view | excel | tabs | public)
 *
 * 지금은 분할형(종류별 파일: admin_form_config.php 등)만 읽는다.
 * 엔티티당 파일 하나인 통합형은 이 클래스에 추가해서, WEB·API 코드는 바꾸지 않고 지원할 예정이다.
 * 설정 이름 규칙은 builder_config_name() (클래스·메서드명을 snake 형태로).
 *
 * 로드: BuilderCommonTrait::loadConfigs() 가 $this->resourceLoader 로 올린다.
 */
class Resource_loader
{
    /** @var CI_Controller */
    protected $CI;

    /**
     * 마지막으로 찾은 엔티티 설정의 키 (예: 'form_administrators_config', 못 찾으면 '')
     * 어떤 설정을 읽었는지 확인할 때 쓴다.
     */
    public string $lastConfigName = '';

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    /* --------------------------------------------------------------- */
    /* route 설정                                                       */
    /* --------------------------------------------------------------- */

    /**
     * route_config 에서 클래스에 해당하는 키. 원래 이름 → 소문자 순으로 찾고, 없으면 ''.
     */
    public function routeKey(string $class): string
    {
        $config = $this->CI->config->item('route_config') ?: [];

        $key = '';
        if(!is_empty($config, $class)) $key = $class;
        if(!is_empty($config, strtolower($class))) $key = strtolower($class);

        return $key;
    }

    /**
     * route_config 의 원본 항목 (기본값 채우기 전). 없으면 [].
     */
    public function routeEntry(string $class): array
    {
        $key = $this->routeKey($class);
        if($key === '') return [];

        return ($this->CI->config->item('route_config') ?: [])[$key] ?? [];
    }

    /* --------------------------------------------------------------- */
    /* 엔티티 설정 (form / list / filter / view / excel / tabs)          */
    /* --------------------------------------------------------------- */

    /**
     * 엔티티 설정 키 하나. 예: entityConfigName('form', 'partnerAuth') → 'form_partner_auth_config'
     * $name 이 이미 snake 형태(resourceConfig 값 등)여도 결과는 같다.
     */
    public function entityConfigName(string $kind, string $name): string
    {
        return "{$kind}_".builder_config_name($name)."_config";
    }

    /**
     * WEB 화면에서 엔티티 설정을 찾는 후보 키 목록 (앞에서부터 먼저 찾음).
     *   1. {kind}_{add}_config            (add: resourceConfig 등 지정한 이름)
     *   2. {kind}_{class}_{method}_config
     *   3. {kind}_{class}_config
     *   4. {kind}_{method}_config
     * method 가 index 면 kind 로 바꿔 찾는다 (filter 제외). 예: list 화면 → form_{class}_list_config
     */
    public function entityConfigNames(string $kind, string $class, string $method, ?string $add = null): array
    {
        $class = builder_config_name($class);
        $method = builder_config_name($method);
        if($method === 'index' && $kind !== 'filter') $method = $kind;

        $names = [];
        if(!empty($add)) $names[] = "{$kind}_{$add}_config";

        return array_merge($names, [
            "{$kind}_{$class}_{$method}_config",
            "{$kind}_{$class}_config",
            "{$kind}_{$method}_config",
        ]);
    }

    /* --------------------------------------------------------------- */
    /* 통합형 리소스 파일 (엔티티당 파일 하나)                            */
    /* --------------------------------------------------------------- */

    /**
     * 읽어 들인 통합형 리소스: [클래스 => 파일 경로]
     */
    public array $mergedResources = [];

    /** 통합형 파일에서 쓸 수 있는 최상위 키 */
    public const MERGED_KEYS = ['route', 'nav', 'form', 'list', 'filter', 'view', 'excel', 'tabs', 'public', 'methods', 'model'];

    /** 통합형 파일 안의 엔티티 설정 종류 (tabs: 폼 탭 정의, resolve_form_tabs(). public: 공개 데이터, Public_reader) */
    public const ENTITY_KINDS = ['form', 'list', 'filter', 'view', 'excel', 'tabs', 'public'];

    /** 메서드마다 따로 적을 수 있는 종류. public 은 리소스에 하나뿐이다 */
    public const METHOD_KINDS = ['form', 'list', 'filter', 'view', 'excel', 'tabs'];

    /**
     * config/extra/{flag}/resources/{클래스}.php 를 읽어, 분할형과 같은 설정 키로 넣는다.
     * 그래서 설정을 읽는 쪽(WEB·API·메뉴)은 형식을 몰라도 된다.
     *   route              → route_config[{클래스}]
     *   form|list|...|tabs → {kind}_{클래스}_config
     *   methods[m][kind]   → {kind}_{클래스}_{m}_config
     *   nav                → {flag}_nav_menu 의 해당 클래스 항목 (트리·순서는 nav 설정이 정함)
     * 같은 엔티티가 분할형에도 있으면 개발 환경에서는 에러, 그 밖에는 error 로그 후 통합형을 건너뛴다.
     * BuilderCommonTrait::loadConfigs() 가 분할형 설정을 읽은 뒤 호출한다.
     * @param array $replace 파일을 읽지 않고 대신 쓸 값 [클래스 => 통합형 배열] — 파일을 바꾸거나 만들기 전에 결과를 검사할 때(Resource_applier), 읽지 못한 파일을 뺄 때([], resource_check)
     */
    public function loadMergedResources(string $flag, array $replace = []): void
    {
        $folder = APPPATH."config/extra/{$flag}/resources/";
        $files = glob($folder.'[!.]*.php') ?: [];
        foreach (array_keys($replace) as $class) $files[] = "{$folder}{$class}.php";
        foreach (array_unique($files) as $file) {
            $class = basename($file, '.php');
            $data = $replace[$class] ?? $this->readMergedFile($file);

            $conflicts = $this->findSplitConflicts($class, $data);
            if(count($conflicts)) {
                $message = "Resource '{$class}' is defined in both merged file ({$file}) and split config: ".implode(', ', $conflicts);
                if(ENVIRONMENT === 'development') show_error($message);
                log_message('error', $message);
                continue;
            }

            $this->injectMergedResource($flag, $class, $data);
            $this->mergedResources[$class] = $file;
        }
    }

    /**
     * 통합형 파일을 읽는다. 파일은 `return [...];` 로 배열을 돌려줘야 한다.
     */
    public function readMergedFile(string $file): array
    {
        $data = include $file;
        if(!is_array($data)) show_error("Merged resource file must return an array: {$file}");

        $unknown = array_diff(array_keys($data), self::MERGED_KEYS);
        if(count($unknown)) show_error("Unknown keys in merged resource file {$file}: ".implode(', ', $unknown));

        return $data;
    }

    /**
     * 통합형이 넣으려는 키가 분할형에 이미 있으면 그 키 목록을 돌려준다.
     * 메뉴는 트리에서 클래스를 참조만 하는 게 정상이므로 충돌로 보지 않는다.
     */
    public function findSplitConflicts(string $class, array $data): array
    {
        $conflicts = [];

        if(isset($data['route']) && $this->routeKey($class) !== '') $conflicts[] = "route_config[{$this->routeKey($class)}]";

        foreach (array_keys($this->mergedConfigKeys($class, $data)) as $key) {
            if($this->CI->config->item($key) !== null) $conflicts[] = $key;
        }

        return $conflicts;
    }

    /**
     * 통합형 데이터에서 만들어질 엔티티 설정 키와 값: [키 => 설정]
     */
    public function mergedConfigKeys(string $class, array $data): array
    {
        $keys = [];
        foreach (self::ENTITY_KINDS as $kind) {
            if(isset($data[$kind]) && is_array($data[$kind])) $keys[$this->entityConfigName($kind, $class)] = $data[$kind];
        }
        foreach (($data['methods'] ?? []) as $method => $kinds) {
            foreach (self::METHOD_KINDS as $kind) {
                if(isset($kinds[$kind]) && is_array($kinds[$kind])) {
                    $keys["{$kind}_".builder_config_name($class).'_'.builder_config_name($method).'_config'] = $kinds[$kind];
                }
            }
        }
        return $keys;
    }

    /**
     * 분할형에 적힌 리소스 설정을 통합형과 같은 모양으로 모은다. loadMergedResources() 전에 부른다(형식 변환·내보내기).
     * @param string[] $methods route 가 통합형에 있을 때 그 메서드 이름들
     * @return array [통합형 모양의 값, [설정 키 => 그 값의 통합형 위치](route 제외)]
     */
    public function splitResource(string $class, array $methods = []): array
    {
        $data = [];
        $configKeys = [];
        if($this->routeKey($class) !== '') $data['route'] = $this->routeEntry($class);

        $methods = array_unique(array_merge($methods, array_keys($data['route']['methods'] ?? []), self::ENTITY_KINDS));
        foreach (self::ENTITY_KINDS as $kind) {
            $key = $this->entityConfigName($kind, $class);
            if($this->CI->config->item($key) !== null) { $data[$kind] = $this->CI->config->item($key); $configKeys[$key] = [$kind]; }
            if(!in_array($kind, self::METHOD_KINDS, true)) continue;
            foreach ($methods as $method) {
                $key = "{$kind}_".builder_config_name($class).'_'.builder_config_name($method).'_config';
                if($this->CI->config->item($key) !== null) { $data['methods'][$method][$kind] = $this->CI->config->item($key); $configKeys[$key] = ['methods', $method, $kind]; }
            }
        }
        return [$data, $configKeys];
    }

    protected function injectMergedResource(string $flag, string $class, array $data): void
    {
        $config = $this->CI->config;

        if(isset($data['route']) && is_array($data['route'])) {
            $routes = $config->item('route_config') ?: [];
            $routes[$class] = $data['route'];
            $config->set_item('route_config', $routes);
        }

        foreach ($this->mergedConfigKeys($class, $data) as $key => $value) {
            $config->set_item($key, $value);
        }

        if(isset($data['nav']) && is_array($data['nav'])) {
            $navKey = "{$flag}_nav_menu";
            $config->set_item($navKey, $this->injectNavItem($config->item($navKey) ?: [], $class, $data['nav']));
        }
    }

    /**
     * 메뉴 트리에 리소스 메뉴를 넣는다.
     * - 트리에 같은 class 항목이 있으면: 트리 값은 그대로 두고 빈 키만 nav 값으로 채움 (예: ['class' => 'projects'] 만 적어 둔 경우)
     * - 없으면: nav.parent(상위 메뉴의 class 또는 title) 아래, 없으면 최상위에 nav.order 위치(0부터, 없으면 맨 끝)로 넣음
     * parent·order 는 메뉴 항목 키가 아니므로 넣기 전에 뺀다.
     */
    public function injectNavItem(array $menu, string $class, array $nav): array
    {
        $parent = $nav['parent'] ?? null;
        $order = $nav['order'] ?? null;
        unset($nav['parent'], $nav['order']);
        $item = array_merge(['class' => $class], $nav);

        $found = false;
        $menu = $this->fillNavItem($menu, $class, $item, $found);
        if($found) return $menu;

        if($parent !== null && $parent !== '') {
            $inserted = false;
            $menu = $this->insertNavChild($menu, $parent, $item, $order, $inserted);
            if($inserted) return $menu;
            log_message('error', "Resource '{$class}' nav parent '{$parent}' not found; added to top level.");
        }

        return $this->insertAt($menu, $item, $order);
    }

    protected function fillNavItem(array $menu, string $class, array $item, bool &$found): array
    {
        foreach ($menu as $idx => $menuItem) {
            if(($menuItem['class'] ?? '') === $class) {
                $menu[$idx] = $menuItem + $item;
                $found = true;
            }elseif(!empty($menuItem['subMenu']) && is_array($menuItem['subMenu'])) {
                $menu[$idx]['subMenu'] = $this->fillNavItem($menuItem['subMenu'], $class, $item, $found);
            }
        }
        return $menu;
    }

    protected function insertNavChild(array $menu, string $parent, array $item, $order, bool &$inserted): array
    {
        foreach ($menu as $idx => $menuItem) {
            if($inserted) break;
            if(($menuItem['class'] ?? null) === $parent || ($menuItem['title'] ?? null) === $parent) {
                $menu[$idx]['subMenu'] = $this->insertAt($menuItem['subMenu'] ?? [], $item, $order);
                $inserted = true;
            }elseif(!empty($menuItem['subMenu']) && is_array($menuItem['subMenu'])) {
                $menu[$idx]['subMenu'] = $this->insertNavChild($menuItem['subMenu'], $parent, $item, $order, $inserted);
            }
        }
        return $menu;
    }

    protected function insertAt(array $list, array $item, $order): array
    {
        $list = array_values($list);
        if($order === null || !is_numeric($order) || (int)$order >= count($list)) {
            $list[] = $item;
        }else{
            array_splice($list, max(0, (int)$order), 0, [$item]);
        }
        return $list;
    }

    /* --------------------------------------------------------------- */
    /* 읽은 설정 정리 (v4 2단계, 빌더-131)                                */
    /* --------------------------------------------------------------- */

    /**
     * 예전 칸 규칙 mode → 데이터 동작 말 (componentization-review.md 5-5, field._base definitions.mode.legacy 와 같음).
     * MY_form_helper.php form_mode_name() 도 같은 대응을 쓴다.
     */
    public const LEGACY_MODES = ['add' => 'create', 'edit' => 'update'];

    /**
     * 파일에 id 가 없어 normalizeConfigs() 가 붙인 위치 id: ['클래스/메서드' => [id, …]].
     * id 의 글자로는 사람이 적은 것과 구별할 수 없다. 설정 값에 표시를 넣으면 초안·해시·내보내기에 섞이므로 따로 둔다
     */
    public array $positionIds = [];

    /**
     * 분할형·통합형을 모두 넣은 뒤 한 번: 설정 파일은 그대로 두고 읽은 값만 고친다(검사기 resource_check 는 고치기 전 값을 보고 경고).
     *  - form·filter·view 칸의 required_mod[add|edit]·view_mod 의 add·edit → create·update
     *  - route 메서드 widgets 에 id 가 없으면 위치 id (예: list-1)
     */
    public function normalizeConfigs(): void
    {
        $config = $this->CI->config;

        foreach ($config->config as $name => $value) {
            if(!is_array($value) || !preg_match('/^(form|filter|view)_[a-z0-9_]+_config$/', $name)) continue;
            if(isset($value['filters']) && is_array($value['filters'])) {
                $value['filters'] = self::normalizeFormItems($value['filters']);
            }else{
                $value = self::normalizeFormItems($value);
            }
            $config->set_item($name, $value);
        }

        $routes = $config->item('route_config');
        if(is_array($routes)) {
            foreach ($routes as $class => $route) {
                foreach (($route['methods'] ?? []) as $method => $methodConfig) {
                    if(empty($methodConfig['widgets']) || !is_array($methodConfig['widgets'])) continue;
                    $widgets = array_values($methodConfig['widgets']);
                    $ids = self::findPositionIds($widgets);
                    if(count($ids)) $this->positionIds["{$class}/{$method}"] = $ids;
                    $routes[$class]['methods'][$method]['widgets'] = self::fillWidgetIds($widgets);
                }
            }
            $config->set_item('route_config', $routes);
        }
    }

    public static function normalizeFormItems(array $items): array
    {
        foreach ($items as $idx => $item) {
            if(is_array($item)) $items[$idx] = self::normalizeFormItem($item);
        }
        return $items;
    }

    public static function normalizeFormItem(array $item): array
    {
        if(isset($item['rules']) && is_string($item['rules']) && strpos($item['rules'], 'required_mod[') !== false) {
            $item['rules'] = preg_replace_callback('/required_mod\[([^\]]*)\]/', function ($m) {
                return 'required_mod['.implode('|', array_map([self::class, 'modeName'], explode('|', $m[1]))).']';
            }, $item['rules']);
        }
        if(isset($item['form_attributes']['view_mod'])) {
            $viewMod = $item['form_attributes']['view_mod'];
            if(is_string($viewMod) && $viewMod !== '') {
                $item['form_attributes']['view_mod'] = implode('|', array_map([self::class, 'modeName'], explode('|', $viewMod)));
            }elseif(is_array($viewMod)) {
                $item['form_attributes']['view_mod'] = array_map(function ($mode) { return is_string($mode) ? self::modeName($mode) : $mode; }, $viewMod);
            }
        }
        return $item;
    }

    public static function modeName(string $mode): string
    {
        $mode = trim($mode);
        return self::LEGACY_MODES[$mode] ?? $mode;
    }

    /** id 없는 widget 에 위치 id 를 붙인다. 그 이름을 다른 widget 이 적어 쓰고 있으면 뒤에 -x 를 더한다 */
    public static function fillWidgetIds(array $widgets): array
    {
        $used = array_column(array_filter($widgets, 'is_array'), 'id');
        foreach ($widgets as $index => $widget) {
            if(!is_array($widget) || isset($widget['id'])) continue;
            $id = self::widgetPositionId($widget, $index);
            while(in_array($id, $used, true)) $id .= '-x';
            $used[] = $widgets[$index]['id'] = $id;
        }
        return $widgets;
    }

    /** 파일에 적힌 widgets 가운데 id 가 없는 것에 fillWidgetIds() 가 붙일 id 들. 붙인 뒤에는 알 수 없다 */
    public static function findPositionIds(array $widgets): array
    {
        $filled = self::fillWidgetIds($widgets);
        $ids = [];
        foreach ($widgets as $index => $widget) if(is_array($widget) && !isset($widget['id'])) $ids[] = $filled[$index]['id'];
        return $ids;
    }

    /**
     * id 없는 widget 의 위치 id: {컴포넌트 이름의 block. 뒤}-{1부터 센 위치} (예: block.list 첫째 → list-1).
     * 사람이 쓴 설정을 고쳐 쓰지 않으므로 순서를 바꾸면 id 도 바뀐다 — 검사기가 경고한다.
     */
    public static function widgetPositionId(array $widget, int $index): string
    {
        $name = is_string($widget['component'] ?? null) ? preg_replace('/^block\./', '', $widget['component']) : 'widget';
        $name = preg_replace('/[^a-z0-9-]+/', '-', strtolower($name)) ?: 'widget';
        return $name.'-'.($index + 1);
    }

    /* --------------------------------------------------------------- */
    /* 덮어쓰기 층 (v4 8단계, 빌더-180). 고객사 단계의 게시한 값이 쓴다       */
    /* --------------------------------------------------------------- */

    /** 이번 요청에서 버린 덮어쓰기와 이유 (로그에도 남긴다) */
    public array $overrideIssues = [];

    /**
     * 공급자가 준 값을 route_config 의 widgets settings 위에 덮는다. 공급자가 없으면 아무것도 하지 않는다.
     * 화면(클래스·메서드)과 widget id 로 찾아, 컴포넌트 props 에 overridable 로 적힌 키만, props schema 를 통과한 값만 쓴다.
     * 나머지는 그 키만 버리고 파일 값으로 그린다. widget 추가·삭제·순서는 다루지 않는다(v6).
     * 위치 id 까지 붙은 normalizeConfigs() 뒤에 부른다. CLI(검사·형식 변환)는 파일 값만 봐야 하므로 부르지 않는다.
     * @param string $logLevel 버린 값을 적을 로그 수준
     */
    public function applyOverrides(string $flag, ?Resource_override_provider $provider, string $logLevel = 'error'): void
    {
        $overrides = $provider === null ? [] : $provider->overrides($flag);
        if(!count($overrides)) return;

        require_once __DIR__.'/Resource_checker.php';
        $checker = new Resource_checker(null, null, $flag);
        $routes = $this->CI->config->item('route_config') ?: [];

        foreach ($overrides as $class => $methods) {
            $key = $this->routeKey((string)$class);
            foreach ((array)$methods as $method => $widgets) {
                foreach ((array)$widgets as $id => $settings) {
                    $path = "{$class}/{$method}/{$id}";
                    $index = $this->findWidgetIndex($routes[$key]['methods'][$method]['widgets'] ?? null, (string)$id);
                    if($index === null) {
                        $this->skipOverride($path, 'no such widget', $logLevel);
                        continue;
                    }
                    if(!is_array($settings)) {
                        $this->skipOverride($path, 'settings must be an array', $logLevel);
                        continue;
                    }

                    [$widget, $rejected] = self::overrideWidget($routes[$key]['methods'][$method]['widgets'][$index], $settings, $checker);
                    foreach ($rejected as $name => $reason) $this->skipOverride("{$path}.{$name}", $reason, $logLevel);
                    $routes[$key]['methods'][$method]['widgets'][$index] = $widget;
                }
            }
        }
        $this->CI->config->set_item('route_config', $routes);
    }

    /**
     * 블록 하나에 덮는다: [블록, 버린 것 [키 => 까닭], 칸끼리 맞지 않은 것 [칸 => 까닭]].
     * 틀린 값은 그 키만 버리고, 덮은 값끼리 맞지 않게 되거나 lock 을 적은 블록이면 이 블록의 것을 모두 버린다.
     * 시각 빌더의 게시(Page_publish)도 이것으로 합친다
     */
    public static function overrideWidget(array $widget, array $settings, Resource_checker $checker): array
    {
        if(!empty($widget['lock'])) return [$widget, array_fill_keys(array_keys($settings), 'this block is locked'), []];
        $rejected = $checker->checkWidgetOverride($widget['component'] ?? '', $settings);
        $settings = array_diff_key($settings, $rejected);
        if(!count($settings)) return [$widget, $rejected, []];

        $merged = $widget;
        $merged['settings'] = array_merge(is_array($widget['settings'] ?? null) ? $widget['settings'] : [], $settings);
        // 파일에 원래 있던 문제는 덮은 값의 탓이 아니다
        $problems = array_diff($checker->findBlockProblems($merged), $checker->findBlockProblems($widget));
        if(count($problems)) return [$widget, $rejected + array_fill_keys(array_keys($settings), implode(', ', $problems)), $problems];
        return [$merged, $rejected, []];
    }

    protected function findWidgetIndex($widgets, string $id): ?int
    {
        foreach (is_array($widgets) ? $widgets : [] as $index => $widget) {
            if(is_array($widget) && ($widget['id'] ?? null) === $id) return $index;
        }
        return null;
    }

    /** 덮어쓰기 값은 파일 밖에서 오므로 로그 한 줄을 나누는 글자를 지운다 */
    protected function skipOverride(string $path, string $reason, string $logLevel): void
    {
        $message = preg_replace('/[\x00-\x1F\x7F]+/', ' ', "{$path}: {$reason}");
        $this->overrideIssues[] = $message;
        log_message($logLevel, "Resource override skipped - {$message}");
    }

    /**
     * 클래스가 어느 형식으로 정의돼 있는지: 'merged' | 'split' | ''
     */
    public function resourceSource(string $class): string
    {
        if(isset($this->mergedResources[$class])) return 'merged';
        return $this->routeKey($class) !== '' ? 'split' : '';
    }

    /**
     * 후보 키 중 처음 존재하는 설정을 돌려준다. 없으면 $default.
     * $names 는 키 하나(string) 또는 후보 목록(array).
     */
    public function entityConfig($names, $default = [], bool $triggerError = false)
    {
        $this->lastConfigName = '';

        foreach ((array)$names as $name) {
            if($this->CI->config->item($name) !== null) {
                $this->lastConfigName = $name;
                break;
            }
        }

        return $this->CI->config->get($names, $default, $triggerError);
    }
}
