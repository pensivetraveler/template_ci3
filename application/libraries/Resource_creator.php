<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Page_creator.php';

/**
 * JSON 으로 받은 새 리소스의 통합형 설정 파일과 컨트롤러 뼈대 (빌더-291, docs/builder/resources.md 16장). module/cli resource_create 가 쓴다.
 * 이름(Page_creator)과 접근을 보고, 값의 검사는 Resource_applier::planNew(), 쓰기는 write() 다. 못 만들면 RuntimeException.
 * JSON 의 글자는 컨트롤러에 들어가지 않는다. 표·모델·API 는 만들지 않는다.
 */
class Resource_creator
{
    /** 처음에 web 화면을 여는 등급. 관리자 화면은 메뉴의 isSuper 가 같은 일을 한다 */
    private const CLOSED = ['USR000'];
    /** 바탕 클래스(MY_Builder_WEB)에 함수가 있는 화면 */
    private const BASE_SCREENS = ['index', 'list', 'view', 'add', 'edit', 'excel', 'blank'];

    private Resource_loader $loader;
    private Resource_applier $applier;
    private Page_creator $names;
    private CI_Config $config;

    public function __construct(Resource_loader $loader, Resource_converter $converter, CI_Config $config, array $routes)
    {
        $this->loader = $loader;
        $this->applier = new Resource_applier($loader, $converter, $config);
        $this->names = new Page_creator($loader, $converter, $config, $routes);
        $this->config = $config;
    }

    /**
     * 통합형을 넣기(loadMergedResources) 전의 설정에서 부른다
     * @return array Resource_applier::plan() 과 같고, 접근을 닫은 뒤의 값이 resource 에 있다
     */
    public function plan(string $flag, string $class, array $resource): array
    {
        if(!Resource_applier::isScreenPlatform($flag)) throw new RuntimeException("a resource can be created only in a platform with screens (admin, web), not in {$flag}");
        Resource_applier::requireResourceShape($resource);
        $methods = $resource['route']['methods'] ?? null;
        if(!is_array($methods) || !count($methods)) throw new RuntimeException('route.methods: at least one screen is required');

        $original = $this->config->config;
        try {
            $this->loader->loadMergedResources($flag);
            $reason = $this->names->findNameProblem($class, $flag) ?: $this->findUse($flag, $class) ?: $this->findSettingProblem($class, $resource);
            $menus = $this->config->item("{$flag}_nav_menu") ?: [];
        } finally {
            $this->config->config = $original;
        }
        if($reason !== '') throw new RuntimeException("cannot use the name '{$class}': {$reason}");

        // 화면인 메뉴를 상위로 적으면 그 메뉴가 묶음이 되어 링크가 사라진다
        $parent = $resource['nav']['parent'] ?? null;
        if($parent !== null && empty($this->findMenu($menus, $parent)['subMenu'])) throw new RuntimeException('nav.parent: no such group in the menu (an item with subMenu)');

        $closed = [];
        $resource = $this->closeAccess($flag, $class, $resource, $closed);
        $plan = $this->applier->planNew($flag, $class, $resource);
        $plan['access'] = array_merge($closed, $plan['access']);
        $plan['resource'] = $resource;
        $api = $this->findApi($class);
        if($api !== '') $plan['access'][] = "{$api} already exists - this command does not close it, and it will read the form and list of this resource";

        $name = ucfirst($class);
        // 컨트롤러를 먼저 놓는다. 설정이 없는 컨트롤러는 화면을 열지 않는다
        $plan['files'] = [APPPATH."controllers/{$flag}/{$name}.php" => ['before' => null, 'after' => $this->controllerCode($flag, $class, $methods)]] + $plan['files'];
        return $plan;
    }

    /** 메뉴를 넣을 때(Resource_loader::insertNavChild) 이 이름으로 고르는 항목. 같은 이름이 여럿이면 앞의 것이다 */
    private function findMenu(array $menus, $name): ?array
    {
        foreach ($menus as $menu) {
            if(in_array($name, [$menu['title'] ?? null, $menu['class'] ?? null], true)) return $menu;
            $found = is_array($menu['subMenu'] ?? null) ? $this->findMenu($menu['subMenu'], $name) : null;
            if($found !== null) return $found;
        }
        return null;
    }

    /** 이 이름의 API 컨트롤러 파일. 없으면 '' */
    private function findApi(string $class): string
    {
        foreach (glob(APPPATH.'controllers/api/*.php') ?: [] as $file) if(strtolower(basename($file, '.php')) === strtolower($class)) return str_replace(APPPATH, 'application/', $file);
        return '';
    }

    /** @param array $plan plan() 의 값 */
    public function write(array $plan): void
    {
        $this->applier->write($plan['files']);
    }

    /* --------------------------------------------------------------- */
    /* 이름                                                              */
    /* --------------------------------------------------------------- */

    /** 메뉴나 다른 화면이 이미 이 이름을 가리키는지. 만드는 순간 그 메뉴의 권한이나 그 화면으로 열린다 */
    private function findUse(string $flag, string $class): string
    {
        $isSame = function (string $value) use ($class): bool { return strtolower($value) === strtolower($class); };
        $problem = '';
        $walk = function (array $values, array $keys, string $place) use (&$walk, &$problem, $isSame): void {
            foreach ($values as $key => $value) {
                if(is_array($value)) $walk($value, $keys, $place);
                // 주소(/class/method)와 모달의 source(class/method)는 첫 조각이 리소스다
                elseif(is_string($value) && in_array($key, $keys, true) && $isSame(preg_split('~[/?#]~', ltrim($value, '/'))[0])) $problem = $problem ?: "{$place} already uses it";
            }
        };
        $walk($this->config->item("{$flag}_nav_menu") ?: [], ['class'], "the menu ({$flag}_nav_menu)");
        if($flag === 'web') $walk($this->config->item('web_nav_config') ?: [], ['url'], 'the menu (web_nav_config)');
        $walk($this->config->item('route_config') ?: [], ['resource', 'source'], 'a screen (route_config)');
        return $problem;
    }

    /** 설정 이름({kind}_{class}_{method}_config)이 다른 리소스의 것과 겹치는지. board + list 와 board_list 는 같은 이름이 된다 */
    private function findSettingProblem(string $class, array $resource): string
    {
        $written = array_keys($this->loader->splitResource($class, array_map('strval', array_keys($resource['route']['methods'])))[1]);
        if(count($written)) return "the setting {$written[0]} already exists";

        $new = array_keys($this->loader->mergedConfigKeys($class, $resource));
        foreach ($this->config->item('route_config') ?: [] as $other => $route) {
            foreach (array_keys($route['methods'] ?? []) as $method) {
                foreach (Resource_loader::ENTITY_KINDS as $kind) {
                    $shared = array_intersect($new, $this->loader->entityConfigNames($kind, (string)$other, (string)$method));
                    if(count($shared)) return "the screen {$other}/{$method} would read its setting ".reset($shared);
                }
            }
        }
        return '';
    }

    /* --------------------------------------------------------------- */
    /* 접근                                                              */
    /* --------------------------------------------------------------- */

    /** 시스템 관리자만 열게 바꾼다. JSON 의 접근은 따르지 않고 무엇을 바꾸었는지 $lines 에 적는다 */
    private function closeAccess(string $flag, string $class, array $resource, array &$lines): array
    {
        $isWeb = in_array($flag, Resource_checker::ACCESS_PLATFORMS, true);
        $note = function (string $path, $asked, $written) use (&$lines): void {
            $lines[] = "{$path}: the JSON ".($asked === null ? 'does not say it' : 'asks for '.Resource_applier::short($asked)).' - written as '.Resource_applier::short($written);
        };

        $route = $resource['route'];
        if($isWeb) {
            foreach ($route['methods'] as $method => $config) {
                if(!is_array($config) || ($config['access'] ?? null) === self::CLOSED) continue;
                $note('route.methods.'.Resource_applier::printable((string)$method).'.access', $config['access'] ?? null, self::CLOSED);
                $route['methods'][$method]['access'] = self::CLOSED;
            }
        }
        // 로그인 화면(subtype auth)은 적지 않아도 기본값이 열려 있다
        $asked = $route['properties']['allowNoLogin'] ?? null;
        if($asked !== false && ($asked !== null || !$isWeb && $this->isOpenByDefault($route))) {
            if(!is_array($route['properties'] ?? [])) throw new RuntimeException('route.properties: must be an array');
            $note('route.properties.allowNoLogin', $asked, false);
            $route['properties']['allowNoLogin'] = false;
        }
        $resource['route'] = $route;

        if(isset($resource['nav'])) $resource['nav'] = $this->closeMenu($class, $resource['nav'], $note);
        return $resource;
    }

    private function isOpenByDefault(array $route): bool
    {
        $type = is_string($route['type'] ?? null) ? $route['type'] : 'base';
        $subtype = is_string($route['subtype'] ?? null) ? $route['subtype'] : 'base';
        foreach (["route_{$type}_{$subtype}_config", "route_{$type}_base_config", 'route_base_config'] as $name) {
            $value = $this->config->item($name)['properties']['allowNoLogin'] ?? null;
            if($value !== null) return (bool)$value;
        }
        return false;
    }

    /** 메뉴 항목. 다른 class 나 하위 메뉴를 적으면 이미 있는 화면의 메뉴와 권한이 바뀌고, 빈 class 는 이 리소스를 가리키지 않게 하므로 키가 있으면 거부한다 */
    private function closeMenu(string $class, array $nav, callable $note): array
    {
        foreach (['class', 'subMenu'] as $key) if(array_key_exists($key, $nav)) throw new RuntimeException("nav.{$key}: leave it out - the menu of a new resource points only to {$class}");
        foreach (['isSuper' => true, 'isAuth' => true] as $key => $closed) {
            // isAuth 는 적지 않으면 true 다
            if(($nav[$key] ?? $key === 'isAuth') === $closed) continue;
            $note("nav.{$key}", $nav[$key] ?? null, $closed);
            $nav[$key] = $closed;
        }
        return $nav;
    }

    /* --------------------------------------------------------------- */
    /* 컨트롤러와 다음에 할 일                                             */
    /* --------------------------------------------------------------- */

    /** 이름은 findNameProblem() 을 지난 것이다. 블록만 있는 사용자 페이지는 API 주소를 쓰지 않는다 */
    private function controllerCode(string $flag, string $class, array $methods): string
    {
        $isPage = $flag === 'web' && !count(array_filter($methods, function ($config): bool { return ($config['category'] ?? '') !== 'blank'; }));
        // 제목은 화면을 그릴 때 메뉴에서 읽는다. JSON 의 글자(nav.title)를 코드에 적지 않는다
        $body = $isPage ? '' : "    protected bool \$isMenuTitle = true;\n\n    public function __construct()\n    {\n        parent::__construct();\n\n"
            ."        \$this->addJsVars([\n            'API_URI' => \$this->apiUri.'{$class}',\n            'API_PARAMS' => [\n            ]\n        ]);\n    }\n";
        return Page_creator::controllerCode($flag, $class, $body);
    }

    /**
     * 만든 뒤 사람이 할 일
     * @param array $plan plan() 의 값
     * @return string[]
     */
    public function findNextSteps(string $flag, string $class, array $plan): array
    {
        $resource = $plan['resource'];
        $name = ucfirst($class);
        $steps = [];

        $models = array_unique(array_filter([$resource['model'] ?? '', $resource['public']['model'] ?? '']));
        foreach ($models as $model) if(!is_file(APPPATH."models/{$model}.php")) $steps[] = "모델이 없다: application/models/{$model}.php 와 그 표(docs/migrations)를 만든다";
        $api = $this->findApi($class);
        $needsApi = false;
        foreach ($resource['route']['methods'] as $method => $config) {
            $needsApi = $needsApi || in_array($config['category'] ?? '', ['list', 'form', 'view', 'excel'], true);
            $hasScreen = in_array($method, self::BASE_SCREENS, true) || !empty($config['widgets']) || !empty($config['properties']['perform']) || !empty($config['properties']['redirectUri']);
            if(!$hasScreen) $steps[] = "화면 함수가 없다: application/controllers/{$flag}/{$name}.php 에 {$method}() 를 더한다";
        }
        if($api !== '') $steps[] = "이미 있는 {$api} 가 ".'이 설정의 칸으로 받는 값을 정한다. 칸을 확인한다';
        elseif($needsApi) $steps[] = "목록·폼·상세의 API 가 없다: application/controllers/api/{$name}.php 를 만든다. 표와 모델도 있어야 한다";

        if(in_array($flag, Resource_checker::ACCESS_PLATFORMS, true)) $steps[] = "지금은 시스템 관리자(USR000)만 연다. 열려면 resources/{$class}.php 의 'access' 를 바꾼다";
        elseif(isset($resource['nav'])) $steps[] = "지금은 시스템 관리자(USR000)만 연다. 열려면 resources/{$class}.php 의 nav 에서 'isSuper' 를 지우고, 메뉴 관리에서 메뉴를 맞춘 뒤 권한을 준다(먼저 맞추었으면 메뉴 관리에서도 최고관리자 전용을 끈다)";
        else $steps[] = "메뉴가 없어 시스템 관리자(USR000)만 연다. 열려면 resources/{$class}.php 에 'nav' 를 적고, 메뉴 관리에서 메뉴를 맞춘 뒤 권한을 준다";
        return $steps;
    }
}
