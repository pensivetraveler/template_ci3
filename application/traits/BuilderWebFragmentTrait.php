<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 화면의 블록 하나를 따로 그려 JSON 으로 준다 (MY_Builder_WEB, docs/builder/components.md 7-2)
 *
 *   GET /{플랫폼}/{class}/fragment/{method}[/{widget id}]?layout=fragment|modal|offcanvas&mode=browse|pick|manage&key=…&m=1
 *   → {main, title, html, widgets: {id: 설정}, assets: [주소]}
 *
 * 블록 하나를 단독으로 그리는 경계다: 모달 안 블록(BuilderModal)과 시각 빌더의 미리보기가 이 응답을 쓴다.
 *
 * - 권한: 생성자에서 대상 메서드를 router->method 로 두므로 로그인·메뉴·화면 mode 검사는 그 화면을 여는 것과 같은 코드(checkLoggedIn·
 *   setupPlatformPage)를 지나고, 블록 리소스 권한은 resolveBlock() 이 본다. 하나라도 막히면 오류 JSON 만 준다(HTML·설정 없음).
 * - 요청으로 고르는 것은 서버 설정에 있는 화면·블록과 정해진 틀·동작뿐이다. 컴포넌트·설정·뷰 이름은 받지 않는다.
 * - 컨트롤러가 화면 함수를 직접 만든 화면은 그 함수의 준비·검사를 지나지 않으므로 기본으로 내주지 않는다($fragmentMethods 에 적으면 허용).
 */
trait BuilderWebFragmentTrait
{
    /** fragment 요청의 값 {method, valid}. 화면 요청은 null */
    protected ?array $fragment = null;

    /** 컨트롤러에 화면 함수가 따로 있어도 fragment 로 내줄 메서드 (그 함수가 하는 일이 블록에 필요 없을 때만 적는다) */
    protected array $fragmentMethods = [];

    /** 생성자에서 route 설정을 읽기 전에: fragment 요청이면 대상 메서드의 화면을 여는 것처럼 준비한다 */
    protected function setupFragmentRequest(): void
    {
        if($this->router->method !== 'fragment' || method_exists($this, 'fragment')) return;

        $method = (string)$this->uri->rsegment(3, '');
        $valid = preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $method) === 1 && $method !== 'fragment';
        $this->fragment = ['method' => $method, 'valid' => $valid];
        $this->router->method = $valid ? $method : 'index';
    }

    protected function viewFragment(): void
    {
        $method = $this->blockScreenMethod();
        if(!$this->fragment['valid'] || $this->methodNotInRoute || !isset($this->routeConfig['methods'][$method]) || !$this->isFragmentMethod($method)) {
            $this->sendFragmentError(404, lang('Incorrect Access'));
        }
        if(!$this->isBuilderAvailable()) $this->sendFragmentError(503, '');

        // 메뉴·화면 권한 (거부는 denyScreen → 오류 JSON)
        $this->setupPlatform();

        $request = $this->getFragmentRequest();
        $main = $this->setupFragmentBlocks($request);
        if($main === null) $this->sendFragmentError(403, 'Not Authorized');

        $html = '';
        foreach ($this->blocks as $id => $block) {
            // 검색 칸이 없는 검색 폼은 빈 카드가 된다
            if($block['kind'] === 'filter' && !count($this->widgetVar($id, 'FILTER_COLUMNS', []))) {
                unset($this->jsVars['WIDGETS'][$id], $this->jsVars['WIDGETS'][$main['id']]['filter']);
                continue;
            }
            $this->withBlock($block, function () use ($block, &$html) {
                $html .= $this->renderBlock($block);
            });
        }

        $title = $this->getFragmentTitle($main);
        if($request['layout'] !== 'fragment') $html = $this->renderFrame($request['layout'], $main['id'], $title, $html);

        $this->sendFragment(200, [
            'main' => $main['id'],
            'title' => $title,
            'html' => $html,
            'widgets' => array_intersect_key($this->jsVars['WIDGETS'], $this->getFragmentWidgetIds()),
            'assets' => $this->getFragmentAssets(),
        ]);
    }

    /** 컨트롤러가 그 화면(기준 화면이면 index 도)의 함수를 새로 만들었는지 */
    protected function isFragmentMethod(string $method): bool
    {
        if(in_array($method, $this->fragmentMethods, true)) return true;

        foreach ($method === $this->routeConfig['properties']['baseMethod'] ? [$method, 'index'] : [$method] as $name) {
            if(method_exists($this, $name) && (new ReflectionMethod($this, $name))->getDeclaringClass()->getName() !== self::class) {
                log_message('error', "fragment '{$this->router->class}/{$method}' : the controller defines {$name}() (see \$fragmentMethods)");
                return false;
            }
        }
        return true;
    }

    /** 요청 값 검사. 모르는 값은 400 */
    protected function getFragmentRequest(): array
    {
        $get = function (string $name, string $default) {
            $value = $this->input->get($name);
            return $value === null || $value === '' ? $default : $value;
        };

        $layout = $get('layout', 'fragment');
        if(!in_array($layout, ['fragment', 'modal', 'offcanvas'], true)) $this->sendFragmentError(400, 'invalid layout');
        if(!in_array($layout, $this->methodConfig['layout']['allowed'] ?? [], true)) $this->sendFragmentError(403, 'layout is not allowed');

        // 틀 안의 목록은 보기 전용이 기본이다. 틀이 없으면(미리보기) 화면에 놓은 그대로
        $mode = $get('mode', $layout === 'fragment' ? '' : 'browse');
        if(!in_array($mode, ['', 'browse', 'pick', 'manage'], true)) $this->sendFragmentError(400, 'invalid mode');

        // 같은 블록을 여러 번 띄울 때 id 가 겹치지 않게 붙이는 번호
        $number = $get('m', '');
        if($number !== '' && (!is_string($number) || !preg_match('/^[1-9][0-9]{0,5}$/D', $number))) $this->sendFragmentError(400, 'invalid m');

        // 레코드 키: 값 하나 또는 {식별자: 값}. 화면 주소의 키(/edit/{key})와 같은 글자만 받는다 — 칸의 기본값으로 HTML 에 들어간다
        $key = $get('key', '');
        $allowed = '/^['.config_item('permitted_uri_chars').']+$/iuD';
        foreach ((array)$key as $name => $value) {
            if(!is_string($value) || strlen($value) > 255 || ($value !== '' && !preg_match($allowed, $value)) || (is_array($key) && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', (string)$name))) $this->sendFragmentError(400, 'invalid key');
        }

        return [
            'widget' => (string)$this->uri->rsegment(4, ''),
            'layout' => $layout,
            'mode' => $mode,
            'suffix' => $number === '' ? '' : "--m{$number}",
            'key' => $key,
        ];
    }

    /**
     * 화면에 있는 블록들. widgets 를 적지 않은 화면은 고정 id 의 블록으로 본다.
     * 목록에 딸린 옆 폼·모달 상세는 여기 없고 getFragmentChild() 가 만든다
     */
    protected function getScreenWidgets(): array
    {
        if($this->hasWidgets()) return array_values(array_filter($this->methodConfig['widgets'], 'is_array'));

        // 전용 관리 화면(정의의 screen)은 그 블록 하나
        foreach (get_builder_components() as $name => $definition) {
            $screen = $definition['screen'] ?? null;
            if($screen !== null && $screen['method'] === $this->blockScreenMethod() && $this->resourceLoader->routeKey($screen['resource']) === $this->resourceLoader->routeKey($this->router->class)) {
                return [['id' => $screen['id'], 'component' => $name, 'settings' => []]];
            }
        }

        $type = $this->methodConfig['type'] ?? '';
        switch ($this->methodConfig['category']) {
            case 'list' :
                if($type === 'log') return [['id' => $this->presetWidgetId('log'), 'component' => 'block.log-list', 'settings' => []]];
                if($type !== 'table') return [];
                return [
                    ['id' => $this->presetWidgetId('list'), 'component' => 'block.list', 'settings' => ['filter' => $this->presetWidgetId('filter')]],
                    ['id' => $this->presetWidgetId('filter'), 'component' => 'block.filter', 'settings' => []],
                ];
            case 'view' :
                if(!$this->isDetailView()) return [];
                return [['id' => $this->presetWidgetId('view'), 'component' => 'block.view', 'settings' => array_intersect_key($this->methodConfig['properties'], ['isComments' => 1, 'readApi' => 1])]];
            case 'excel' :
                return [['id' => $this->presetWidgetId('excel'), 'component' => 'block.excel-import', 'settings' => []]];
            case 'form' :
                if(!in_array($type, ['base', 'tabs'], true)) return [];
                return [['id' => $this->presetWidgetId('form'), 'component' => $type === 'tabs' ? 'block.tabs' : 'block.form', 'settings' => []]];
        }
        return [];
    }

    /** 요청한 블록(과 그 목록의 검색 폼)을 $this->blocks 에 준비하고 요청한 블록을 돌려준다. 권한이 없으면 null */
    protected function setupFragmentBlocks(array $request): ?array
    {
        $widgets = $this->getScreenWidgets();
        $byId = array_column($widgets, null, 'id');

        $id = $request['widget'] !== '' ? $request['widget'] : ($widgets[0]['id'] ?? '');
        if(isset($byId[$id])) {
            $widget = $this->inheritListResource($byId[$id], $widgets);
            if(in_array($widget['component'] ?? '', ['block.view', 'block.comments', 'block.form', 'block.tabs'], true)) $widget = $this->setFragmentKey($widget, $request['key']);
        }else{
            $widget = $this->getFragmentChild($id, $widgets, $request['key']);
            if($widget === null) $this->sendFragmentError(404, lang('Incorrect Access'));
        }

        $filter = ($widget['component'] ?? '') === 'block.list' ? ($widget['settings']['filter'] ?? '') : '';
        if(!is_string($filter) || ($byId[$filter]['component'] ?? '') !== 'block.filter') $filter = '';
        $items = [$widget];
        if($filter !== '') array_unshift($items, $this->inheritListResource($byId[$filter], $widgets));

        $main = null;
        foreach ($items as $item) {
            $isMain = $item['id'] === $id;
            $item['id'] .= $request['suffix'];
            $block = $this->resolveBlock($item);
            if($block === null) {
                if($isMain) return null;
                continue;
            }
            // 데이터 API 는 설정에 적은 id 로 블록을 찾는다
            if(isset($block['source']) && $request['suffix'] !== '') $block['source'] = substr($block['source'], 0, -strlen($request['suffix']));
            // 전용 관리 화면의 블록은 동작이 하나다
            if($request['mode'] !== '' && $block['kind'] === 'list' && empty($block['screen'])) $block = $this->setFragmentListMode($block, $request['mode'], $id);
            // 틀 안에서는 화면을 옮기는 버튼을 두지 않는다. 저장·닫기는 BuilderModal 이 맡는다
            if($request['layout'] !== 'fragment' && in_array($block['kind'], ['form', 'view'], true)) {
                $config = &$block['state']['methodConfig'];
                foreach (['actions', 'buttons'] as $name) $config[$name] = array_fill_keys(array_keys($config[$name]), false);
                unset($config);
            }

            $this->blocks[$block['id']] = $block = $this->withBlock($block, function () use ($block) {
                $this->addBlockVars($block);
                if(!empty($block['stack'])) $this->addWidgetVars($block['id'], ['STACK' => $block['stack']]);
            });
            if($isMain) $main = $block;
        }

        if($filter !== '' && isset($this->blocks[$filter.$request['suffix']])) $this->jsVars['WIDGETS'][$main['id']]['filter'] = $filter.$request['suffix'];
        if($request['mode'] === 'pick' && ($main['kind'] !== 'list' || count($main['identifier']) !== 1)) $this->sendFragmentError(400, 'pick needs a list with one identifier');
        $this->checkFragmentKey($main);

        return $main;
    }

    /** 레코드를 여는 화면(수정·상세)의 자기 블록은 요청의 key 를 쓴다. 다른 블록은 설정의 key 그대로 */
    protected function setFragmentKey(array $widget, $key): array
    {
        $resource = $widget['settings']['resource'] ?? '';
        $own = $resource === '' || $this->resourceLoader->routeKey($resource) === $this->resourceLoader->routeKey($this->router->class);
        if(!$own || ($widget['settings']['key'] ?? '') !== '' || !$this->isRecordScreen()) return $widget;

        if($key === '') $this->sendFragmentError(400, 'key is required');
        $widget['settings']['key'] = $key;
        return $widget;
    }

    /**
     * 목록에 딸린 블록: 옆 폼({id}-side, 고정 id 는 list-form)과 상세({id}-modal, list-view). 달력은 상세만.
     * 모달 안 목록은 이것을 모달로 하나 더 쌓는다 (componentization-review.md 5-4 틀 안의 틀)
     */
    protected function getFragmentChild(string $id, array $widgets, $key): ?array
    {
        foreach ($widgets as $widget) {
            $roles = ['block.list' => ['side', 'modal'], 'block.calendar' => ['modal']][$widget['component'] ?? ''] ?? [];
            foreach ($roles as $role) {
                if($this->getChildWidgetId((string)($widget['id'] ?? ''), $role) !== $id) continue;

                // 그 목록을 볼 수 있어야 한다
                $list = $this->resolveBlock($widget);
                if($list === null || !$this->hasListChild($list, $role)) return null;
                if($role === 'modal' && $key === '') $this->sendFragmentError(400, 'key is required');

                $config = $list['state']['methodConfig'];
                $settings = array_intersect_key($list['settings'], array_flip(['resource', 'api']));
                $settings['key'] = $key;
                $name = $role === 'side' ? (($config['properties']['formConfig'] ?? '') ?: ($config['resourceConfig'] ?? '')) : ($config['properties']['viewConfig'] ?? '');
                if(is_string($name) && $name !== '') $settings['config'] = $name;
                if($role === 'modal') $settings += ['formConfig' => $config['properties']['formConfig'] ?? ''];

                return ['id' => $id, 'component' => $role === 'side' ? 'block.form' : 'block.view', 'settings' => $settings];
            }
        }
        return null;
    }

    protected function getChildWidgetId(string $listId, string $role): string
    {
        return $this->hasWidgets() ? "{$listId}-{$role}" : $this->presetWidgetId($role);
    }

    /** 목록에서 폼·상세를 열 수 있는 화면인지 (옆 폼·모달 상세 설정이 있거나 그 화면이 있음). 권한은 resolveBlock 이 본다 */
    protected function hasListChild(array $list, string $role): bool
    {
        $properties = $list['state']['methodConfig']['properties'];
        $allows = $list['state']['routeConfig']['properties']['allows'];
        if($role === 'modal') return !empty($properties['viewConfig']) || in_array('view', $allows, true);
        return !empty($properties['formExist']) || in_array('add', $allows, true) || in_array('edit', $allows, true);
    }

    /**
     * 틀 안 목록의 동작. 옆 폼·모달 상세를 목록 안에 그리지 않고, 열 블록의 주소(STACK)를 내려 모달로 쌓게 한다
     *   pick: 고르기 버튼만 · browse: 상세 보기만 · manage: 상세·등록·수정·삭제·복제
     */
    protected function setFragmentListMode(array $block, string $mode, string $id): array
    {
        $config = &$block['state']['methodConfig'];
        $auth = $block['state']['pageAuth'];
        $source = function (string $role) use ($id): string {
            return "{$this->router->class}/{$this->blockScreenMethod()}/{$this->getChildWidgetId($id, $role)}";
        };

        $block['stack'] = [];
        if($mode !== 'pick' && $this->hasListChild($block, 'modal') && is_auth_avaliable('read', $auth)) $block['stack']['view'] = $source('modal');
        if($mode === 'manage' && $this->hasListChild($block, 'side') && (is_auth_avaliable('create', $auth) || is_auth_avaliable('update', $auth))) $block['stack']['form'] = $source('side');

        $keep = ['pick' => [], 'browse' => ['view'], 'manage' => ['view', 'edit', 'delete', 'duplicate']][$mode];
        if(!isset($block['stack']['view'])) $keep = array_diff($keep, ['view']);
        if(!isset($block['stack']['form'])) $keep = array_diff($keep, ['edit']);
        foreach ($config['actions'] as $name => $value) if(!in_array($name, $keep, true)) $config['actions'][$name] = false;
        if($mode === 'pick') $config['actions']['pick'] = true;
        foreach ($config['buttons'] as $name => $value) if($name !== 'add' || !isset($block['stack']['form'])) $config['buttons'][$name] = false;
        $config['exports'] = array_fill_keys(array_keys($config['exports']), false);
        $config['properties'] = array_merge($config['properties'], ['formExist' => false, 'viewConfig' => '', 'isCheckbox' => $mode === 'manage' && $config['properties']['isCheckbox']]);
        return $block;
    }

    /** 키의 이름이 그 블록의 식별자와 같은지. 식별자가 하나면 값만 남긴다 */
    protected function checkFragmentKey(array &$block): void
    {
        $key = $block['key'];
        if($key === '' || $block['kind'] === 'list') return;

        $identifiers = $block['identifier'];
        if(count($identifiers) > 1) {
            if(!is_array($key) || array_diff($identifiers, array_keys($key)) || array_diff(array_keys($key), $identifiers)) $this->sendFragmentError(400, 'invalid key');
            return;
        }
        if(!is_array($key)) return;
        if(count($key) !== 1 || (count($identifiers) === 1 && !isset($key[$identifiers[0]]))) $this->sendFragmentError(400, 'invalid key');
        $block['key'] = $this->blocks[$block['id']]['key'] = reset($key);
        $this->jsVars['WIDGETS'][$block['id']]['CONTEXT']['KEY'] = $block['key'];
    }

    /** 자기 리소스 블록도 여는 화면의 common 을 읽지 않게 값을 모두 준다 */
    protected function getFragmentContext(array $block): array
    {
        return [
            'API_URI' => $this->jsVars['API_URI'] ?? '',
            'API_URI_ADD' => $this->jsVars['API_URI_ADD'] ?? '',
            'API_PARAMS' => $this->jsVars['API_PARAMS'] ?? [],
            'CURRENT_URI' => $this->href,
            'KEY' => $block['key'],
        ];
    }

    protected function getFragmentTitle(array $block): string
    {
        $title = $block['settings']['title'] ?? '';
        if(is_string($title) && $title !== '') return (string)lang(preg_replace('/^lang:/', '', $title));
        if($block['kind'] === 'view') return (string)lang('View Record');
        if($block['kind'] === 'comments') return (string)lang('Comments');
        if($block['kind'] === 'form') return (string)lang($block['mode'] === 'update' ? 'Edit Record' : 'Add Record');

        $baseMethod = $block['state']['routeConfig']['properties']['baseMethod'];
        $menus = $this->findPageMenus($this->fullMenuList, $block['method'], $baseMethod, $block['class']);
        // 엑셀 가져오기는 보통 목록 메뉴에서 연다
        if($block['kind'] === 'excel' && !count($menus)) $menus = $this->findPageMenus($this->fullMenuList, $baseMethod, $baseMethod, $block['class']);
        foreach ($menus as $menu) {
            return (string)__('nav.'.$menu['title']);
        }
        return ucfirst($block['class']);
    }

    /** 블록 HTML 을 모달·오프캔버스 틀에 담는다 */
    protected function renderFrame(string $layout, string $id, string $title, string $body): string
    {
        return (string)builder_view(PLATFORM_NAME."/layout/frame_{$layout}", [
            'frameId' => "{$id}-frame",
            'frameLabelId' => "{$id}-frame-label",
            'frameTitle' => $title,
            'frameClass' => 'builder-frame',
            'frameAttributes' => [],
            'frameDialogClass' => 'modal-xl modal-dialog-scrollable',
            'frameBody' => $body,
            'frameFooter' => '',
        ], true);
    }

    /** 내보낼 블록 id (그린 블록과 거기 딸린 옆 폼·모달 상세 등) */
    protected function getFragmentWidgetIds(): array
    {
        $ids = [];
        foreach ($this->blocks as $id => $block) {
            $ids[$id] = true;
            foreach ($this->getBlockDefinition($block['component'])['children'] ?? [] as $role) $ids["{$id}-{$role}"] = true;
        }
        return $ids;
    }

    /** 블록이 더한 자기 사이트의 css·js. 화면 로더(BuilderFragment)가 아직 없는 것만 차례로 싣는다 */
    protected function getFragmentAssets(): array
    {
        $prefix = base_url('public/assets/');
        $assets = [];
        foreach (array_merge(unravel_list($this->addCSS), unravel_list($this->addJS['tail'] ?? [])) as $url) {
            if(is_string($url) && strpos($url, $prefix) === 0 && preg_match('/\.(js|css)$/D', $url)) $assets[] = $url;
        }
        return $assets;
    }

    /* --------------------------------------------------------------- */
    /* 다른 화면의 블록을 띄우는 버튼 (block.modal-trigger)                */
    /* --------------------------------------------------------------- */

    /** 'class/method[/widget id]' 의 화면을 이 사용자가 열 수 있는지. 못 열면 버튼을 그리지 않는다 (열 때 fragment 가 다시 본다) */
    protected function canOpenSource($source): bool
    {
        if(!is_string($source) || !preg_match('#^([A-Za-z][A-Za-z0-9_]*)/([A-Za-z][A-Za-z0-9_]*)(/[a-z0-9][a-z0-9-]*)?$#D', $source, $m)) return false;

        $class = $this->resourceLoader->routeKey($m[1]);
        $route = $class === '' ? null : $this->getBlockRoute($class);
        if($route === null) return false;
        $baseMethod = $route['properties']['baseMethod'];
        $method = $m[2] === 'index' ? $baseMethod : $m[2];
        if(!isset($route['methods'][$method])) return false;

        $auth = $this->getResourceAuth($class, $method, $baseMethod);
        if($auth === null) return false;
        // 메뉴가 가리키는 화면은 메뉴 표시만 본다 (setupPlatformPage 와 같음)
        if($method === $baseMethod || count($this->findPageMenus($this->fullMenuList, $method, $baseMethod, $class))) return true;

        $mode = $this->getPageAuthMode($method, $this->fillMethodConfigProperties($route['methods'][$method]));
        if($mode === '') return true;
        foreach (explode('|', $mode) as $item) if(is_auth_avaliable($item, $auth)) return true;
        return false;
    }

    /** source 목록의 API 이름. canOpenSource() 를 지난 값만 */
    protected function getSourceApi(string $source): string
    {
        [$name, $method, $widget] = array_pad(explode('/', $source), 3, '');
        $class = $this->resourceLoader->routeKey($name);
        $route = $this->getBlockRoute($class);
        $widgets = $route['methods'][$method === 'index' ? $route['properties']['baseMethod'] : $method]['widgets'] ?? [];
        foreach (is_array($widgets) ? $widgets : [] as $item) {
            if($widget !== '' && ($item['id'] ?? '') !== $widget) continue;
            $settings = $item['settings'] ?? [];
            return ($settings['api'] ?? '') ?: (($settings['resource'] ?? '') ?: $class);
        }
        return $class;
    }

    protected function resolveTrigger(array $widget, array $settings): ?array
    {
        $source = $settings['source'] ?? '';
        if(!$this->canOpenSource($source)) return null;

        $state = [];
        foreach ($this->blockStateKeys as $name) $state[$name] = $this->$name;
        return [
            'id' => $widget['id'],
            'component' => $widget['component'],
            'kind' => 'trigger',
            'colspan' => min(12, max(1, (int)($widget['colspan'] ?? 12))),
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

    protected function addTriggerWidget(array $block): void
    {
        $settings = $block['settings'];
        $this->addWidgetVars($block['id'], [
            'component' => $block['component'],
            'SOURCE' => $settings['source'],
            'MODE' => $settings['mode'] ?? 'browse',
            'LAYOUT' => $settings['layout'] ?? 'modal',
            'TEXT' => $settings['text'] ?? '',
            'RELOAD' => $settings['reload'] ?? '',
        ]);
    }

    /** params.filter 의 {key} 를 화면이 연 레코드의 키로 채운다. 채울 수 없으면 null — 조건 없이 전체를 보여 주지 않도록 버튼을 그리지 않는다 */
    protected function getTriggerFilter(array $block): ?array
    {
        $filter = $block['settings']['params']['filter'] ?? [];
        if(!is_array($filter)) return null;

        foreach ($filter as $field => $value) {
            if($value === '{key}') $value = $this->jsVars['KEY'] ?? null;
            if(!is_scalar($value) || $value === '' || (is_string($value) && preg_match('/^\{.*\}$/s', $value))) {
                log_message('error', "widget '{$block['id']}' : params.filter.{$field} cannot be filled on this screen");
                return null;
            }
            $filter[$field] = $value;
        }
        return $filter;
    }

    protected function sendFragmentError(int $status, string $message): void
    {
        $this->sendFragment($status, ['msg' => $message]);
    }

    protected function sendFragment(int $status, array $data): void
    {
        set_status_header($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
