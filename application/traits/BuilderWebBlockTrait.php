<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/builder/builder_widget_helper.php';

/**
 * 메서드 설정의 widgets: 여러 블록을 칸 배치로 그린다 (MY_Builder_WEB, docs/builder/components.md 7장)
 *
 *   'widgets' => [
 *       ['id' => 'k3f9a2x', 'component' => 'block.list', 'colspan' => 8, 'settings' => ['resource' => 'articles', 'limit' => 5]],
 *   ]
 *
 * 블록 하나는 "그 리소스 화면의 설정"으로 준비한다. withBlock() 이 router 의 class·method 와 routeConfig·methodConfig·pageAuth 등을
 * 그 블록의 값으로 바꾸고 목록·폼·상세의 기존 준비 함수를 부른 뒤 되돌린다. widgets 가 없는 화면은 이 코드를 지나지 않는다.
 *
 * 블록 종류(준비 코드)와 뷰는 정의 파일의 kind·render.view 가 정한다. 화면 설정은 컴포넌트 이름으로 정의를 고를 뿐이고, 정의에 없는 이름은 그리지 않는다.
 *
 * 권한: 다른 리소스(settings.resource)의 블록은 그 리소스 메뉴의 권한을 여기서 따로 본다. 없으면 HTML 도 common.WIDGETS 도 만들지 않는다.
 * API 쪽 권한 검사(BuilderApiPermissionTrait)는 이것과 상관없이 요청마다 한다.
 */
trait BuilderWebBlockTrait
{
    /** settings 에서 메서드 설정 properties 로 넘기는 키 */
    protected array $blockPropertyKeys = [
        'fields', 'paging', 'limit', 'isCheckbox', 'isRowNumber', 'formExist', 'formConfig', 'formSubType', 'formStyle', 'viewConfig', 'tabsConfig', 'checkOwner', 'commentApi',
    ];

    /** 블록마다 따로 갖는 컨트롤러 값 (withBlock) */
    protected array $blockStateKeys = [
        'routeConfig', 'methodConfig', 'allowedMethods', 'href', 'pageAuth', 'formExist', 'listForm',
        'listColumns', 'filterConfig', 'formColumns', 'viewColumns',
    ];

    /** 이 화면에 그릴 블록 [id => 블록] (권한이 없거나 설정이 틀린 것은 빠져 있음) */
    protected array $blocks = [];

    protected function hasWidgets(): bool
    {
        return !empty($this->methodConfig['widgets']) && is_array($this->methodConfig['widgets']);
    }

    /** 블록을 골라 설정(common.WIDGETS)을 만든다. setJSVariables() 가 부른다 */
    protected function setupBlocks(): void
    {
        $widgets = array_values(array_filter($this->methodConfig['widgets'], 'is_array'));

        $sections = get_widget_sections($this->methodConfig['sections'] ?? []);
        $ids = array_column($widgets, 'component', 'id');
        foreach ($widgets as $widget) {
            // 다른 블록에 딸린 옆 폼·모달 상세 등이 쓰는 이름 (blockWidgetId)
            if(preg_match('/^(.+)-([a-z]+)$/', (string)($widget['id'] ?? ''), $m) && in_array($m[2], $this->getBlockDefinition($ids[$m[1]] ?? '')['children'] ?? [], true)) {
                $this->skipBlock("widget id '{$widget['id']}' is taken by '{$m[1]}'");
                continue;
            }
            $section = get_widget_section_id($widget, $sections);
            if($section === null) {
                $this->skipBlock('a widget points to a section that is not in sections');
                continue;
            }
            $block = $this->resolveBlock($this->inheritListResource($widget, $widgets));
            if($block === null) continue;
            $block += ['section' => $section, 'columnClass' => get_widget_column_class($widget)];
            $this->blocks[$block['id']] = $this->withBlock($block, function () use ($block) {
                $this->addBlockVars($block);
            });
        }

        // 목록 ↔ 검색 폼: 그려지는 검색 폼만 잇는다
        foreach ($this->blocks as $id => $block) {
            $filter = $block['settings']['filter'] ?? '';
            if($block['kind'] === 'list' && is_string($filter) && ($this->blocks[$filter]['kind'] ?? '') === 'filter') {
                $this->jsVars['WIDGETS'][$id]['filter'] = $filter;
            }
        }
        if(count($this->blocks)) $this->addJsVars(['WIDGETS' => $this->jsVars['WIDGETS']]);
    }

    /** resource 를 적지 않은 검색 폼은 자기를 가리키는 목록의 리소스를 쓴다 */
    protected function inheritListResource(array $widget, array $widgets): array
    {
        if(($widget['component'] ?? '') !== 'block.filter' || isset($widget['settings']['resource'])) return $widget;
        foreach ($widgets as $other) {
            if(($other['component'] ?? '') !== 'block.list' || ($other['settings']['filter'] ?? '') !== ($widget['id'] ?? null)) continue;
            $widget['settings'] = array_merge(array_intersect_key($other['settings'], array_flip(['resource', 'method'])), $widget['settings'] ?? []);
        }
        return $widget;
    }

    /**
     * widgets 항목 하나 → 준비할 블록. 설정이 틀리면 로그를 남기고, 권한이 없으면 조용히 null
     */
    protected function resolveBlock(array $widget): ?array
    {
        $id = $widget['id'] ?? '';
        $component = $widget['component'] ?? '';
        $settings = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];

        if(!$this->isWidgetId($id)) return $this->skipBlock('invalid widget id');
        if(isset($this->blocks[$id])) return $this->skipBlock("widget id '{$id}' is used twice");
        $definition = $this->getBlockDefinition($component);
        if(!isset($definition['render'])) return $this->skipBlock("widget '{$id}' has no renderable component");
        $error = get_block_definition_error($definition, PLATFORM_NAME);
        if($error !== '') return $this->skipBlock("widget '{$id}' : {$error}");
        $kind = $definition['kind'];
        if($kind === 'trigger') return $this->resolveTrigger($widget, $settings);
        if(isset(WIDGET_DATA_FIELDS[$component])) {
            $errors = get_widget_data_errors($component, $settings);
            if(count($errors)) return $this->skipBlock("widget '{$id}' settings.".key($errors).': '.reset($errors));
        }

        // 전용 관리 화면의 블록은 화면이 정해져 있다. 설정이 리소스·메서드를 바꿀 수 없다
        $screen = $definition['screen'] ?? null;
        // 정의(props)에 없는 설정은 쓰지 않는다. 검사기는 unknown key 로 알린다
        $settings = array_intersect_key($settings, ($definition['props'] ?? []) + (($definition['extends'] ?? '') === 'block._base' ? ($this->getBlockDefinition('block._base')['props'] ?? []) : []));
        if($kind === 'static') return $this->resolveStatic($id, $component, $settings, (string)($definition['prepare'] ?? ''));
        // 뷰 파일 이름의 일부가 되는 값 (view_{subtype}, form_{formSubType}_group_…)
        foreach (['subtype', 'formSubType'] as $name) {
            $value = $settings[$name] ?? '';
            if($value === '') continue;
            $enum = $definition['props'][$name]['enum'] ?? null;
            if($enum === null ? !is_string($value) || !preg_match('/^[a-z0-9_-]+$/D', $value) : !in_array($value, $enum, true)) return $this->skipBlock("widget '{$id}' settings.{$name} is not allowed");
        }
        if($screen !== null) $settings = array_merge($settings, ['resource' => $screen['resource'], 'method' => $screen['method'], 'api' => $screen['api'], 'key' => '']);

        $screenClass = $this->resourceLoader->routeKey($this->router->class);
        $resource = $settings['resource'] ?? '';
        if($resource === '' && $this->methodConfig['category'] === 'blank') return $this->skipBlock("widget '{$id}' needs settings.resource on a blank screen");
        $class = is_string($resource) && $resource !== '' ? $this->resourceLoader->routeKey($resource) : $screenClass;
        if($class === '') return $this->skipBlock("widget '{$id}' resource has no route_config entry");
        // 같은 class 의 다른 화면(system/sysCode 등)에 놓아도 자기 화면의 메뉴로 권한을 본다
        $own = $class === $screenClass && $screen === null;

        $route = $own ? $this->routeConfig : $this->getBlockRoute($class);
        if($route === null) return $this->skipBlock("widget '{$id}' resource '{$class}' has no methods");

        // 레코드 키가 있으면 수정, 없으면 등록 (componentization-review.md 5-5). 자기 리소스는 화면이 연 레코드를 쓴다
        $key = $settings['key'] ?? '';
        $hasRecord = $key !== '' || ($own && $this->isRecordScreen());
        if(in_array($kind, ['view', 'comments'], true) && !$hasRecord) return $this->skipBlock("widget '{$id}' ({$component}) needs settings.key on this screen");

        if($screen !== null) $target = isset($route['methods'][$screen['method']]) ? [$screen['method'], $this->fillMethodConfigProperties($route['methods'][$screen['method']])] : null;
        else $target = $this->findBlockMethod($kind, $component, $settings, $route, $own, $hasRecord ? 'update' : 'create');
        if($target === null) return $this->skipBlock("widget '{$id}' finds no '{$kind}' method in '{$class}'");
        [$method, $config] = $target;

        // 로그는 같은 class 라도 화면마다 메뉴가 다르다(오류 로그는 시스템 관리자만) → 지금 화면의 로그가 아니면 그 메뉴로 본다
        // 엑셀 가져오기도 자기를 가리키는 메뉴가 따로 있을 수 있다
        // 그 밖의 블록도 가리키는 화면의 메뉴가 지금 화면의 메뉴와 다르면 그 메뉴로 본다
        $ownAuth = $own && ($method === $this->blockScreenMethod() || (!in_array($kind, ['log', 'excel'], true) && $this->hasSameMenu($class, $method, $route['properties']['baseMethod'])));
        if($kind === 'log' && !$ownAuth && !$this->hasLogMenu($class, $method, $route['properties']['baseMethod'])) return null;
        $auth = $ownAuth ? $this->pageAuth : $this->getResourceAuth($class, $method, $route['properties']['baseMethod']);
        if($auth === null) return null;
        if(!($screen === null ? $this->isBlockAllowed($kind, $ownAuth, $hasRecord, $auth) : $this->canSeeScreen($class, $method, $route['properties']['baseMethod']))) return null;

        $block = [
            'id' => $id,
            'component' => $component,
            'kind' => $kind,
            'settings' => $settings,
            'screen' => $screen,
            'own' => $own,
            'key' => $key,
            'mode' => $hasRecord ? 'update' : 'create',
            'class' => $own ? $this->router->class : $class,
            'method' => $method,
            'state' => [
                'routeConfig' => $route,
                'methodConfig' => $this->applyBlockSettings($config, $settings, $component),
                'allowedMethods' => $route['properties']['allows'],
                'href' => $own ? $this->href : base_url("$this->baseUri/{$class}"),
                'pageAuth' => $auth,
                'formExist' => false,
                'listForm' => false,
                'listColumns' => [],
                'filterConfig' => [],
                'formColumns' => [],
                'viewColumns' => [],
            ],
            'identifier' => [],
        ];

        if(isset(WIDGET_DATA_FIELDS[$component])) {
            // 데이터 API 가 이 이름으로 settings 를 다시 읽는다
            $block['source'] = "{$this->router->class}/{$this->blockScreenMethod()}/{$id}";
            // 상세는 이 화면의 fragment 가 준다. 줄 수 없는 화면이면 누를 수 없게 한다
            $block['detail'] = $kind === 'calendar' && $this->hasListChild($block, 'modal')
                && in_array('modal', $this->methodConfig['layout']['allowed'] ?? [], true) && $this->isFragmentMethod($this->blockScreenMethod());
        }
        if($kind === 'stat') $block['statLink'] = $this->getStatLink($block);
        if($kind === 'comments') {
            $target = null;
            $this->withBlock($block, function () use ($id, &$target) {
                $this->setViewColumns($id);
                $target = $this->getCommentTarget();
            });
            if($target === null) return $this->skipBlock("widget '{$id}' (block.comments) needs a resource with one identifier, and settings.commentApi unless it is article_id");
        }
        if($kind === 'excel') {
            $headers = [];
            $this->withBlock($block, function () use (&$headers) {
                $headers = $this->getExcelHeaders();
            });
            if(!count($headers)) return $this->skipBlock("widget '{$id}' (block.excel-import) has no header: excel_{$class}_config or form_{$class}_config");
        }
        return $block;
    }

    /**
     * 리소스가 없는 블록(kind static). 화면을 연 사람에게 보인다.
     * 정의에 prepare 가 있으면 컨트롤러의 prepareBlock{이름}(settings, id) 이 뷰에 넘길 값을 만든다. null 이면 그리지 않는다
     */
    protected function resolveStatic(string $id, string $component, array $settings, string $prepare): ?array
    {
        $block = $this->makeScreenBlock($id, $component, 'static', $settings);
        $block['data'] = [];
        if($prepare === '') return $block;

        $function = 'prepareBlock'.str_replace('_', '', ucwords($prepare, '_'));
        if(!method_exists($this, $function)) return $this->skipBlock("widget '{$id}' ({$component}) needs {$function}() in the controller");
        $data = null;
        $this->withBlock($block, function () use ($function, $settings, $id, &$data) {
            $data = $this->$function($settings, $id);
        });
        if(!is_array($data)) {
            unset($this->jsVars['WIDGETS'][$id]);
            return null;
        }
        $block['data'] = $data;
        return $block;
    }

    /** block.repeat 의 prepare: 설정에 적은 항목. 공개 리소스의 행은 web 만 그린다 (BuilderWebPublicBlockTrait) */
    protected function prepareBlockRepeat(array $settings, string $id): ?array
    {
        if(($settings['resource'] ?? '') !== '') return $this->skipBlock("widget '{$id}' : public data is drawn on web only");
        $items = [];
        foreach (is_array($settings['items'] ?? null) ? array_filter($settings['items'], 'is_array') : [] as $item) {
            // 'lang:' 은 설정에 적은 글자에서만 번역한다. 뷰는 받은 글자를 그대로 이스케이프한다
            foreach (['title', 'text', 'alt'] as $name) $item[$name] = get_block_text($item[$name] ?? '');
            $items[] = $item;
        }
        return ['items' => $items];
    }

    /** 자기 리소스를 고르지 않는 블록의 바탕: 화면의 값을 그대로 쓴다 */
    protected function makeScreenBlock(string $id, string $component, string $kind, array $settings): array
    {
        $state = [];
        foreach ($this->blockStateKeys as $name) $state[$name] = $this->$name;
        return [
            'id' => $id,
            'component' => $component,
            'kind' => $kind,
            'settings' => $settings,
            'own' => true,
            'key' => '',
            'mode' => '',
            'class' => $this->router->class,
            'method' => $this->router->method,
            'state' => $state,
            'identifier' => $this->jsVars['IDENTIFIER'] ?? [],
        ];
    }

    /** widgets 를 적지 않은 화면(로그·엑셀·전용 관리 화면)의 블록이 이 플랫폼에서 쓸 수 없는 것인지 */
    protected function isForbiddenScreen(): bool
    {
        if(empty($this->methodConfig) || $this->hasWidgets()) return false;
        foreach ($this->getScreenWidgets() as $widget) {
            if(!is_block_allowed_on($this->getBlockDefinition($widget['component']), PLATFORM_NAME)) return true;
        }
        return false;
    }

    /** 컴포넌트 정의 (components/{이름}.php). 없으면 빈 배열 */
    protected function getBlockDefinition($component): array
    {
        return is_string($component) ? (get_builder_components()[$component] ?? []) : [];
    }

    protected function skipBlock(string $reason): ?array
    {
        log_message('error', "widgets of '{$this->router->class}/{$this->router->method}' : {$reason}");
        return null;
    }

    /** 이 화면이 레코드 하나를 열었는지 (수정·상세 화면) */
    protected function isRecordScreen(): bool
    {
        $category = $this->methodConfig['category'] ?? '';
        if($category === 'view') return true;
        return $category === 'form' && $this->getBlockMethodMode($this->blockScreenMethod(), $this->methodConfig) === 'update';
    }

    protected function blockScreenMethod(): string
    {
        return $this->router->method === 'index' ? $this->routeConfig['properties']['baseMethod'] : $this->router->method;
    }

    protected function getBlockMethodMode(string $method, array $config): string
    {
        return (string)(($config['mode'] ?? '') ?: ($this->pageAuthMethodModes[$method] ?? ''));
    }

    /** 다른 리소스의 route 설정 (기본값을 채운 것). 채우는 함수가 바꾸는 allowedMethods 는 되돌린다 */
    protected function getBlockRoute(string $class): ?array
    {
        $entry = $this->resourceLoader->routeEntry($class);
        if(empty($entry['methods']) || !is_array($entry['methods'])) return null;

        $allowedMethods = $this->allowedMethods;
        $route = $this->fillRouteConfigProperties($class, $entry);
        $this->allowedMethods = $allowedMethods;
        return $route;
    }

    /**
     * 블록이 바탕으로 삼을 화면 메서드 [이름, 기본값을 채운 설정]
     *   settings.method → (자기 리소스) 지금 화면 → 기준 메서드 → 나머지 중 종류가 맞는 첫째.
     *   폼·상세 화면이 없는 리소스(목록 옆 폼·모달 상세만 있음)는 그 목록이 쓰는 설정으로 만든다
     */
    protected function findBlockMethod(string $kind, string $component, array $settings, array $route, bool $own, string $mode): ?array
    {
        $category = ['filter' => 'list', 'log' => 'list', 'calendar' => 'list', 'chart' => 'list', 'stat' => 'list', 'comments' => 'view'][$kind] ?? $kind;
        $listType = $kind === 'log' ? 'log' : 'table';
        $methods = $route['methods'];
        $fits = function (string $name, array $config) use ($category, $listType, $mode) {
            // 엑셀 화면은 이름으로도 정한다 (route_has_excel_method 와 같음)
            if(($config['category'] ?? '') !== $category && !($category === 'excel' && $name === 'excel')) return false;
            if($category === 'list') return ($config['type'] ?? 'table') === $listType;
            if($category === 'excel') return true;
            if($category === 'view') return ($config['type'] ?? 'base') === 'base';
            return $this->getBlockMethodMode($name, $config) === $mode;
        };

        if(!empty($settings['method'])) {
            $names = [$settings['method']];
        }else{
            $names = array_merge($own ? [$this->blockScreenMethod()] : [], [$route['properties']['baseMethod']], array_keys($methods));
        }
        foreach ($names as $name) {
            if(isset($methods[$name]) && $fits((string)$name, $methods[$name])) return [(string)$name, $this->fillMethodConfigProperties($methods[$name])];
        }
        if(!empty($settings['method']) || in_array($category, ['list', 'excel'], true)) return null;

        $config = ['category' => $category, 'type' => $component === 'block.tabs' ? 'tabs' : 'base', 'subtype' => 'base'];
        foreach ($methods as $list) {
            if(($list['category'] ?? '') !== 'list') continue;
            $formConfig = ($list['properties']['formConfig'] ?? '') ?: ($list['resourceConfig'] ?? '');
            $viewConfig = $list['properties']['viewConfig'] ?? '';
            if($category === 'form') $config['resourceConfig'] = $formConfig;
            else $config += ['resourceConfig' => is_string($viewConfig) ? $viewConfig : '', 'properties' => ['formConfig' => $formConfig]];
            break;
        }
        return [$category === 'view' ? 'view' : ($mode === 'update' ? 'edit' : 'add'), $this->fillMethodConfigProperties($config)];
    }

    /** 블록 props(settings)를 그 화면 메서드 설정 위에 덮는다. 적지 않은 것은 화면 설정의 값(actions·buttons 등)을 그대로 쓴다 */
    protected function applyBlockSettings(array $config, array $settings, string $component): array
    {
        $config['widgets'] = [];
        if($component === 'block.menu-auth') {
            // 화면이 배열로 정한 버튼은 fill_config_properties() 의 false 로 꺼지지 않아 먼저 끈다
            foreach ($config['buttons'] as $name => $button) {
                if(($settings['buttons'] ?? null) === false || ($settings['buttons'][$name] ?? null) === false) $config['buttons'][$name] = false;
            }
        }
        $config = fill_config_properties(array_intersect_key($settings, array_flip(['actions', 'buttons', 'exports'])), $config);
        foreach ($this->blockPropertyKeys as $name) {
            if(array_key_exists($name, $settings)) $config['properties'][$name] = $settings[$name];
        }
        // 화면이 옆 폼을 끄며 남긴 이름(dropBlockSideForm)보다 블록이 적은 폼 설정이 먼저다
        if(array_key_exists('formConfig', $settings)) unset($config['properties']['listFormConfig']);
        if(!empty($settings['config'])) $config['resourceConfig'] = $settings['config'];
        if(!empty($settings['subtype'])) $config['subtype'] = $settings['subtype'];

        switch ($component) {
            case 'block.list' :
                $config['subtype'] = $config['properties']['plugin'] = 'datatable';
                break;
            case 'block.menu-auth' :
                // 메뉴 전체를 한 번에 보여 준다
                $config['properties']['paging'] = false;
                break;
            case 'block.filter' :
                if(!empty($settings['config'])) $config['properties']['filterConfig'] = $settings['config'];
                break;
            case 'block.log-list' :
                foreach (['display', 'badge', 'details', 'interval', 'filterConfig'] as $name) {
                    if(array_key_exists($name, $settings)) $config['properties'][$name] = $settings[$name];
                }
                break;
            case 'block.tabs' :
                $config['type'] = 'tabs';
                // form_inputs.php 는 grid 로 나눈 행만 그린다
                $config['subtype'] = 'grid';
                break;
            case 'block.form' :
                $config['type'] = 'base';
                break;
            case 'block.view' :
                // 댓글과 열람 기록은 그 화면의 설정을 물려받지 않고 블록에 적은 것만 (모달 상세·대시보드에서 저절로 켜지지 않게)
                $config['properties']['isComments'] = !empty($settings['isComments']);
                $config['properties']['readApi'] = $settings['readApi'] ?? '';
                break;
        }
        return $config;
    }

    /* --------------------------------------------------------------- */
    /* 권한                                                              */
    /* --------------------------------------------------------------- */

    /**
     * 화면 밖 리소스의 메뉴 권한(6자리). 볼 수 없으면 null. 기준은 API(checkApiPermission)와 같다:
     * 시스템 관리자 전부, isSuper 메뉴는 시스템 관리자만, 메뉴가 없으면 관리자 등급만, CACHING_MENU=false·isAuth=false 는 전부
     */
    protected function getResourceAuth(string $class, string $method, string $baseMethod): ?string
    {
        if(!$this->isLoggedIn) return null;
        if($this->isSystemAdmin) return INIT_AUTH_CHAR;

        // 이 화면을 가리키는 메뉴가 따로 있으면 그 메뉴로만 본다 (숨긴 메뉴를 같은 class 의 다른 메뉴로 대신하지 않음, setupPlatformPage 와 같음)
        $menuMethod = count($this->findPageMenus($this->fullMenuList, $method, $baseMethod, $class)) ? $method : $baseMethod;
        $find = function (array $menus) use ($class, $menuMethod, $baseMethod): array {
            return $this->findPageMenus($menus, $menuMethod, $baseMethod, $class);
        };

        // isSuper 는 저장된 메뉴(DB)에 없으므로 nav 설정에서 본다
        foreach ($find($this->config->item("{$this->flag}_nav_menu") ?: []) as $menu) {
            if(!empty($menu['isSuper'])) return null;
        }

        // 이 화면도 기준 화면도 가리키지 않는 같은 class 의 메뉴만 있으면 어느 메뉴의 권한인지 정할 수 없어 시스템 관리자만
        if(!count($find($this->fullMenuList))) return !empty($this->sessionData['is_admin']) && !$this->hasClassMenu($this->fullMenuList, $class) ? INIT_AUTH_CHAR : null;
        $visible = $find($this->menuList);
        return count($visible) ? ($visible[0]['menuAuth'] ?? INIT_AUTH_CHAR) : null;
    }

    /**
     * 같은 class 의 다른 화면(method)도 지금 화면을 연 메뉴(pageAuth 를 준 메뉴)의 권한으로 보는지. 화면을 여는 규칙(setupPlatformPage)과 같다
     *  - 그 화면의 메뉴는 자기를 가리키는 메뉴, 없으면 기준 화면의 메뉴. 지금 메뉴가 거기 있으면 같은 메뉴다
     *  - 둘 다 없으면 가려 볼 메뉴가 없어 지금 메뉴로 연다
     */
    protected function hasSameMenu(string $class, string $method, string $baseMethod): bool
    {
        // 메뉴는 가리키는 화면(method)으로 견준다. 메뉴 캐시를 쓰지 않으면(CACHING_MENU=false) menuId 가 없다
        $screenOf = function (array $menu) use ($baseMethod): string {
            return in_array($menu['method'] ?? '', ['', 'index'], true) ? $baseMethod : $menu['method'];
        };
        $find = function (string $name) use ($class, $baseMethod, $screenOf): array {
            return array_map($screenOf, $this->findPageMenus($this->fullMenuList, $name, $baseMethod, $class) ?: $this->findPageMenus($this->fullMenuList, $baseMethod, $baseMethod, $class));
        };
        $target = $find($method);
        if(!count($target)) return true;
        // 시스템 관리자·로그인 전 화면은 연 메뉴가 없을 수 있다
        return empty($this->currentMenu) ? $target === $find($this->blockScreenMethod()) : in_array($screenOf($this->currentMenu), $target, true);
    }

    protected function hasClassMenu(array $menus, string $class): bool
    {
        foreach ($menus as $menu) {
            if(strcasecmp((string)($menu['class'] ?? ''), $class) === 0) return true;
            if(!empty($menu['subMenu']) && $this->hasClassMenu($menu['subMenu'], $class)) return true;
        }
        return false;
    }

    /** 다른 화면에 놓은 로그: 그 로그 화면을 가리키는 메뉴가 없으면 시스템 관리자만. 같은 class 의 다른 메뉴로 대신하지 않는다 */
    protected function hasLogMenu(string $class, string $method, string $baseMethod): bool
    {
        return $this->isSystemAdmin || count($this->findPageMenus($this->fullMenuList, $method, $baseMethod, $class)) > 0;
    }

    /**
     * 전용 관리 화면의 블록(정의의 screen): 그 화면과 같이 메뉴가 보이면 된다(메뉴가 가리키는 화면은 표시만 확인, setupPlatformPage).
     * 가리키는 메뉴가 없으면 시스템 관리자만. isSuper 메뉴는 getResourceAuth() 가 먼저 거른다
     */
    protected function canSeeScreen(string $class, string $method, string $baseMethod): bool
    {
        return $this->isSystemAdmin || count($this->findPageMenus($this->menuList, $method, $baseMethod, $class)) > 0;
    }

    /** 목록·로그·검색 폼·상세·댓글 read, 폼 create|update, 엑셀 가져오기 import. 달력·차트·통계 카드는 데이터 API 와 같이 늘 read. 그 밖의 자기 리소스는 화면과 같은 기준(목록은 화면을 연 것으로 충분, 상세·댓글은 read|update) */
    protected function isBlockAllowed(string $kind, bool $own, bool $hasRecord, string $auth): bool
    {
        if($kind === 'excel') return is_auth_avaliable('import', $auth);
        if($kind === 'form') return is_auth_avaliable($hasRecord ? 'update' : 'create', $auth);
        if(!$own || in_array($kind, ['calendar', 'chart', 'stat'], true)) return is_auth_avaliable('read', $auth);
        return !in_array($kind, ['view', 'comments'], true) || is_auth_avaliable('read', $auth) || is_auth_avaliable('update', $auth);
    }

    /* --------------------------------------------------------------- */
    /* 준비·출력                                                         */
    /* --------------------------------------------------------------- */

    /**
     * 블록의 값으로 바꿔 놓고 $callback 을 부른 뒤 화면 값을 되돌린다. 바뀐 블록 값을 담아 돌려준다
     */
    protected function withBlock(array $block, callable $callback): array
    {
        $screen = [];
        foreach ($this->blockStateKeys as $name) $screen[$name] = $this->$name;
        $class = $this->router->class;
        $method = $this->router->method;
        $identifier = $this->jsVars['IDENTIFIER'] ?? [];

        try {
            foreach ($this->blockStateKeys as $name) $this->$name = $block['state'][$name];
            $this->router->class = $block['class'];
            $this->router->method = $block['method'];
            $this->jsVars['IDENTIFIER'] = $block['identifier'];
            $this->currentBlock = $block;

            $callback();

            foreach ($this->blockStateKeys as $name) $block['state'][$name] = $this->$name;
            $block['identifier'] = $this->jsVars['IDENTIFIER'];
        } finally {
            foreach ($screen as $name => $value) $this->$name = $value;
            $this->router->class = $class;
            $this->router->method = $method;
            $this->jsVars['IDENTIFIER'] = $identifier;
            $this->currentBlock = null;
        }
        return $block;
    }

    /** withBlock 안에서: 블록 설정(common.WIDGETS[id]) */
    protected function addBlockVars(array $block): void
    {
        switch ($block['kind']) {
            case 'trigger' :
                $this->addTriggerWidget($block);
                return;
            case 'static' :
                $this->addWidgetVars($block['id'], ['component' => $block['component']]);
                return;
            case 'list' :
                $this->dropBlockSideForm();
                $this->addListWidget($this->methodConfig);
                $this->addListSideWidgets($this->methodConfig);
                if(!empty($this->methodConfig['properties']['limit'])) {
                    $this->addWidgetVars($block['id'], ['LIST_LIMIT' => (int)$this->methodConfig['properties']['limit']]);
                }
                if($block['component'] === 'block.menu-auth') $this->addMenuAuthWidget();
                break;
            case 'menu_list' :
                $this->addMenuListWidget($this->methodConfig);
                break;
            case 'system_config' :
                $this->addSystemConfigWidget($this->methodConfig);
                break;
            case 'system_code' :
                $this->addSystemCodeWidget($this->methodConfig);
                break;
            case 'log' :
                $this->addLogWidget($this->methodConfig);
                $this->addFilterWidget();
                $this->addWidgetVars($this->presetWidgetId('filter'), ['owner' => $block['id']]);
                break;
            case 'filter' :
                $this->addFilterWidget();
                break;
            case 'form' :
                $this->addFormWidget($this->methodConfig);
                $this->addWidgetVars($block['id'], ['component' => $block['component'], 'FORM_MODE' => $block['mode']]);
                break;
            case 'view' :
                $this->addViewWidget($this->methodConfig);
                break;
            case 'excel' :
                $this->addExcelWidget();
                break;
            case 'calendar' :
            case 'chart' :
            case 'stat' :
                $this->addDataWidget($block);
                break;
            case 'comments' :
                $this->setViewColumns($block['id']);
                $this->addCommentWidget();
                break;
        }

        // 화면 키를 바꾸지 않도록 addJsVars 를 쓰지 않는다
        $this->jsVars['IDENTIFIER'] = array_values($this->setIdentifier());
        $this->addWidgetVars($block['id'], ['CONTEXT' => $this->getBlockContext($block)]);
    }

    /** 달력·차트·통계 카드의 설정. 칸 이름과 집계 방식은 내려 주지 않는다 — 데이터 API 가 SOURCE 로 서버 설정을 다시 읽는다 */
    protected function addDataWidget(array $block): void
    {
        $settings = $block['settings'];
        $vars = [
            'component' => $block['component'],
            'DATA_URI' => $this->apiUri.(($settings['api'] ?? '') ?: $block['class']).'/widgetData',
            'SOURCE' => $block['source'],
        ];
        if($block['kind'] === 'calendar') {
            $vars['CALENDAR_VIEW'] = $settings['view'] ?? 'month';
            if($block['detail']) $vars['STACK'] = ['view' => $block['source'].'-modal'];
        }elseif($block['kind'] === 'chart') {
            $vars += ['CHART_TYPE' => $settings['type'], 'CHART_AGGREGATE' => $settings['aggregate'] ?? 'count', 'CHART_UNIT' => $settings['unit'] ?? ''];
        }
        $this->addWidgetVars($block['id'], $vars);
    }

    protected function addDataWidgetScripts(string $kind): void
    {
        $libs = base_url('public/assets/builder/vendor/libs/');
        $class = base_url('public/assets/builder/js/class/');
        if($kind === 'calendar') {
            $this->addCSS[] = [$libs.'fullcalendar/fullcalendar.css'];
            $this->addJS['tail'][] = [$libs.'fullcalendar/fullcalendar.js', $class.'BuilderCalendar.js'];
        }elseif($kind === 'stat') {
            $this->addJS['tail'][] = [$class.'BuilderStat.js'];
        }else{
            $this->addCSS[] = [$libs.'apex-charts/apex-charts.css'];
            $this->addJS['tail'][] = [$libs.'apex-charts/apexcharts.js', $class.'BuilderChart.js'];
        }
    }

    /** 통계 카드가 가리킬 목록 화면. 이 화면 자신이거나 열 수 없으면 '' — 기준은 setupPlatformPage() 와 같다(메뉴 없는 리소스는 시스템 관리자만) */
    protected function getStatLink(array $block): string
    {
        $properties = $block['state']['routeConfig']['properties'];
        $method = $block['method'];
        if($block['own'] && $method === $this->blockScreenMethod()) return '';
        if(!in_array($method, $properties['allows'], true)) return '';
        if(!$this->isSystemAdmin) {
            $hasMenu = count($this->findPageMenus($this->fullMenuList, $method, $properties['baseMethod'], $block['class'])) > 0;
            if($hasMenu ? !count($this->findPageMenus($this->menuList, $method, $properties['baseMethod'], $block['class'])) : !$this->hasClassMenu($this->menuList, $block['class'])) return '';
        }
        return $block['state']['href'].($method === $properties['baseMethod'] ? '' : "/{$method}");
    }

    /** 옆 폼을 쓰지 않는 목록(settings.formExist false, 또는 등록·수정 권한 없음): 등록·수정 화면이 있으면 그리로 가고, 없으면 그 버튼을 뺀다 */
    protected function dropBlockSideForm(): void
    {
        // fragment 의 목록은 옆 폼을 모달로 쌓는다 (setFragmentListMode)
        if(isset($this->currentBlock['stack'])) return;

        $config = &$this->methodConfig;
        if(!is_auth_avaliable('create', $this->pageAuth) && !is_auth_avaliable('update', $this->pageAuth)) $config['properties']['formExist'] = false;
        if($config['properties']['formExist']) return;

        // 폼은 없어도 list 설정이 없는 목록은 폼 설정에서 열을 읽는다. 등급에 따라 열이 달라지지 않게 남긴다 (getListColumns)
        $config['properties']['listFormConfig'] ??= $config['properties']['formConfig'];
        $config['properties']['formConfig'] = '';
        if(!in_array('add', $this->routeConfig['properties']['allows'], true)) $config['buttons']['add'] = false;
        if(!in_array('edit', $this->routeConfig['properties']['allows'], true)) $config['actions']['edit'] = false;
    }

    /**
     * 블록이 common 대신 쓰는 값. 없는 키는 화면 값(common.*)을 그대로 읽는다 (BuilderWidgets.context)
     */
    protected function getBlockContext(array $block): array
    {
        $context = array_merge(['IDENTIFIER' => $this->jsVars['IDENTIFIER']], $this->getPageUris($this->methodConfig));
        if($block['key'] !== '') $context['KEY'] = $block['key'];
        // 목록이 상세·폼을 모달로 쌓거나(stack) 고르기만 하면 화면을 옮기지 않는다
        if(isset($block['stack'])) $context = array_merge($context, array_fill_keys(preg_grep('/^PAGE_/', array_keys($context)), ''));
        // 로그의 API 는 그 로그 화면의 것으로 고정한다. 화면의 API_URI 는 다른 로그일 수 있다
        if($block['kind'] === 'log') {
            return array_merge($context, $this->fragment === null ? [] : $this->getFragmentContext($block), [
                'API_URI' => $this->apiUri."{$block['class']}/{$block['method']}",
                'API_PARAMS' => [],
            ]);
        }
        if($block['own']) return $this->fragment === null ? $context : array_merge($context, $this->getFragmentContext($block));

        return array_merge($context, [
            'API_URI' => $this->apiUri.(($block['settings']['api'] ?? '') ?: $block['class']),
            'API_URI_ADD' => '',
            'API_PARAMS' => $block['kind'] === 'system_code' ? $this->getSystemCodeParams() : ($block['screen']['params'] ?? []),
            'CURRENT_URI' => $this->href,
            'KEY' => $block['key'],
        ]);
    }

    /** 화면의 IDENTIFIER: 자기 리소스 블록의 것, 없으면(하위 목록만 있는 상세 등) 폼 설정에서 */
    protected function getBlockScreenIdentifier(): array
    {
        $identifiers = $this->setIdentifier();
        if(count($identifiers)) return $identifiers;
        foreach ($this->blocks as $block) {
            if($block['own'] && count($block['identifier'])) return $block['identifier'];
        }
        if(!in_array($this->methodConfig['category'], ['form', 'view'], true) || $this->methodConfig['properties']['noIdentifier']) return [];
        return array_values(array_column(array_filter($this->setFormColumns($this->methodConfig['resourceConfig']), function ($item) {
            return ($item['subtype'] ?? '') === 'identifier';
        }), 'field'));
    }

    /** widgets 화면을 그린다 */
    protected function viewWidgets(array $data = []): void
    {
        $blocks = [];
        foreach ($this->blocks as $id => $block) {
            $html = '';
            $this->blocks[$id] = $this->withBlock($block, function () use ($block, &$html) {
                $html = $this->renderBlock($block);
            });
            $blocks[$block['section']][] = ['id' => $id, 'class' => $block['columnClass'], 'html' => $html];
        }

        // 남은 블록이 없는 구역은 배경만 남지 않게 그리지 않는다
        $data['sections'] = [];
        foreach (get_widget_sections($this->methodConfig['sections'] ?? []) ?: [['id' => '', 'class' => '']] as $section) {
            if(isset($blocks[$section['id']])) $data['sections'][] = $section + ['blocks' => $blocks[$section['id']]];
        }
        if(!count($data['sections'])) $data['sections'][] = ['id' => '', 'class' => '', 'blocks' => []];

        $data['backLink'] = WEB_HISTORY_BACK;
        $data['subPage'] = BUILDER_FLAGNAME.'/layout/widgets';
        $this->addJS['tail'][] = [base_url('public/assets/builder/js/app-page-widgets.js')];
        $this->viewApp($data);
    }

    /** withBlock 안에서: 블록 하나의 HTML */
    protected function renderBlock(array $block): string
    {
        $data = ['platformName' => PLATFORM_NAME, 'titleList' => $this->titleList, 'subPage' => '', 'blockTitle' => $block['settings']['title'] ?? ''];
        switch ($block['kind']) {
            case 'static' :
                $data = array_merge($block['data'], $data, ['blockId' => $block['id'], 'settings' => $block['settings']]);
                break;
            case 'trigger' :
                $data['triggerWidgetId'] = $block['id'];
                $data['triggerLabel'] = $block['settings']['label'] ?? '';
                $data['triggerFilter'] = $this->getTriggerFilter($block);
                break;
            case 'list' :
            case 'log' :
                $data = $this->prepareListData($data);
                if($block['component'] === 'block.menu-auth') $this->addMenuAuthScripts();
                break;
            case 'menu_list' :
                $data = $this->prepareMenuListData($data);
                break;
            case 'system_config' :
                $data = $this->prepareSystemConfigData($data);
                break;
            case 'system_code' :
                $data = $this->prepareSystemCodeData($data);
                break;
            case 'filter' :
                $data['filterWidgetId'] = $block['id'];
                $data['filters'] = reformat_filter_data($this->widgetVar($block['id'], 'FILTER_COLUMNS', []), $this->filterConfig);
                $data['filterHelpBlock'] = $this->filterConfig['help_block'] ?? [];
                $this->addFormScripts();
                break;
            case 'form' :
                $data = $this->prepareFormData($data);
                $data['tabIdPrefix'] = $block['id'].'-tab-';
                break;
            case 'view' :
                $data = $this->prepareViewData($data);
                $this->addJS['tail'][] = [base_url('public/assets/builder/js/app-page-view.js')];
                break;
            case 'excel' :
                $data = $this->prepareExcelData($data);
                break;
            case 'calendar' :
            case 'chart' :
                $data['dataWidgetId'] = $block['id'];
                $this->addDataWidgetScripts($block['kind']);
                break;
            case 'stat' :
                $settings = $block['settings'];
                $data['dataWidgetId'] = $block['id'];
                $data['statLink'] = $block['statLink'];
                $data['statIcon'] = $settings['icon'] ?? '';
                $data['statName'] = ['sum' => 'Sum', 'avg' => 'Average'][$settings['aggregate'] ?? ''] ?? 'Count';
                $data['statPeriod'] = ($settings['unit'] ?? '') === '' ? '' : sprintf(lang($settings['unit'] === 'day' ? 'Last %d days' : 'Last %d months'), get_widget_period($settings));
                $this->addDataWidgetScripts($block['kind']);
                break;
            case 'comments' :
                if($data['blockTitle'] !== '') $data['commentTitle'] = lang(preg_replace('/^lang:/', '', $data['blockTitle']));
                $data = $this->prepareCommentData($data);
                break;
        }
        $this->addDropzoneAssets();

        // 정의의 뷰 이름은 resolveBlock() 이 검사했다 (get_block_definition_error)
        $html = (string)builder_view(PLATFORM_NAME."/layout/{$this->getBlockDefinition($block['component'])['render']['view']}", $data, true);
        // CI 는 뷰에 넘긴 값을 다음 뷰에도 남긴다 — 앞 블록의 값이 섞이지 않게 비운다
        $this->load->clear_vars();
        return $html;
    }
}
