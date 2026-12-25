<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_loader.php';
require_once __DIR__.'/Public_reader.php';
require_once APPPATH.'traits/ResourceWidgetCheckTrait.php';
require_once APPPATH.'helpers/builder/builder_theme_helper.php';
require_once APPPATH.'helpers/builder/builder_site_helper.php';

/**
 * 빌더 설정 schema 검사 (v4 2단계, 빌더-131, docs/builder/resources.md 6장).
 *
 * 플랫폼 하나의 설정 값(config->config 전체)을 칸 컴포넌트 schema(components/field.*.php)와
 * 설정 schema(config/extra/builder/schemas/*.php)로 본다:
 *   - 모르는 키, 타입, enum (예전 mode 값 add·edit 는 경고 — 로더가 create·update 로 바꿔 넣는다)
 *   - 구조 값(경로·함수·뷰·태그 이름이 되는 값)의 허용 목록·패턴 (componentization-review.md 6장)
 *   - 서버와 화면이 부르는 이름(검사 규칙, 선택지의 함수·모델 메서드, perform, 화면 JS 함수)과 읽는 표·모델이 허용 목록에 있는지 (CALLABLES, resources.md 6-1장)
 *   - 화면이 부르거나 여는 주소가 이 사이트의 읽는 API 나 링크인지, 글자가 HTML 이 되어 그 검사를 피하지 않는지 (resources.md 6-1장)
 *   - 없는 설정·필드 참조 (formConfig 가 가리키는 form 설정, show_if_field, 탭 이름, 메뉴의 route·method)
 *   - 블록 정의의 controls (편집기의 입력): 가리키는 prop 이 있는지, 견본 값이 맞는지
 *   - 화면 블록 widgets (ResourceWidgetCheckTrait): 겹치는 id, 블록 settings, 리소스·검색 폼 연결. id 가 없으면 경고 — 로더가 위치 id 를 붙인다. PHP 설정 파일은 고쳐 쓰지 않는다
 * 결과는 [['level' => error|warning, 'config' => 설정 키, 'path' => 위치, 'message' => …], …]. 허용 목록에 없는 이름, SQL·HTML 이 될 수 있는 값, 받지 않는 주소에는 'unlisted' => true 가 더 있다.
 *
 * CI 에 기대지 않는 클래스다(단위 시험이 설정 배열만 넣어 부른다). CLI 는 module/cli resource_check,
 * 개발 환경 화면 경고는 MY_Builder_WEB::viewApp() 이 부른다.
 */
class Resource_checker
{
    use ResourceWidgetCheckTrait;

    /** 검사하는 엔티티 설정: {kind}_{이름}_config → schema 이름 */
    public const ENTITY_SCHEMAS = [
        'form' => 'form', 'list' => 'list', 'filter' => 'filter', 'view' => 'view', 'tabs' => 'tabs', 'excel' => 'excel', 'public' => 'public',
    ];

    /** 설정 값으로 서버와 화면이 부르는 이름, 읽는 표·모델의 허용 목록. 프로젝트는 config/extra/custom_callables.php 에 더한다 (docs/builder/resources.md 6-1장) */
    public const CALLABLES = [
        'rules' => [
            // CI Form_validation. is_array 는 배열 값을 통째로 검사하게 한다
            'required', 'regex_match', 'matches', 'differs', 'is_unique', 'min_length', 'max_length', 'exact_length', 'valid_url', 'valid_email', 'valid_emails',
            'valid_ip', 'valid_mac', 'alpha', 'alpha_numeric', 'alpha_numeric_spaces', 'alpha_dash', 'numeric', 'integer', 'decimal', 'greater_than', 'greater_than_equal_to',
            'less_than', 'less_than_equal_to', 'in_list', 'is_natural', 'is_natural_no_zero', 'valid_base64', 'prep_url', 'strip_image_tags', 'encode_php_tags', 'is_array',
            // MY_Form_validation (config 'regexp' 의 이름은 checkRules 가 더한다)
            'strong_password', 'required_if', 'check_conditions', 'edit_unique', 'required_mod', 'required_if_value', 'required_if_empty_data', 'required_if_empty_file',
            'is_numeric', 'valid_youtube', 'max_files', 'do_nothing', 'password_matches', 'alpha_uppercase', 'concat', 'min', 'max',
            // PHP 함수
            'trim',
            // 화면 JS 에만 있는 규칙(파일 칸). 서버에서는 값이 비어 있어 실행되지 않는다
            'dropzone_required', 'required_if_article_file_empty',
        ],
        'functions' => ['get_lang_options'],
        'model_methods' => ['getList', 'getBigCfgList', 'getBigCodeList', 'getParentList'],
        'controller_methods' => ['getClassList', 'logoutUser'],
        // 선택지의 option_type db (견본 form_sample_config 의 표)
        'tables' => ['program'],
        // 관리자의 선택지(option_type model)와 레코드 고르기 칸. '모델::메서드' 는 그 메서드로만(sys_cfg 에는 설정 값이 있다), '모델::메서드@설정' 은 그 설정에서만 읽는다
        'models' => ['Model_Board', 'Model_Category', 'Model_Company', 'Model_Partner', 'Model_Sys_Code', 'Model_User', 'Model_Sys_Cfg::getBigCfgList', 'Model_Menu::getParentList'],
        // 같은 자리를 사용자 페이지에 적은 것. 방문자에게 나가고 public 의 조건(공개 여부)이 붙지 않는다. 모든 플랫폼이 읽는 builder 설정이 쓰는 것만 있다
        'web_models' => ['Model_Sys_Code', 'Model_Sys_Cfg::getBigCfgList', 'Model_Menu::getParentList', 'Model_User::getList@filter_logs_user_access_config'],
        // 공개 데이터의 model·access.model·files.model
        'public_models' => ['Model_Article', 'Model_Article_Attachment', 'Model_Board', 'Model_Category', 'Model_Product'],
        // 검사 규칙이 요청 값과 견주는 표.칸 (RULE_TARGETS)
        'rule_columns' => ['user.id', 'user.email', 'category.category_icon'],
        // onclick.kind 의 정해진 값. 그 밖의 kind 는 screen_functions 다. redirect 는 다른 자리에 적으면 아무 주소로나 옮기는 전역 함수라 목록을 나눈다
        'onclick_kinds' => ['view', 'popup', 'redirect', 'download', 'bs'],
        // 목록의 onchange 에만 적는 함수. 부르면 바로 PATCH 를 보내므로 onload·render 에 적으면 화면을 여는 것만으로 저장된다. 그 밖의 onchange 는 screen_functions 다
        'onchange_functions' => ['afterSelectColumnChange', 'afterCheckboxColumnChange'],
        // readApi: 상세를 열 때 PUT 하는 API
        'read_apis' => ['articleRead'],
        // 화면이 window[이름] 으로 부르는 함수. 목록을 인자로 받는 함수(resetMenuAuthDB 등)는 onload 에 적으면 오류로 멈춘다
        'screen_functions' => [
            'onChangeTrigger', 'onChangeTriggerSelect', 'onChangeTriggerAPIParams',
            'renderMenuAuthCheckbox', 'fillDefaultAuth', 'resetMenuAuthDB', 'approveSignup',
            'articleListRender', // 견본(form_sample_config)의 이름. 함수는 없다
        ],
    ];

    /** DB 를 읽는 검사 규칙의 인자 모양. 첫 묶음이 표.칸이고, 이름은 이스케이프되지 않으므로 글자·숫자·_ 만 받는다 */
    private const RULE_TARGETS = [
        'is_unique' => '~^(\w+\.\w+)(?:\.\w+)?$~D',
        'edit_unique' => '~^(\w+\.\w+)\.\w+$~D',
        'check_conditions' => '~^(\w+\.\w+)\|[\w.]*\|[^|]*$~D',
        'required_if_empty_data' => '~^(\w+\.\w+)\.\w+$~D',
        'required_if_empty_file' => '~^[^|]*\|(\w+\.\w+)\.\w+$~D',
        'max_files' => '~^[^|]*\|(\w+\.\w+)\.\w+$~D',
    ];

    /** @var array CALLABLES 에 프로젝트의 이름을 더한 것 */
    protected array $callables = [];
    /** @var array 컴포넌트 정의 [이름 => 정의] */
    protected array $components = [];
    /** @var array 설정 schema [이름 => 정의] */
    protected array $schemas = [];
    /** @var array 모든 definitions (컴포넌트·schema 파일 공용) */
    protected array $definitions = [];
    /** 메뉴 권한 대신 메서드의 access 로 화면을 여는 플랫폼 */
    public const ACCESS_PLATFORMS = ['web'];

    /** @var array 검사 중인 플랫폼 설정 */
    protected array $config = [];
    protected string $flag = '';

    /** @var array 지금 보는 설정의 문맥 (설정 키·같은 설정의 필드·route) */
    protected array $context = [];
    protected array $issues = [];

    /**
     * @param array|null $components null 이면 config/extra/builder/components/*.php (+ $platform 폴더)
     * @param array|null $schemas    null 이면 config/extra/builder/schemas/*.php
     * @param array|null $callables  프로젝트가 더하는 이름. null 이면 config/extra/custom_callables.php
     */
    public function __construct(?array $components = null, ?array $schemas = null, string $platform = '', ?array $callables = null)
    {
        $file = APPPATH.'config/extra/custom_callables.php';
        $this->callables = array_merge_recursive(self::CALLABLES, $callables ?? (is_file($file) ? include $file : []));

        $this->components = $components ?? self::readComponents(self::componentDirs($platform));
        $this->schemas = $schemas ?? self::readDefinitionFiles([APPPATH.'config/extra/builder/schemas/']);

        foreach (array_merge(array_values($this->components), array_values($this->schemas)) as $definition) {
            foreach ($definition['definitions'] ?? [] as $name => $schema) $this->definitions[$name] = $schema;
        }
    }

    public static function componentDirs(string $platform = ''): array
    {
        $dirs = [APPPATH.'config/extra/builder/components/'];
        if(preg_match('/^[a-z0-9_]+$/', $platform) && $platform !== 'builder') $dirs[] = APPPATH."config/extra/{$platform}/components/";
        return $dirs;
    }

    /** 컴포넌트 정의. 이름이 틀린 정의 파일은 화면(get_builder_components)도 쓰지 않는다 */
    public static function readComponents(array $dirs): array
    {
        return array_filter(self::readDefinitionFiles($dirs), function ($definition, $name) {
            return preg_match('/^(field|block)\.[a-z0-9_][a-z0-9_-]*$/D', $name) && ($definition['name'] ?? null) === $name;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** 정의 파일 읽기: 파일 이름 = 키 (컴포넌트는 name 과 같음, schema 는 schema.{파일 이름}) */
    public static function readDefinitionFiles(array $dirs): array
    {
        $list = [];
        foreach ($dirs as $dir) {
            foreach (glob($dir.'[!.]*.php') ?: [] as $file) {
                $definition = include $file;
                if(!is_array($definition)) continue;
                $list[basename($file, '.php')] = $definition;
            }
        }
        return $list;
    }

    /** 예전 칸 규칙 mode → 새 mode (field._base definitions.mode.legacy) */
    public function legacyModes(): array
    {
        return $this->definitions['mode']['legacy'] ?? [];
    }

    /* --------------------------------------------------------------- */
    /* 검사 입구                                                         */
    /* --------------------------------------------------------------- */

    /**
     * 플랫폼 설정 전체. $config = config->config (분할형·통합형을 넣은 뒤, 로더의 mode 정리 전 값)
     */
    public function checkPlatform(array $config, string $flag): array
    {
        $this->config = $config;
        $this->flag = $flag;
        $this->issues = [];

        if(isset($config['route_config'])) $this->checkConfig('route_config', $config['route_config'], 'route');

        $navKey = "{$flag}_nav_menu";
        if(isset($config[$navKey])) $this->checkConfig($navKey, $config[$navKey], 'nav');

        foreach ($config as $name => $value) {
            $kind = $this->entityKind($name);
            if($kind !== '') $this->checkConfig($name, $value, self::ENTITY_SCHEMAS[$kind]);
        }
        $this->checkTheme();
        $this->checkSiteNav();
        $this->checkControls();

        return $this->issues;
    }

    /**
     * 한 화면(route 클래스)에 걸린 설정만 — 개발 환경 화면 경고용.
     * $names: 그 화면이 읽는 엔티티 설정 키 목록 (없는 키는 건너뜀)
     */
    public function checkResource(array $config, string $flag, string $routeKey, array $names): array
    {
        $this->config = $config;
        $this->flag = $flag;
        $this->issues = [];

        if($routeKey !== '' && isset($config['route_config'][$routeKey])) {
            $this->checkConfig('route_config', [$routeKey => $config['route_config'][$routeKey]], 'route');
        }
        foreach (array_unique($names) as $name) {
            $kind = $this->entityKind($name);
            if($kind !== '' && isset($config[$name])) $this->checkConfig($name, $config[$name], self::ENTITY_SCHEMAS[$kind]);
        }
        $this->checkTheme();
        $this->checkSiteNav();
        return $this->issues;
    }

    /** 스타일 토큰 {flag}_theme_config. 화면이 그릴 때 쓰는 것과 같은 검사다 (components.md 7-14) */
    protected function checkTheme(): void
    {
        $name = "{$this->flag}_theme_config";
        if(!isset($this->config[$name])) return;
        $this->context = ['config' => $name];
        foreach (get_theme_issues($this->config[$name]) as $issue) $this->addIssue($issue['level'], $issue['path'], $issue['message']);
    }

    /** 위 메뉴·바닥글 {flag}_nav_config: 블록의 props 와 같은 검사, 그리고 링크가 가리키는 화면이 있는지 (components.md 7-16) */
    protected function checkSiteNav(): void
    {
        $name = "{$this->flag}_nav_config";
        if(!isset($this->config[$name]) || !in_array($this->flag, self::ACCESS_PLATFORMS, true)) return;
        $this->context = ['config' => $name];
        $config = $this->config[$name];
        $this->checkValue($config, ['type' => 'object', 'props' => array_map(function (string $component): array {
            return ['type' => 'object', 'extends' => $component];
        }, SITE_BLOCKS)], '');

        $routes = $this->config['route_config'] ?? [];
        foreach (array_keys(SITE_BLOCKS) as $block) {
            $links = $config[$block]['links'] ?? [];
            foreach (is_array($links) ? array_values($links) : [] as $index => $link) {
                $url = $link['url'] ?? '';
                if(!is_block_url($url) || $url[0] !== '/') continue;
                $screen = find_site_screen($url, $routes);
                if($screen !== null) {
                    if(!isset($routes[$screen[0]]['methods'][$screen[1]])) $this->addIssue('error', "{$block}.links[{$index}].url", "'{$url}' is not a screen: '{$screen[1]}' is not in route_config[{$screen[0]}].methods - the link is not shown");
                }elseif(!preg_match('~^/(?:admin|adm|app|module|api|public)(?:[/?#]|$)~', $url)) {
                    $this->addIssue('error', "{$block}.links[{$index}].url", "'{$url}' has no route_config entry");
                }
            }
        }
    }

    /** 블록 정의의 controls (docs/builder/v6-visual-builder.md 3-7). 견본은 넣자마자 저장되므로 화면에 적은 settings 와 같은 규칙으로 본다 */
    protected function checkControls(): void
    {
        foreach ($this->components as $name => $definition) {
            if(strpos((string)$name, 'block.') !== 0 || !array_key_exists('controls', $definition)) continue;
            $this->context = ['config' => "components/{$name}", 'fields' => [], 'tabs' => null, 'route' => null, 'routeClass' => ''];
            $controls = $definition['controls'];
            $count = count($this->issues);
            $this->checkValue($controls, $this->schemas['controls']['root'] ?? [], 'controls');
            // 모양이 틀렸으면 아래를 볼 수 없다
            if(count($this->issues) > $count) continue;

            $block = ['type' => 'object', 'extends' => $name];
            $props = $this->resolve($block)['props'] ?? [];
            $places = [];   // groups 에 적은 prop
            $pointers = []; // [자리, 가리키는 prop]
            foreach ($controls['groups'] as $group => $list) {
                foreach (array_values($list) as $index => $prop) {
                    if(in_array($prop, $places, true)) $this->addIssue('error', "controls.groups.{$group}[{$index}]", "'{$prop}' is written twice in groups");
                    $places[] = $prop;
                    $pointers[] = ["groups.{$group}[{$index}]", $prop];
                }
            }
            foreach ($pointers as [$path, $prop]) {
                if(!isset($props[$prop])) $this->addIssue('error', "controls.{$path}", "'{$prop}' is not a prop of {$name}");
            }
            $this->checkControlInputs($controls, $props, $name, 'controls');
            foreach ($controls['items'] ?? [] as $prop => $item) {
                $itemProps = $props[$prop]['items']['props'] ?? null;
                if(($props[$prop]['type'] ?? '') !== 'list' || !is_array($itemProps)) $this->addIssue('error', "controls.items.{$prop}", "'{$prop}' is not a list of objects of {$name}");
                else $this->checkControlInputs($item, $itemProps, "an item of {$prop}", "controls.items.{$prop}");
            }

            $sample = $controls['sample'] ?? [];
            $this->checkValue($sample, $block, 'controls.sample');
            if(($definition['kind'] ?? '') === 'static') {
                $this->checkImageAlt($name, $sample, 'controls.sample');
                $this->checkPublicBlock($name, $sample, 'controls.sample');
            }
        }
    }

    /** 보일 조건과 입력 종류. 블록의 칸과 목록 항목의 칸이 같은 규칙이다 */
    private function checkControlInputs(array $controls, array $props, string $owner, string $path): void
    {
        $pointers = []; // [자리, 가리키는 prop]
        $showIf = $controls['show_if'] ?? [];
        foreach ($showIf as $prop => $other) {
            array_push($pointers, ["show_if.{$prop}", $prop], ["show_if.{$prop}", $other]);
            if(isset($showIf[$other])) $this->addIssue('error', "{$path}.show_if.{$prop}", "'{$other}' has its own show_if - point to a prop that is always shown");
        }
        foreach ($controls['inputs'] ?? [] as $prop => $input) {
            $pointers[] = ["inputs.{$prop}", $prop];
            if(isset($props[$prop]) && (!in_array($props[$prop]['type'] ?? '', ['string', 'lang'], true) || isset($props[$prop]['enum']))) $this->addIssue('error', "{$path}.inputs.{$prop}", "{$input} is only for text");
        }
        foreach ($pointers as [$key, $prop]) {
            if(!isset($props[$prop])) $this->addIssue('error', "{$path}.{$key}", "'{$prop}' is not a prop of {$owner}");
        }
    }

    /**
     * 통합형 파일에만 있는 것: model, nav 의 parent·order (나머지 섹션은 넣은 뒤 checkPlatform 이 본다)
     */
    public function checkMergedFile(string $class, array $data): array
    {
        $this->issues = [];
        $this->context = ['config' => "resources/{$class}.php", 'fields' => []];
        if(isset($data['model']) && !(is_string($data['model']) && preg_match('/^[A-Z][A-Za-z0-9_]*$/D', $data['model']))) {
            $this->addIssue('error', 'model', 'model must be a model class name (Model_Xxx)');
        }
        if(isset($data['nav'])) $this->checkValue($data['nav'], ['type' => 'object', 'ref' => 'merged_nav'], 'nav');
        foreach (is_array($data['methods'] ?? null) ? $data['methods'] : [] as $method => $kinds) {
            if(is_array($kinds) && array_key_exists('public', $kinds)) $this->addIssue('error', "methods.{$method}.public", 'public is read only at the top level of the resource');
        }
        return $this->issues;
    }

    /** 블록의 칸 정의. 물려받은 것까지. 모르는 블록이면 [] */
    public function getBlockProps($component): array
    {
        return is_string($component) ? ($this->resolve(['type' => 'object', 'extends' => $component])['props'] ?? []) : [];
    }

    /**
     * 덮어쓰기 층(Resource_loader::applyOverrides)의 settings 가운데 쓸 수 없는 키: [키 => 이유]
     * overridable 로 적힌 단순 값과 단순 값으로 된 목록만 받는다. 구조 값이나 다른 설정을 가리키는 prop 은 overridable 이어도 받지 않는다(권한·데이터 출처가 바뀐다).
     */
    public function checkWidgetOverride($component, array $settings): array
    {
        $props = $this->getBlockProps($component);
        $rejected = [];
        foreach ($settings as $key => $value) {
            if(!isset($props[$key])) {
                $rejected[$key] = 'unknown key';
            }elseif(!$this->isOverridable($props[$key])) {
                $rejected[$key] = 'this key cannot be overridden';
            }else{
                $issues = $this->findValueIssues($value, $props[$key], (string)$key);
                if(count($issues)) $rejected[$key] = implode(', ', array_column($issues, 'message'));
            }
        }
        return $rejected;
    }

    /**
     * 덮을 값 하나의 문제 [['path' => , 'message' => ], …]. path 는 목록 안의 칸까지다(items[2].url)
     * 꼭 있어야 하는 주소나 글을 비우면 블록이 말없이 사라지므로 파일과 달리 빈 글자도 받지 않는다. 비워도 되는 칸은 정의에 allow_blank 를 적는다
     */
    public function findValueIssues($value, array $prop, string $path): array
    {
        $this->issues = [];
        $this->context = [];
        $this->checkValue($value, $prop, $path);
        $issues = array_map(function (array $issue): array { return ['path' => $issue['path'], 'message' => $issue['message']]; }, $this->issues);
        // 설정 검사의 규칙이 아니므로 addIssue 를 쓰지 않는다
        if(is_string($value) && preg_match('/^[\s\p{Z}]*$/u', $value) && !empty($prop['required']) && empty($prop['allow_blank'])) $issues[] = ['path' => $path, 'message' => 'required key is missing'];
        return $issues;
    }

    /** 블록 하나 안의 칸끼리 맞지 않는 것 [칸 => '칸: 까닭']. 값마다 보는 checkWidgetOverride 로는 알 수 없다 (링크가 있는 이미지의 빈 설명 등) */
    public function findBlockProblems(array $widget): array
    {
        $this->issues = [];
        $this->context = [];
        $settings = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];
        $component = is_string($widget['component'] ?? null) ? $widget['component'] : '';
        $this->checkImageAlt($component, $settings, '');
        $this->checkPublicBlock($component, $settings, '');
        $problems = [];
        foreach ($this->issues as $issue) {
            $path = ltrim($issue['path'], '.');
            if($issue['level'] === 'error') $problems[$path] = "{$path}: {$issue['message']}";
        }
        return $problems;
    }

    /** 덮어쓰기로 바꿀 수 있는 칸인지. 시각 빌더의 고객사 단계도 이 칸만 보인다 */
    public function isOverridable(array $prop): bool
    {
        if(empty($prop['overridable'])) return false;
        if(($prop['type'] ?? '') !== 'list') return $this->isPlainProp($prop, ['string', 'lang', 'int', 'bool']);

        // 카드처럼 항목의 모든 칸이 단순 값인 목록. 항목이 다른 정의를 물려받으면(extends·ref …) 칸을 다 볼 수 없다
        $item = $prop['items'] ?? null;
        if(!$this->isPlainProp($prop, ['list']) || !is_array($item) || ($item['type'] ?? '') !== 'object' || array_diff(array_keys($item), ['type', 'props', 'description'])) return false;
        foreach ($item['props'] ?? [] as $itemProp) if(!$this->isPlainProp($itemProp, ['string', 'lang', 'int', 'bool'])) return false;
        return !empty($item['props']);
    }

    /** 구조 값이 아니고 다른 설정을 가리키지 않는지(ref·route_ref·config_ref·widget_ref …). url_ref 는 주소의 모양만 보는 검사다 */
    private function isPlainProp(array $prop, array $types): bool
    {
        return empty($prop['structure']) && in_array($prop['type'] ?? 'mixed', $types, true) && !array_diff(preg_grep('/ref$/', array_keys($prop)), ['url_ref']);
    }

    /** 검사할 엔티티 설정 키면 kind, 아니면 '' (builder_* 기본값·*_loaded 는 제외) */
    public function entityKind(string $name): string
    {
        if(!preg_match('/^(form|list|filter|view|tabs|excel|public)_([a-z0-9_]+)_config$/', $name, $m)) return '';
        return $m[1];
    }

    /* --------------------------------------------------------------- */
    /* 설정 하나                                                         */
    /* --------------------------------------------------------------- */

    protected function checkConfig(string $name, $value, string $schemaName): void
    {
        $schema = $this->schemas[$schemaName]['root'] ?? null;
        if($schema === null) return;

        $this->context = [
            'config' => $name,
            'kind' => $schemaName,
            'fields' => $this->collectFields($value),
            'tabs' => $this->findTabs($name),
            'route' => null,
            'depth' => 0,
        ];

        // filter 설정의 칸은 filters 안에 있다
        if($schemaName === 'filter' && is_array($value) && isset($value['filters'])) $this->context['fields'] = $this->collectFields($value['filters']);

        if($schemaName === 'route') {
            if(!is_array($value)) { $this->addIssue('error', '', 'route_config must be an array'); return; }
            foreach ($value as $class => $entry) {
                $this->context['route'] = is_array($entry) ? $entry : [];
                $this->context['routeClass'] = (string)$class;
                $this->checkValue([$class => $entry], $schema, '');
            }
            return;
        }

        $count = count($this->issues);
        $this->checkValue($value, $schema, '');
        // 모양이 틀렸으면 같은 잘못을 두 번 알리지 않는다
        if($schemaName === 'public' && count($this->issues) === $count) $this->checkPublic($value);
    }

    /** 공개 데이터: 화면을 그릴 때(Public_reader)와 같은 규칙으로 본다. 모델에 없는 칸은 resource_check 가 모델을 읽어 본다 */
    protected function checkPublic(array $section): void
    {
        if(!in_array($this->flag, self::ACCESS_PLATFORMS, true)) {
            $this->addIssue('error', '', "public is not read on '{$this->flag}'");
            return;
        }
        $errors = Public_reader::getSectionErrors($section);
        foreach ($errors as $path => $message) $this->addIssue('error', $path, $message);
        foreach (['model' => $section['model'], 'access.model' => $section['access']['model'] ?? null, 'files.model' => $section['files']['model'] ?? null] as $path => $model) {
            if($model !== null && !isset($errors[$path])) $this->checkCallable($model, 'public_models', $path);
        }

        // 삭제·미사용 행은 늘 빠지므로 조건으로 세지 않는다
        if(!isset($section['access']) && !isset($section['has']) && !count(array_diff(array_keys($section['where'] ?? []), ['del_yn', 'use_yn']))) $this->addIssue('warning', 'where', 'no condition - every row of this resource is public');
    }

    protected function collectFields($items): array
    {
        $fields = [];
        if(!is_array($items)) return $fields;
        foreach ($items as $item) {
            if(is_array($item) && isset($item['field']) && is_string($item['field'])) $fields[$item['field']] = true;
        }
        return $fields;
    }

    /** form_{x}_config 의 탭 정의 tabs_{x}_config 키 목록, 없으면 null */
    protected function findTabs(string $name): ?array
    {
        if(!preg_match('/^form_(.+)_config$/', $name, $m)) return null;
        $tabs = $this->config["tabs_{$m[1]}_config"] ?? null;
        return is_array($tabs) ? array_map('strval', array_keys($tabs)) : null;
    }

    /* --------------------------------------------------------------- */
    /* schema 풀기                                                       */
    /* --------------------------------------------------------------- */

    /**
     * ref·extends 를 펼친 schema. ref 는 definitions 이름(원래 schema 키가 이긴다),
     * extends 는 컴포넌트 이름(그 props·generated) 또는 definitions 이름(그 props)을 아래에 깐다.
     */
    protected function resolve(array $schema): array
    {
        $guard = 0;
        while(isset($schema['ref']) && $guard++ < 10) {
            $ref = $schema['ref'];
            unset($schema['ref']);
            if(!isset($this->definitions[$ref])) {
                $this->addIssue('error', '', "schema: unknown definition '{$ref}'");
                break;
            }
            $schema = $this->mergeSchema($this->definitions[$ref], $schema);
        }

        if(isset($schema['extends'])) {
            $base = $this->components[$schema['extends']] ?? $this->definitions[$schema['extends']] ?? null;
            unset($schema['extends']);
            if($base !== null) {
                if(isset($base['extends']) || isset($base['ref'])) $base = $this->resolve($base);
                $schema['props'] = array_merge($base['props'] ?? [], $schema['props'] ?? []);
                if(isset($base['generated'])) $schema['generated_keys'] = $base['generated'];
            }
        }

        if(isset($schema['component_prop'])) {
            [$component, $prop] = array_pad(explode('.', preg_replace('/^(field|block)\./', '$1#', $schema['component_prop']), 2), 2, '');
            $component = str_replace('#', '.', $component);
            $found = $this->components[$component]['props'][$prop] ?? null;
            unset($schema['component_prop']);
            if(is_array($found)) $schema = $this->mergeSchema($found, $schema);
        }

        return $schema;
    }

    /** 아래 schema 위에 위 schema 를 덮는다 (props 는 키별로 합침) */
    protected function mergeSchema(array $below, array $above): array
    {
        $merged = array_merge($below, $above);
        if(isset($below['props'], $above['props'])) $merged['props'] = array_merge($below['props'], $above['props']);
        return $merged;
    }

    /** 값의 JSON 모양: string|int|float|bool|null|object|list ([] 는 empty) */
    protected function shapeOf($value): string
    {
        if(is_array($value)) {
            if($value === []) return 'empty';
            return array_keys($value) === range(0, count($value) - 1) ? 'list' : 'object';
        }
        if(is_string($value)) return 'string';
        if(is_int($value)) return 'int';
        if(is_float($value)) return 'float';
        if(is_bool($value)) return 'bool';
        if(is_null($value)) return 'null';
        return 'other';
    }

    /** schema 가 받는 모양 목록 */
    protected function acceptedShapes(array $schema): array
    {
        if(isset($schema['accepts'])) {
            $shapes = $schema['accepts'];
        }else{
            switch ($schema['type'] ?? 'mixed') {
                case 'string': case 'lang': case 'field': case 'rules': $shapes = ['string']; break;
                case 'int': $shapes = ['int']; break;
                case 'bool': $shapes = ['bool']; break;
                case 'object': $shapes = ['object']; break;
                case 'list': $shapes = ['list']; break;
                default: return [];
            }
        }
        if(!empty($schema['nullable'])) $shapes[] = 'null';
        return $shapes;
    }

    /* --------------------------------------------------------------- */
    /* 값 검사                                                           */
    /* --------------------------------------------------------------- */

    protected function checkValue($value, array $schema, string $path): void
    {
        $schema = $this->resolve($schema);
        $shape = $this->shapeOf($value);

        $accepted = $this->acceptedShapes($schema);
        if($accepted) {
            $ok = in_array($shape, $accepted, true)
                || ($shape === 'empty' && (in_array('object', $accepted, true) || in_array('list', $accepted, true)))
                || ($shape === 'int' && in_array('float', $accepted, true));
            if(!$ok) {
                $this->addIssue('error', $path, "expected ".implode('|', $accepted).", got {$shape}");
                return;
            }
        }

        if($shape === 'string') {
            $this->checkString($value, $schema, $path);
        }elseif($shape === 'int') {
            $this->checkRange($value, $schema, $path);
        }elseif($shape === 'object' || $shape === 'empty') {
            if(isset($schema['props']) || isset($schema['values']) || isset($schema['key_ref']) || isset($schema['key_pattern'])) {
                $this->checkObject($value, $schema, $path);
            }
        }elseif($shape === 'list') {
            if(isset($schema['props']) && !in_array('list', $accepted, true)) {
                $this->checkObject($value, $schema, $path);
            }elseif(isset($schema['items'])) {
                $this->checkList($value, $schema, $path);
            }
        }

        if(!in_array($shape, ['object', 'list', 'empty'], true) && isset($schema['enum'])) $this->checkEnum($value, $schema, $path);
    }

    protected function checkString(string $value, array $schema, string $path): void
    {
        // 문자열도 받는 값(콜백 이름 등)은 string_ref 정의로
        if(isset($schema['string_ref']) && isset($this->definitions[$schema['string_ref']])) {
            $schema = $this->mergeSchema($schema, $this->definitions[$schema['string_ref']]);
        }

        $type = $schema['type'] ?? 'mixed';
        if($type === 'field' && $value !== '' && !preg_match('/^[A-Za-z0-9_.]+$/D', $value)) {
            $this->addIssue('error', $path, "invalid field name '{$value}'");
        }
        if($type === 'rules') $this->checkRules($value, $path);
        elseif(!in_array($this->context['kind'] ?? 'route', ['route', 'nav', 'public'], true)) $this->checkText($value, $path);

        // 목록을 문자열로 받는 값 ("a|b") — 원소 schema 로
        if(isset($schema['items']) && in_array('string', $schema['accepts'] ?? [], true) && ($schema['type'] ?? '') === 'list') {
            if($value === '') return;
            $separator = $schema['separator'] ?? '|';
            foreach (array_filter(explode($separator, $value), 'strlen') as $part) $this->checkValue(trim($part), ['ref' => $schema['items']], $path);
            return;
        }

        if(isset($schema['pattern']) && $value !== '' && !preg_match('~'.$schema['pattern'].'~D', $value)) {
            $this->addIssue('error', $path, (!empty($schema['structure']) ? 'structure value' : 'value')." '{$value}' does not match {$schema['pattern']}");
        }

        if(isset($schema['callable']) && $value !== '') $this->checkCallable($value, $schema['callable'], $path);
        if(!empty($schema['same_config']) && $value !== '' && !isset($this->context['fields'][$value])) {
            $this->addIssue('error', $path, "field '{$value}' is not in this config");
        }
        if(isset($schema['config_ref']) && $value !== '') $this->checkConfigRef($value, $schema['config_ref'], $path);
        if(!empty($schema['method_ref']) && $value !== '') {
            $methods = array_map('strval', array_keys($this->context['route']['methods'] ?? []));
            if(!in_array($value, $methods, true)) {
                $this->addIssue(preg_match('/\.allows\[\d+\]$/', $path) ? 'warning' : 'error', $path, "method '{$value}' is not in methods");
            }
        }
        if(!empty($schema['route_ref']) && $value !== '') {
            $routes = $this->config['route_config'] ?? [];
            if(!isset($routes[$value]) && !isset($routes[strtolower($value)])) $this->addIssue('error', $path, "class '{$value}' has no route_config entry");
        }
        if(isset($schema['token_ref']) && $value !== '' && !is_theme_token($schema['token_ref'], $value)) {
            $this->addIssue('error', $path, "'{$value}' is not a {$schema['token_ref']} token: ".implode(', ', array_keys(THEME_TOKENS[$schema['token_ref']] ?? [])));
        }
        if(isset($schema['url_ref']) && $value !== '' && !is_block_url($value, $schema['url_ref'])) {
            $this->addIssue('error', $path, "'{$value}' is not allowed as ".($schema['url_ref'] === 'image' ? 'an image address: http(s) or a path starting with /' : 'a link: http(s), mailto:, tel:, a path starting with / or #id'));
        }
        if(!empty($schema['component_ref']) && $value !== '' && !isset($this->components[$value])) {
            $this->addIssue('error', $path, "component '{$value}' is not registered");
        }
    }

    protected function checkEnum($value, array $schema, string $path): void
    {
        if(in_array($value, $schema['enum'], true)) return;
        $legacy = $schema['legacy'] ?? [];
        if(is_string($value) && isset($legacy[$value])) {
            $this->addIssue('warning', $path, "legacy value '{$value}' - use '{$legacy[$value]}' (the loader converts it)");
            return;
        }
        $shown = is_scalar($value) ? var_export($value, true) : gettype($value);
        $this->addIssue('error', $path, (!empty($schema['structure']) ? 'structure value' : 'value')." {$shown} is not one of: ".implode(', ', array_map(function ($v) { return var_export($v, true); }, $schema['enum'])));
    }

    protected function checkObject(array $value, array $schema, string $path): void
    {
        $props = $schema['props'] ?? [];

        foreach ($props as $key => $prop) {
            if(!empty($prop['required']) && !array_key_exists($key, $value)) $this->addIssue('error', $this->join($path, $key), 'required key is missing');
        }
        if(!empty($schema['not_empty']) && $value === []) $this->addIssue('error', $path, 'must not be empty');

        foreach ($value as $key => $item) {
            $keyPath = $this->join($path, (string)$key);
            if(in_array($key, $schema['generated_keys'] ?? [], true)) {
                $this->addIssue('warning', $keyPath, 'generated key - do not set it in config');
                continue;
            }
            if(isset($props[$key])) {
                if(!empty($props[$key]['generated'])) $this->addIssue('warning', $keyPath, 'generated key - do not set it in config');
                $this->checkPropValue($item, $props[$key], $keyPath, (string)$key);
                continue;
            }
            if(isset($schema['values']) || !empty($schema['open']) || isset($schema['key_ref']) || isset($schema['key_pattern'])) {
                $this->checkMapKey((string)$key, $schema, $keyPath);
                if(isset($schema['values'])) $this->checkPropValue($item, is_array($schema['values']) ? $schema['values'] : ['ref' => $schema['values']], $keyPath, (string)$key);
                continue;
            }
            $this->addIssue('error', $keyPath, 'unknown key');
        }

        // 메뉴: method 는 그 class 의 route methods 에 있어야 한다 ('' 와 index 는 baseMethod)
        if(isset($props['method']['route_method_ref']) && is_string($value['class'] ?? null) && $value['class'] !== '' && is_string($value['method'] ?? null) && !in_array($value['method'], ['', 'index'], true)) {
            $routes = $this->config['route_config'] ?? [];
            $route = $routes[$value['class']] ?? $routes[strtolower($value['class'])] ?? null;
            if(is_array($route) && !array_key_exists($value['method'], $route['methods'] ?? [])) {
                $this->addIssue('error', $this->join($path, 'method'), "method '{$value['method']}' is not in route_config[{$value['class']}].methods");
            }
        }

        // 선택지: method 가 부르는 이름인 종류만. api 의 method 는 HTTP 메서드다
        if(isset($props['option_type'], $props['option_data']) && is_string($value['option_type'] ?? null)) {
            $kind = ['method' => 'controller_methods', 'model' => 'model_methods', 'custom' => 'functions', 'script' => 'screen_functions'][$value['option_type']] ?? '';
            $key = $kind === 'screen_functions' && !isset($value['option_data']['method']) ? 'function' : 'method';
            $method = $value['option_data'][$key] ?? '';
            if($kind !== '' && is_string($method) && $method !== '') $this->checkCallable($method, $kind, $this->join($path, "option_data.{$key}"));
            $this->checkOptionSource($value, $path);
            if($value['option_type'] === 'api') $this->checkOptionRequest($value['option_data'] ?? [], $this->join($path, 'option_data'));
            if($value['option_type'] === 'script') $this->checkFunctionParams($value['option_data']['params'] ?? null, $this->join($path, 'option_data.params'));
        }
        // 화면 함수와 함께 적는 params: 콜백·render, onclick, 버튼
        if(isset($props['params']) && (isset($props['callback']) || isset($props['kind']) || isset($props['action']))) $this->checkFunctionParams($value['params'] ?? null, $this->join($path, 'params'));
        if(isset($props['action'], $props['params']) && is_string($value['text'] ?? null)) $this->checkText($value['text'], $this->join($path, 'text'));

        // tabs 레이아웃: 칸의 tab 은 탭 정의에 있어야 한다 (없으면 화면은 error 로그 후 첫 탭에 넣음)
        if(isset($value['tab']) && is_string($value['tab']) && $value['tab'] !== '' && $this->context['tabs'] !== null && isset($props['tab'])) {
            if(!in_array($value['tab'], $this->context['tabs'], true)) $this->addIssue('error', $this->join($path, 'tab'), "tab '{$value['tab']}' is not in tabs config");
        }
    }

    protected function checkPropValue($value, array $prop, string $path, string $key): void
    {
        // 메서드 설정 안의 값(widgets)은 그 메서드의 category 에 따라 달라진다
        if(($prop['ref'] ?? '') === 'method_entry') {
            $this->context['method'] = is_array($value) ? $value : [];
            $this->context['methodName'] = $key;
            $this->checkAccess($this->context['method'], $this->join($path, 'access'));
            $this->checkSeoBind($this->context['method'], $this->join($path, 'seo.bind'));
            $this->checkSections($this->context['method'], $path);
            $this->checkScreenPlatform($this->context['method'], $key, $path);
            $properties = $this->context['method']['properties'] ?? [];
            if(is_array($properties) && !empty($properties['isComments'])) $this->checkCommentTarget($this->context['routeClass'], $properties['commentApi'] ?? '', $this->join($path, 'properties.commentApi'));
        }
        if(in_array($key, ['href', 'sample_file'], true)) $this->checkLink($value, $path);
        // 화면 JS 가 이 JSON 의 ' 를 모두 " 로 바꿔 읽는다. 값에 ' 가 있으면 다른 함수 이름이나 주소가 될 수 있다
        if($key === 'change_after' && strpos((string)json_encode($value, JSON_UNESCAPED_UNICODE), "'") !== false) {
            $this->addIssue('warning', $path, "must not contain ' - the screen reads it as the end of a value", ['unlisted' => true]);
        }
        $this->checkValue($value, $prop, $path);
    }

    /** 사용자 페이지만 읽는 키: access(화면을 누가 여는지)·seo (값의 모양은 schema 가 본다). 읽는 플랫폼은 get_route_access() 로 적지 않은 화면을 회원에게만 연다 */
    protected function checkAccess(array $method, string $path): void
    {
        if(!in_array($this->flag, self::ACCESS_PLATFORMS, true)) {
            if(array_key_exists('access', $method)) $this->addIssue('error', $path, "access is not read on '{$this->flag}' - menu permissions decide who opens the screen");
            if(array_key_exists('seo', $method)) $this->addIssue('error', preg_replace('/access$/', 'seo', $path), "seo is not read on '{$this->flag}'");
            return;
        }
        if(!array_key_exists('access', $method)) {
            $isLegacy = ($this->context['route']['properties']['allowNoLogin'] ?? false) === true;
            $this->addIssue('warning', $path, $isLegacy ? "legacy allowNoLogin opens this screen to everyone - write access: 'public'" : 'access is missing - only logged-in members can open this screen');
        }elseif($method['access'] === []) {
            $this->addIssue('error', $path, 'must not be empty - nobody can open this screen');
        }
    }

    protected function checkMapKey(string $key, array $schema, string $path): void
    {
        $pattern = $schema['key_pattern'] ?? null;
        if(isset($schema['key_ref'])) $pattern = $this->definitions[$schema['key_ref']]['pattern'] ?? $pattern;
        if($pattern !== null && !preg_match('~'.$pattern.'~D', $key)) {
            $this->addIssue('error', $path, "key '{$key}' does not match {$pattern}");
        }
        if(isset($schema['deny_key_pattern']) && preg_match('~'.$schema['deny_key_pattern'].'~i', $key)) {
            $this->addIssue('error', $path, "key '{$key}' is not allowed (event handler attributes break CSP)");
        }
        // 화면 JS 가 부를 함수 이름을 읽는 속성. 이름은 option_attributes·change_after·onclick 에 적어야 목록으로 볼 수 있다
        if(isset($schema['deny_key_pattern']) && preg_match('~^data-(?:option-|change-after$|onchange$|cell-click$)~i', $key)) {
            $this->addIssue('warning', $path, "'{$key}' is written by the builder - use option_attributes, change_after or onclick", ['unlisted' => true]);
        }
        // 누르면 옮기거나 보내는 속성(data-action 은 base/js/actions.js), 주소를 읽는 속성
        if(isset($schema['deny_key_pattern']) && preg_match('~^(?:data-(?:action|href)|(?:form)?action|formmethod|(?:xlink:)?href|src|srcset|srcdoc|ping|poster|background)$~i', $key)) {
            $this->addIssue('warning', $path, "'{$key}' is not allowed - it sends a request or opens an address", ['unlisted' => true]);
        }
    }

    /** 숫자 범위 min·max */
    protected function checkRange(int $value, array $schema, string $path): void
    {
        if($value < ($schema['min'] ?? $value) || $value > ($schema['max'] ?? $value)) {
            $this->addIssue('error', $path, "value {$value} is out of range (".($schema['min'] ?? '').'..'.($schema['max'] ?? '').')');
        }
    }

    protected function checkList(array $value, array $schema, string $path): void
    {
        $items = is_array($schema['items']) ? $schema['items'] : ['ref' => $schema['items']];

        if(isset($schema['max_depth'])) {
            $this->context['depth'] = ($this->context['depth'] ?? 0) + 1;
            if($this->context['depth'] >= $schema['max_depth'] && $value !== []) {
                $this->addIssue('warning', $path, "menu deeper than {$schema['max_depth']} levels is not rendered");
            }
        }

        foreach (array_values($value) as $index => $item) {
            $itemPath = "{$path}[{$index}]";
            $this->checkValue($item, ($schema['items'] ?? null) === 'form_item' ? $this->formItemSchema($item) : $items, $itemPath);
            if(($schema['items'] ?? null) === 'form_item') $this->checkPicker($item, $itemPath);
        }
        if(($schema['items'] ?? null) === 'widget') $this->checkWidgets(array_values($value), $path);

        if(isset($schema['max_depth'])) $this->context['depth']--;
    }

    /** 폼 칸 schema: 공통 props 에 그 칸(type.subtype)을 맡은 컴포넌트의 props 를 더한다 */
    protected function formItemSchema($item): array
    {
        $schema = ['ref' => 'form_item'];
        if(!is_array($item) || !is_string($item['type'] ?? '') || !is_string($item['subtype'] ?? '')) return $schema;

        $key = ($item['type'] ?? 'text').'.'.($item['subtype'] ?? 'base');
        foreach ($this->components as $component) {
            if(isset($component['variants'][$key])) return $schema + ['props' => $component['props'] ?? []];
        }
        return $schema;
    }

    /** 레코드 고르기 칸: 고를 목록이 있고, 저장 때 검사하는 자리(기본 그룹)인지 */
    protected function checkPicker($item, string $path): void
    {
        if(!is_array($item) || !is_array($item['picker'] ?? null)) return;
        $this->checkSource($item['picker']['source'] ?? '', true, "{$path}.picker.source");
        if(is_string($item['picker']['model'] ?? null)) $this->checkCallable($item['picker']['model'], $this->modelKind(), "{$path}.picker.model");
        if(!in_array($item['group'] ?? 'base', ['', 'base'], true)) $this->addIssue('error', "{$path}.group", 'record-picker is not supported in a group');
    }

    /** 허용 목록에 있는 함수·메서드 이름인지. PHP 의 이름은 대소문자를 가리지 않고 화면 JS 의 이름은 가린다. 개발자가 적은 것은 동작하므로 warning 이고, resource_apply 는 거부한다 */
    protected function checkCallable(string $name, string $kind, string $path): void
    {
        if($this->isListed($name, $kind)) return;
        if(in_array($kind, ['onclick_kinds', 'onchange_functions'], true)) {
            $this->checkCallable($name, 'screen_functions', $path);
            return;
        }
        $this->addIssue('warning', $path, "'{$name}' is not in the allowed {$kind} - see config/extra/custom_callables.php", ['unlisted' => true]);
    }

    private function isListed(string $name, string $kind): bool
    {
        // 화면 JS 는 window[이름] 으로 찾는다
        if(in_array($kind, ['onclick_kinds', 'onchange_functions', 'screen_functions'], true)) return in_array($name, $this->callables[$kind], true);
        return in_array(strtolower($name), array_map('strtolower', $this->callables[$kind]), true);
    }

    private function modelKind(): string
    {
        return in_array($this->flag, self::ACCESS_PLATFORMS, true) ? 'web_models' : 'models';
    }

    /** 선택지가 읽는 표·모델·칸 (MY_Controller::getOptions). 값은 CI 가 이스케이프하지만 칸 이름과 글자로 적은 조건은 그대로 SQL 이 된다 */
    private function checkOptionSource(array $attributes, string $path): void
    {
        $type = $attributes['option_type'];
        $data = $attributes['option_data'] ?? [];
        if(!in_array($type, ['db', 'model', 'code'], true) || !is_array($data)) return;

        $dataPath = $this->join($path, 'option_data');
        if($type === 'db' && is_string($data['table'] ?? null)) $this->checkCallable($data['table'], 'tables', "{$dataPath}.table");
        if($type === 'model' && is_string($data['model'] ?? null)) {
            $kind = $this->modelKind();
            $name = "{$data['model']}::".(is_string($data['method'] ?? null) ? $data['method'] : '');
            if(!$this->isListed($name, $kind) && !$this->isListed("{$name}@{$this->context['config']}", $kind)) $this->checkCallable($data['model'], $kind, "{$dataPath}.model");
        }

        foreach ([$this->join($path, 'render') => $attributes['render'] ?? [], "{$dataPath}.select" => $data['select'] ?? []] as $place => $columns) {
            if(!is_array($columns)) continue;
            foreach (['id', 'text', 'add', 'extra'] as $key) {
                foreach ((array)($columns[$key] ?? []) as $column) if($column !== '') $this->checkColumn($column, "{$place}.{$key}");
            }
        }

        $params = $data['params'] ?? [];
        if($type !== 'model' || !is_array($params)) {
            $this->checkConditions($params, "{$dataPath}.params");
            return;
        }
        foreach (['where', 'whereIn', 'whereNot', 'like', 'orderBy'] as $key) $this->checkConditions($params[$key] ?? [], "{$dataPath}.params.{$key}");
        $groupBy = (array)($params['groupBy'] ?? []);
        array_walk_recursive($groupBy, function ($column) use ($dataPath) { $this->checkColumn($column, "{$dataPath}.params.groupBy"); });
        // 다른 표와 SQL 조각을 적는 자리. 필요하면 모델의 메서드로 만들고 model_methods 에 더한다
        foreach (['join', 'period', 'filter', 'orLike'] as $key) {
            if(!empty($params[$key])) $this->addIssue('warning', "{$dataPath}.params.{$key}", "'{$key}' is not allowed in params - write a model method and list it in config/extra/custom_callables.php", ['unlisted' => true]);
        }
    }

    /** option_type api: 폼을 열 때 화면이 보내는 요청. 읽기만 한다 */
    private function checkOptionRequest($data, string $path): void
    {
        if(!is_array($data)) return;
        if(!in_array(strtolower((string)json_encode($data['method'] ?? '')), ['""', '"get"'], true)) $this->addIssue('warning', "{$path}.method", 'only get is allowed - the request is sent when the form opens', ['unlisted' => true]);
        $this->checkApiPath($data['url'] ?? '', '/*', "{$path}.url");
    }

    /** 화면 함수의 params 가운데 요청의 주소가 되는 것 (setDynamicSelectOptions). url 은 그대로, add_uri 는 플랫폼 주소에 붙여 부른다 */
    private function checkFunctionParams($params, string $path): void
    {
        if(!is_array($params)) return;
        $this->checkApiPath($params['url'] ?? '', '/(?:'.preg_quote($this->flag, '~').'/)?', "{$path}.url");
        $this->checkApiPath($params['add_uri'] ?? '', '/*', "{$path}.add_uri");
    }

    /** 이 사이트 API 의 목록(api/{클래스})이나 선택지(api/{클래스}/options). 다른 사이트, 화면(로그아웃), 저장·내보내기 같은 다른 함수는 받지 않는다 */
    private function checkApiPath($value, string $prefix, string $path): void
    {
        if($value === '' || (is_string($value) && preg_match('~^'.$prefix.'api/[A-Za-z][A-Za-z0-9_]*(?:/options)?$~D', $value))) return;
        $this->addIssue('warning', $path, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)." is not allowed as a request address: api/{class} or api/{class}/options of this site", ['unlisted' => true]);
    }

    /** 누르면 여는 주소. url_ref 의 link 규칙이고, 이미 쓰던 '/' 없는 경로도 받는다 */
    private function checkLink($value, string $path): void
    {
        if(!$value) return;
        if(is_string($value) && strpos($value, '"') === false && (is_block_url($value) || (strpos($value, ':') === false && is_block_url('/'.$value)))) return;
        $this->addIssue('warning', $path, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).' is not allowed as a link: http(s), mailto:, tel:, a path of this site or #id', ['unlisted' => true]);
    }

    /** 폼·목록의 글자는 이스케이프 없이 HTML 이나 속성이 된다. 태그나 " 로 요청을 보내는 속성(data-option-*)을 만들 수 있다. 속성 없는 꾸밈 태그는 받는다 */
    private function checkText(string $value, string $path): void
    {
        // form_attributes 의 " 는 빌더가 ' 로 바꾼다
        $isBody = preg_match('/\.form_attributes\.|\.(?:form_text|line|text)$/D', $path) === 1;
        if(preg_match('~<(?!/?(?:br|b|strong|em|i|u|small|p|span|ul|ol|li) ?/?>)[a-z/!?]~i', $value) || (!$isBody && strpos($value, '"') !== false)) {
            $this->addIssue('warning', $path, 'becomes HTML as it is - only tags without attributes are allowed'.($isBody ? '' : ', and no "'), ['unlisted' => true]);
        }
    }

    /** {칸: 값} 또는 그 목록. 칸 뒤에 비교 기호를 붙일 수 있다 */
    private function checkConditions($conditions, string $path): void
    {
        if(!is_array($conditions)) {
            $this->addIssue('warning', $path, 'must be {column: value} - text becomes SQL as it is', ['unlisted' => true]);
            return;
        }
        foreach ($conditions as $column => $value) {
            if(is_int($column) && is_array($value)) $this->checkConditions($value, $path);
            else $this->checkColumn(preg_replace('/\s*(?:[<>!]?=|<>|[<>])$/D', '', (string)$column), $path);
        }
    }

    private function checkColumn($column, string $path): void
    {
        if(!is_string($column) || !preg_match('/^(?:[A-Za-z_][A-Za-z0-9_]*\.)?([A-Za-z_][A-Za-z0-9_]*)$/D', $column, $m)) {
            $this->addIssue('warning', $path, (is_string($column) ? "'{$column}'" : gettype($column)).' is not a plain column name - it becomes SQL as it is', ['unlisted' => true]);
        }elseif(Public_reader::isClosedField($m[1])) {
            $this->addIssue('warning', $path, "'{$column}' looks like personal or secret data", ['unlisted' => true]);
        }
    }

    /** 허용 목록에 있는 검사 규칙인지. CI 는 모르는 규칙과 같은 이름의 PHP 함수를 요청 값으로 부른다. 부를 것이 없는 이름(오타)은 채운 값을 늘 거부하므로 error */
    protected function checkRuleName(string $name, string $path): void
    {
        if(in_array($name, $this->callables['rules'], true)) return;
        if(isset($this->config['regexp'][$name]) && !function_exists($name)) return;
        // 클래스가 이미 불려 있는지에 따라 답이 달라지지 않게 여기서 부른다. 대소문자가 다른 이름(Required)은 CI 가 빈 값에서 건너뛰어 맞는 규칙이 아니다
        require_once BASEPATH.'libraries/Form_validation.php';
        require_once APPPATH.'libraries/MY_Form_validation.php';
        $runs = strpos($name, 'callback_') === 0 || function_exists($name) || in_array($name, get_class_methods('MY_Form_validation'), true);
        $this->addIssue($runs ? 'warning' : 'error', $path, "'{$name}' is not in the allowed rules - see config/extra/custom_callables.php", ['unlisted' => true]);
    }

    /** 칸 rules: 허용 목록의 규칙 이름, required_mod[...] 의 mode, matches·password_matches 의 필드 */
    protected function checkRules(string $rules, string $path): void
    {
        if($rules === '') return;
        foreach (preg_split('/\|(?![^\[]*\])/', $rules) ?: [''] as $rule) {
            // 줄바꿈은 받지 않는다. CI 의 정규식은 줄마다 찾으므로 do_nothing[(줄바꿈)phpversion[x] 를 phpversion 으로 읽는다
            if(!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)(?:\[(.*)\])?$/D', $rule, $m)) {
                $this->addIssue('error', $path, "invalid rule '{$rule}'");
                continue;
            }
            $this->checkRuleName($m[1], $path);
            $param = $m[2] ?? '';
            if(isset(self::RULE_TARGETS[$m[1]])) {
                if(preg_match(self::RULE_TARGETS[$m[1]], $param, $target)) $this->checkCallable($target[1], 'rule_columns', $path);
                else $this->addIssue('warning', $path, "{$m[1]}[{$param}]: must name a table and a column", ['unlisted' => true]);
            }
            if($m[1] === 'required_mod') {
                foreach (explode('|', $param) as $mode) $this->checkValue($mode, ['ref' => 'mode'], "{$path}:required_mod");
            }
            if(in_array($m[1], ['matches', 'password_matches'], true) && $param !== '' && !isset($this->context['fields'][$param])) {
                $this->addIssue('error', $path, "{$m[1]}[{$param}]: field '{$param}' is not in this config");
            }
        }
    }

    /** formConfig·filterConfig 등이 가리키는 {kind}_{값}_config 가 있는지 */
    protected function checkConfigRef(string $value, array $kinds, string $path): void
    {
        foreach ($kinds as $kind) {
            if(isset($this->config["{$kind}_{$value}_config"])) return;
        }
        $this->addIssue('error', $path, "no config for '{$value}' (".implode(' | ', array_map(function ($kind) use ($value) { return "{$kind}_{$value}_config"; }, $kinds)).')');
    }

    protected function join(string $path, string $key): string
    {
        return $path === '' ? $key : "{$path}.{$key}";
    }

    protected function addIssue(string $level, string $path, string $message, array $extra = []): void
    {
        $this->issues[] = ['level' => $level, 'config' => $this->context['config'] ?? '', 'path' => $path, 'message' => $message] + $extra;
    }

    /** 사람이 읽는 한 줄 */
    public static function format(array $issue): string
    {
        return sprintf('%-7s %s%s: %s', $issue['level'], $issue['config'], $issue['path'] !== '' ? ' '.$issue['path'] : '', $issue['message']);
    }
}
