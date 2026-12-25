<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/builder/builder_widget_helper.php';

/**
 * 메서드 설정 widgets 의 검사 (Resource_checker, docs/builder/components.md 7장).
 * 항목 하나하나의 모양은 schemas/route.php 의 widget 이 보고, 여기서는 컴포넌트 props 와 블록끼리의 관계를 본다.
 */
trait ResourceWidgetCheckTrait
{
    /** 구역: 겹치는 id, 블록이 가리키는 구역이 있는지, 모든 폭에서 숨긴 것. 값의 모양은 schema 가 본다 */
    protected function checkSections(array $method, string $path): void
    {
        $sections = is_array($method['sections'] ?? null) ? array_values($method['sections']) : [];
        $widgets = is_array($method['widgets'] ?? null) ? array_values($method['widgets']) : [];
        if($sections && !$widgets) $this->addIssue('warning', $this->join($path, 'sections'), 'sections are read only with widgets');

        $ids = [];
        foreach ($sections as $index => $section) {
            $id = is_array($section) ? ($section['id'] ?? null) : null;
            if(is_string($id) && in_array($id, $ids, true)) $this->addIssue('error', $this->join($path, "sections[{$index}].id"), "section id '{$id}' is used twice on this screen");
            if($id === '') $this->addIssue('error', $this->join($path, "sections[{$index}].id"), 'must not be empty');
            $ids[] = $id;
        }
        foreach ($widgets as $index => $widget) {
            $id = is_array($widget) ? ($widget['section'] ?? '') : '';
            if(is_string($id) && $id !== '' && !in_array($id, $ids, true)) {
                $this->addIssue('error', $this->join($path, "widgets[{$index}].section"), "section '{$id}' is not in sections of this screen - the block is not drawn");
            }
        }
        foreach (['sections' => $sections, 'widgets' => $widgets] as $name => $items) {
            foreach ($items as $index => $item) {
                if(is_array($item) && is_array($item['hide'] ?? null) && !array_diff(array_keys(WIDGET_BREAKPOINTS), array_filter($item['hide'], 'is_string'))) {
                    $this->addIssue('warning', $this->join($path, "{$name}[{$index}].hide"), 'hidden at every width');
                }
            }
        }
    }

    /** widgets 를 적지 않은 화면도 블록 하나(로그·엑셀·전용 관리 화면)로 그린다. 그 블록을 이 플랫폼에서 쓸 수 있는지 (BuilderWebBlockTrait::isForbiddenScreen) */
    protected function checkScreenPlatform(array $method, string $name, string $path): void
    {
        if(!empty($method['widgets'])) return;

        $component = '';
        if(($method['category'] ?? '') === 'list' && ($method['type'] ?? '') === 'log') $component = 'block.log-list';
        elseif(($method['category'] ?? '') === 'excel') $component = 'block.excel-import';
        foreach ($this->components as $id => $definition) {
            $screen = $definition['screen'] ?? null;
            if($screen !== null && $screen['method'] === $name && strcasecmp($screen['resource'], $this->context['routeClass']) === 0) $component = $id;
        }
        if(!$this->isAllowedHere($component)) $this->addIssue('error', $path, "component '{$component}' of this screen cannot be used on '{$this->flag}'");
    }

    protected function isAllowedHere(string $component): bool
    {
        return is_block_allowed_on($this->components[$component] ?? [], $this->flag);
    }

    protected function checkWidgets(array $widgets, string $path): void
    {
        $filled = Resource_loader::fillWidgetIds($widgets);
        $components = [];   // id => 컴포넌트
        $filterUsers = [];  // 검색 폼 id => 그것을 가리키는 목록 경로

        foreach ($filled as $index => $widget) {
            if(!is_array($widget)) continue;
            $itemPath = "{$path}[{$index}]";
            if(!isset($widgets[$index]['id'])) {
                $this->addIssue('warning', $itemPath, "widget has no id - the loader uses the position id {$widget['id']} (write a 7-character id: a-z, 0-9)");
            }
            if(($widget['component'] ?? null) === '') $this->addIssue('error', "{$itemPath}.component", 'must not be empty');
            if(!is_string($widget['id'])) continue;
            if($widget['id'] === '') $this->addIssue('error', "{$itemPath}.id", 'must not be empty');
            if(isset($components[$widget['id']])) $this->addIssue('error', "{$itemPath}.id", "widget id '{$widget['id']}' is used twice on this screen");
            $components[$widget['id']] = $widget['component'] ?? '';

            $filter = $widget['settings']['filter'] ?? '';
            if(($widget['component'] ?? '') === 'block.list' && is_string($filter) && $filter !== '') $filterUsers[$filter][] = $itemPath;
        }

        foreach ($filled as $index => $widget) {
            if(!is_array($widget) || !is_string($widget['id'])) continue;
            $itemPath = "{$path}[{$index}]";
            $owner = preg_match('/^(.+)-([a-z]+)$/', $widget['id'], $m) ? ($components[$m[1]] ?? '') : '';
            if(is_string($owner) && in_array($m[2] ?? '', $this->components[$owner]['children'] ?? [], true)) {
                $this->addIssue('error', "{$itemPath}.id", "widget id '{$widget['id']}' is taken by the {$m[2]} block of ".(['block.list' => 'list', 'block.log-list' => 'list', 'block.view' => 'view', 'block.calendar' => 'calendar'][$owner] ?? $owner)." '{$m[1]}'");
            }
            $this->checkWidgetSettings($widget, $components, $filterUsers, $itemPath);
        }
        $this->checkPublicBlocks($filled, $path);
    }

    /** 공개 데이터 블록끼리: page·search 를 받는 목록은 하나, 주소의 키로 여는 리소스도 하나다 */
    protected function checkPublicBlocks(array $widgets, string $path): void
    {
        $hasPaging = false;
        $resource = null;
        foreach ($widgets as $index => $widget) {
            $component = is_array($widget) ? ($widget['component'] ?? '') : '';
            $settings = is_array($widget) ? ($widget['settings'] ?? []) : [];
            if(!is_array($settings)) continue;
            if($component === 'block.repeat' && ($settings['paging'] ?? false) === true) {
                if($hasPaging) $this->addIssue('error', "{$path}[{$index}].settings.paging", 'only one list of a screen can have pages and search - this one shows its first rows');
                $hasPaging = true;
            }
            if($component !== 'block.record' || !is_string($settings['resource'] ?? null)) continue;
            if($resource === null && ($this->context['method']['category'] ?? '') !== 'blank') {
                $this->addIssue('error', "{$path}[{$index}].component", "block.record needs a screen of category 'blank' - other categories answer a wrong key with 400, not 404");
            }
            $resource = $resource ?? $settings['resource'];
            if($settings['resource'] !== $resource) $this->addIssue('error', "{$path}[{$index}].settings.resource", "the key in the address belongs to '{$resource}' - one screen opens one record");
        }
    }

    /** 공개 데이터를 그리는 블록의 settings: 공개한 리소스인지, bind 가 공개 칸인지, 상세 화면이 있는지 */
    protected function checkPublicBlock(string $component, array $settings, string $path): void
    {
        if(!in_array($component, ['block.repeat', 'block.record'], true)) return;
        $resource = $settings['resource'] ?? '';
        if($component === 'block.repeat') {
            if($resource === '') {
                if(!array_key_exists('items', $settings)) $this->addIssue('error', $this->join($path, 'items'), 'required key is missing (items or resource)');
                foreach (['bind', 'link', 'filter', 'limit', 'paging'] as $name) {
                    if(array_key_exists($name, $settings)) $this->addIssue('error', $this->join($path, $name), 'only with resource');
                }
                return;
            }
            if(array_key_exists('items', $settings)) {
                $this->addIssue('error', $this->join($path, 'resource'), 'use items or resource, not both - the block is not drawn');
                return;
            }
            if(!array_key_exists('bind', $settings)) $this->addIssue('error', $this->join($path, 'bind'), 'required with resource');
        }
        if(!is_string($resource) || $resource === '') return;

        $fields = $this->publicFields($resource);
        if($fields === null) $this->addIssue('error', $this->join($path, 'resource'), "'{$resource}' has no public section - its rows are not public");
        elseif(array_key_exists('bind', $settings)) $this->checkBind($settings['bind'], $fields, $this->join($path, 'bind'));

        // 주소의 값으로 거르는 칸, 목록으로 돌아가는 링크의 칸도 공개 칸만
        foreach (['filter' => $settings['filter'] ?? null, 'back.key' => $settings['back']['key'] ?? null] as $name => $field) {
            if($fields !== null && is_string($field) && !in_array($field, $fields, true)) $this->addIssue('error', $this->join($path, $name), "'{$field}' is not in the public fields of the resource");
        }
        if($component === 'block.repeat' && ($settings['link'] ?? '') !== '' && !isset($settings['bind']['key'])) $this->addIssue('error', $this->join($path, 'bind.key'), 'required with link - the identifier of the row');
        if(($settings['files'] ?? '') !== '' && $fields !== null && empty($this->publicSection($resource)['files'])) $this->addIssue('error', $this->join($path, 'files'), "the public section of '{$resource}' has no files");
        foreach (['link' => $settings['link'] ?? '', 'files' => $settings['files'] ?? '', 'back.link' => $settings['back']['link'] ?? ''] as $name => $link) {
            if($link === '' || get_record_path($link, '1') === '') continue;
            $routes = $this->config['route_config'] ?? [];
            $screen = find_site_screen("{$link}/1", $routes);
            if($screen === null || !isset($routes[$screen[0]]['methods'][$screen[1]])) $this->addIssue('error', $this->join($path, $name), "'{$link}' is not a screen of this site");
        }
    }

    /** 화면(BuilderWebPublicBlockTrait)과 같은 규칙. 모양이 틀린 것은 schema 가 알렸다 */
    protected function checkBind($bind, array $fields, string $path): void
    {
        $reported = array_column($this->issues, 'path');
        foreach (get_bind_errors($bind, $fields) as $slot => $message) {
            $slotPath = $slot === '' ? $path : $this->join($path, (string)$slot);
            if(!count(preg_grep('~^'.preg_quote($slotPath, '~').'(\.|$)~', $reported))) $this->addIssue('error', $slotPath, $message);
        }
    }

    /** 리소스의 public 섹션에 적은 칸. 섹션이 없으면 null */
    protected function publicFields(string $resource): ?array
    {
        $section = $this->publicSection($resource);
        if($section === null) return null;
        return is_array($section['fields'] ?? null) ? $section['fields'] : [];
    }

    private function publicSection(string $resource): ?array
    {
        $section = $this->config['public_'.strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $resource)).'_config'] ?? null;
        return is_array($section) ? $section : null;
    }

    /** seo.bind: 화면의 block.record 가 여는 리소스의 공개 칸 */
    protected function checkSeoBind(array $method, string $path): void
    {
        $bind = $method['seo']['bind'] ?? null;
        if(!is_array($bind)) return;
        foreach (is_array($method['widgets'] ?? null) ? $method['widgets'] : [] as $widget) {
            if(!is_array($widget) || ($widget['component'] ?? '') !== 'block.record') continue;
            $resource = $widget['settings']['resource'] ?? '';
            // 공개하지 않은 리소스는 그 블록에서 알린다
            $fields = is_string($resource) ? $this->publicFields($resource) : null;
            if($fields !== null) $this->checkBind($bind, $fields, $path);
            return;
        }
        $this->addIssue('error', $path, 'read only on a screen with a block.record');
    }

    protected function checkWidgetSettings(array $widget, array $components, array $filterUsers, string $path): void
    {
        $component = $widget['component'] ?? '';
        $settings = $widget['settings'] ?? [];
        if(!is_string($component) || !isset($this->components[$component]) || !is_array($settings)) return;
        if(!isset($this->components[$component]['render'])) {
            $this->addIssue('error', "{$path}.component", "component '{$component}' cannot be placed on a screen");
            return;
        }
        $error = get_block_definition_error($this->components[$component], $this->flag);
        if($error !== '') {
            $this->addIssue('error', "{$path}.component", $error);
            return;
        }

        $this->checkValue($settings, ['type' => 'object', 'extends' => $component], "{$path}.settings");
        // 고르는 리소스가 없다
        if($this->components[$component]['kind'] === 'static') {
            $this->checkImageAlt($component, $settings, "{$path}.settings");
            $this->checkPublicBlock($component, $settings, "{$path}.settings");
            return;
        }
        if($component === 'block.modal-trigger') {
            $this->checkTrigger($settings, $components, "{$path}.settings");
            return;
        }
        $screen = $this->components[$component]['screen'] ?? null;
        if($screen !== null) {
            // 리소스를 고르지 않는 블록: 가리키는 화면이 이 플랫폼에 있어야 한다
            $this->checkSource("{$screen['resource']}/{$screen['method']}", false, "{$path}.component");
            return;
        }
        $this->checkWidgetResource($component, $settings, isset($filterUsers[$widget['id']]), "{$path}.settings");
        if($component === 'block.list') $this->checkListFields($settings, "{$path}.settings.fields");
        if(isset(WIDGET_DATA_FIELDS[$component])) $this->checkDataWidget($component, $settings, "{$path}.settings");
        // 블록은 이 주소를 열면서 부르고 저장도 여기로 보낸다. 다른 함수(menuList/caching, userApprovals/approve)를 가리키지 못하게 한다
        elseif(is_string($settings['api'] ?? null) && strpos($settings['api'], '/') !== false) $this->addIssue('warning', "{$path}.settings.api", 'must be one API name', ['unlisted' => true]);

        $filter = $settings['filter'] ?? '';
        if(is_string($filter) && $filter !== '') {
            if(($components[$filter] ?? '') !== 'block.filter') {
                $this->addIssue('error', "{$path}.settings.filter", "widget '{$filter}' is not a block.filter of this screen");
            }elseif($filterUsers[$filter][0] !== $path) {
                $this->addIssue('error', "{$path}.settings.filter", "filter '{$filter}' already belongs to another list");
            }
        }
        if($component === 'block.filter' && !isset($filterUsers[$widget['id']])) {
            $this->addIssue('warning', $path, "no block.list points to this filter (settings.filter)");
        }
    }

    /** 이미지의 대체 글: 링크인 이미지는 비울 수 없고(링크의 이름이 된다), 카드의 이미지는 장식용이어도 '' 를 적는다 */
    protected function checkImageAlt(string $component, array $settings, string $path): void
    {
        if($component === 'block.image' && ($settings['link'] ?? '') !== '' && ($settings['alt'] ?? null) === '') {
            $this->addIssue('error', "{$path}.alt", 'an image with link needs a text - the link is not drawn');
        }
        if($component !== 'block.repeat' || !is_array($settings['items'] ?? null)) return;
        foreach (array_values($settings['items']) as $index => $item) {
            if(is_array($item) && ($item['image'] ?? '') !== '' && !array_key_exists('alt', $item)) {
                $this->addIssue('error', "{$path}.items[{$index}].alt", "required with image (write '' for a decorative image)");
            }
        }
    }

    /** 달력·차트·통계 카드: 키끼리의 관계와 보일 수 없는 칸은 error(화면·API 도 거절한다), 그 리소스 설정에서 못 찾은 칸은 warning */
    protected function checkDataWidget(string $component, array $settings, string $path): void
    {
        $reported = array_column($this->issues, 'path');
        foreach (get_widget_data_errors($component, $settings) as $name => $message) {
            if(!in_array($this->join($path, $name), $reported, true)) $this->addIssue('error', $this->join($path, $name), $message);
        }

        $class = ($settings['resource'] ?? '') ?: $this->context['routeClass'];
        $routes = $this->config['route_config'] ?? [];
        $route = is_string($class) ? ($routes[$class] ?? $routes[strtolower($class)] ?? null) : null;
        if(!is_array($route)) return;

        // 서버 설정의 이름 규칙: 클래스 이름 또는 resourceConfig·settings.config. 등록·수정 일시와 식별자는 설정에 없을 수 있다
        $names = array_merge([strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $class)), $settings['config'] ?? ''], array_column($route['methods'] ?? [], 'resourceConfig'));
        $fields = [];
        foreach (array_unique(array_filter($names, 'is_string')) as $name) {
            foreach (['form', 'list', 'view'] as $kind) {
                $items = $this->config["{$kind}_{$name}_config"] ?? [];
                if(is_array($items)) $fields = array_merge($fields, array_column(array_filter($items, 'is_array'), 'field'));
            }
        }
        if(!$fields) return;
        $fields = array_merge($fields, ['created_dt', 'updated_dt', 'created_id', 'updated_id', 'use_yn'], (array)($route['properties']['identifier'] ?? []));
        $used = array_intersect_key($settings, array_flip(WIDGET_DATA_FIELDS[$component]));
        // 달력에는 where 가 없다 (schema 가 알렸다)
        if($component !== 'block.calendar' && is_array($settings['where'] ?? null)) foreach (array_keys($settings['where']) as $field) $used["where.{$field}"] = (string)$field;
        foreach ($used as $name => $value) {
            if(is_string($value) && $value !== '' && !in_array($value, $fields, true)) {
                $this->addIssue('warning', $this->join($path, $name), "field '{$value}' is not in the form, list or view config of '{$class}' - the data API refuses it unless it is a column of the resource");
            }
        }
    }

    /** 모달 버튼: 가리키는 화면·블록이 있고 조회 조건을 채울 수 있는지 */
    protected function checkTrigger(array $settings, array $components, string $path): void
    {
        $this->checkSource($settings['source'] ?? '', ($settings['mode'] ?? '') === 'pick', $this->join($path, 'source'));

        $reload = $settings['reload'] ?? '';
        if(is_string($reload) && $reload !== '' && ($components[$reload] ?? '') !== 'block.list') {
            $this->addIssue('error', $this->join($path, 'reload'), "widget '{$reload}' is not a block.list of this screen");
        }

        $filter = $settings['params']['filter'] ?? [];
        if(!is_array($filter)) return;
        $hasRecord = in_array($this->context['method']['category'] ?? '', ['form', 'view'], true);
        foreach ($filter as $field => $value) {
            if(!is_scalar($value) || $value === '') {
                $this->addIssue('error', $this->join($path, "params.filter.{$field}"), 'must be a value');
            }elseif(is_string($value) && preg_match('/^\{.*\}$/s', $value) && !($value === '{key}' && $hasRecord)) {
                $this->addIssue('error', $this->join($path, "params.filter.{$field}"), "'{$value}' cannot be filled on this screen (only '{key}', on a form or view screen)");
            }
        }
    }

    /** '{class}/{method}[/{widget id}]' 가 fragment 로 줄 수 있는 블록인지 (BuilderWebFragmentTrait 와 같은 규칙) */
    protected function checkSource($source, bool $needsList, string $path): void
    {
        if(!is_string($source) || !preg_match('#^([^/]+)/([^/]+)(?:/([^/]+))?$#', $source, $m)) return;

        $routes = $this->config['route_config'] ?? [];
        $route = $routes[$m[1]] ?? $routes[strtolower($m[1])] ?? null;
        if(!is_array($route)) {
            $this->addIssue('error', $path, "class '{$m[1]}' has no route_config entry");
            return;
        }
        $method = $m[2] === 'index' ? ($route['properties']['baseMethod'] ?? 'index') : $m[2];
        $config = $route['methods'][$method] ?? null;
        if(!is_array($config)) {
            $this->addIssue('error', $path, "method '{$method}' is not in route_config[{$m[1]}].methods");
            return;
        }

        $category = $config['category'] ?? '';
        if($category === 'list' && ($config['type'] ?? '') === 'log') $category = 'log';
        $child = null;
        $widgets = array_filter($config['widgets'] ?? [], 'is_array');
        $screens = array_filter(array_column($this->components, 'screen', 'name'), function ($screen) use ($m, $method) {
            return strcasecmp($screen['resource'], $m[1]) === 0 && $screen['method'] === $method;
        });
        if($widgets) {
            $byId = array_column(Resource_loader::fillWidgetIds(array_values($widgets)), null, 'id');
            $id = $m[3] ?? array_key_first($byId);
            $component = $byId[$id]['component'] ?? null;
            // 목록에 딸린 옆 폼·상세
            if($component === null && preg_match('/^(.+)-(side|modal)$/D', $id, $name)) {
                $owner = $byId[$name[1]] ?? [];
                $ownerName = is_string($owner['component'] ?? null) ? $owner['component'] : '';
                if(in_array($name[2], ['block.list' => ['side', 'modal'], 'block.calendar' => ['modal']][$ownerName] ?? [], true)) {
                    $child = [$name[2], is_array($owner['settings'] ?? null) ? $owner['settings'] : []];
                    $component = $name[2] === 'side' ? 'block.form' : 'block.view';
                }
            }
        }elseif($screens) {
            // 전용 관리 화면은 그 블록 하나
            $component = in_array($m[3] ?? '', ['', reset($screens)['id']], true) ? key($screens) : null;
        }else{
            $preset = [
                'list' => ['list-table' => 'block.list', 'list-filter' => 'block.filter', 'list-form' => 'block.form', 'list-view' => 'block.view'],
                'log' => ['list-log' => 'block.log-list'],
                'form' => ["{$method}-form" => 'block.form'],
                'view' => ['view-detail' => 'block.view'],
                'excel' => ['excel-import' => 'block.excel-import'],
            ][$category] ?? [];
            $component = $preset[$m[3] ?? array_key_first($preset) ?? ''] ?? null;
            if($category === 'list' && in_array($m[3] ?? '', ['list-form', 'list-view'], true)) $child = [$m[3] === 'list-form' ? 'side' : 'modal', ['method' => $method]];
        }
        if(!is_string($component)) $component = null;
        if($child !== null && !$this->hasListChild($child[0], $child[1], $route, $method)) $component = null;

        if($component === null) {
            $this->addIssue('error', $path, "'{$source}' has no such block");
        }elseif(!$this->isAllowedHere((string)$component)) {
            $this->addIssue('error', $path, "'{$source}' is {$component}, which cannot be used on '{$this->flag}'");
        }elseif($needsList && $component !== 'block.list') {
            $this->addIssue('error', $path, "pick needs a block.list, '{$source}' is {$component}");
        }
    }

    /** 그 목록에 딸린 옆 폼(side)·상세(modal)가 있는지. 화면과 같은 기준이다 (BuilderWebFragmentTrait::hasListChild) */
    protected function hasListChild(string $role, array $settings, array $route, string $method): bool
    {
        $name = $method;
        $resource = $settings['resource'] ?? '';
        if($resource !== '') {
            $routes = $this->config['route_config'] ?? [];
            $target = is_string($resource) ? ($routes[$resource] ?? $routes[strtolower($resource)] ?? null) : null;
            // 없는 리소스는 그 블록에서 알린다
            if(!is_array($target)) return true;
            if($target !== $route) $name = '';
            $route = $target;
        }
        $methods = array_filter($route['methods'] ?? [], 'is_array');
        $name = $this->findListMethod($settings, $route, $name);

        $properties = array_intersect_key($settings, ['viewConfig' => 1, 'formExist' => 1]) + ($methods[$name]['properties'] ?? []);
        $names = array_map('strval', array_keys($route['methods'] ?? []));
        $allows = $route['properties']['allows'] ?? [];
        if(is_array($allows) && count($allows)) $names = array_intersect($names, $allows);
        if($role === 'modal') return !empty($properties['viewConfig']) || in_array('view', $names, true);
        return !empty($properties['formExist']) || in_array('add', $names, true) || in_array('edit', $names, true);
    }

    /** 목록 블록의 바탕이 되는 메서드. 적지 않으면 지금 화면($name) → 기준 메서드 → 나머지 순으로 첫 표 목록 (BuilderWebBlockTrait::findBlockMethod) */
    private function findListMethod(array $settings, array $route, string $name): string
    {
        if(is_string($settings['method'] ?? null) && $settings['method'] !== '') return $settings['method'];
        $methods = array_filter($route['methods'] ?? [], 'is_array');
        $order = array_merge([$name, (string)($route['properties']['baseMethod'] ?? '')], array_map('strval', array_keys($methods)));
        return (string)(array_values(array_filter($order, function (string $key) use ($methods): bool {
            return ($methods[$key]['category'] ?? '') === 'list' && ($methods[$key]['type'] ?? 'table') === 'table';
        }))[0] ?? '');
    }

    /** 목록 블록이 고른 열(settings.fields)은 그 목록이 보이는 칸이어야 한다. 설정을 고르는 차례는 화면과 같다 (Resource_loader::entityConfigNames, getListColumns) */
    protected function checkListFields(array $settings, string $path): void
    {
        $class = ($settings['resource'] ?? '') ?: $this->context['routeClass'];
        $routes = $this->config['route_config'] ?? [];
        $route = is_string($class) ? ($routes[$class] ?? $routes[strtolower($class)] ?? null) : null;
        if(!is_array($route) || !is_array($settings['fields'] ?? null)) return;

        $isOwn = strcasecmp($class, $this->context['routeClass']) === 0;
        $method = $this->findListMethod($settings, $route, $isOwn ? (string)($this->context['methodName'] ?? '') : '');
        $config = $route['methods'][$method] ?? [];
        $read = function (string $kind, $add) use ($class, $method): array {
            $toName = function (string $name): string { return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $name)); };
            $names = [$toName($class).'_'.$toName($method === 'index' ? $kind : $method), $toName($class), $toName($method === 'index' ? $kind : $method)];
            if(is_string($add) && $add !== '') array_unshift($names, $add);
            foreach ($names as $name) if(isset($this->config["{$kind}_{$name}_config"])) return array_filter((array)$this->config["{$kind}_{$name}_config"], 'is_array');
            return [];
        };
        $columns = array_filter($read('list', ($settings['config'] ?? '') ?: ($config['resourceConfig'] ?? '')), function (array $item): bool { return !empty($item['list'] ?? true) && ($item['type'] ?? '') !== 'hidden'; });
        // list 설정이 없으면 form 설정의 list => true
        if(!$columns) $columns = array_filter($read('form', ($settings['formConfig'] ?? '') ?: ($config['properties']['formConfig'] ?? '')), function (array $item): bool { return !empty($item['list']) && ($item['type'] ?? '') !== 'common'; });
        $columns = array_column($columns, 'field');
        if(!$columns) return;
        foreach (array_values($settings['fields']) as $index => $field) {
            if(is_string($field) && !in_array($field, $columns, true)) $this->addIssue('error', "{$path}[{$index}]", "'{$field}' is not a shown column of the list config of '{$class}'");
        }
    }

    /** 이 화면이 레코드 하나를 열었는지: 상세, 수정 폼 (BuilderWebBlockTrait::isRecordScreen) */
    protected function isRecordScreen(): bool
    {
        $method = $this->context['method'] ?? [];
        $category = $method['category'] ?? '';
        $mode = ($method['mode'] ?? '') ?: (($this->context['methodName'] ?? '') === 'edit' ? 'update' : '');
        return $category === 'view' || ($category === 'form' && in_array($mode, ['update', 'edit'], true));
    }

    /** 댓글 API 를 적지 않으면 게시글 댓글(comments)이라 식별자가 article_id 인 리소스만 된다 (BuilderWebFormTrait::getCommentTarget). 식별자를 알 수 없으면 넘어간다 */
    protected function checkCommentTarget(string $class, $api, string $path): void
    {
        if(!is_string($api) || !in_array(strtolower($api), ['', 'comments'], true)) return;

        $routes = $this->config['route_config'] ?? [];
        $route = $routes[$class] ?? $routes[strtolower($class)] ?? [];
        // 블록은 그 리소스 화면의 commentApi 를 물려받는다
        foreach ($route['methods'] ?? [] as $method) if(!empty($method['properties']['commentApi'])) return;

        $identifiers = $route['properties']['identifier'] ?? [];
        if(!$identifiers) {
            $form = $this->config['form_'.strtolower($class).'_config'] ?? [];
            $identifiers = array_column(array_filter(is_array($form) ? $form : [], function ($item) {
                return is_array($item) && ($item['subtype'] ?? '') === 'identifier';
            }), 'field');
        }
        if($identifiers && array_values((array)$identifiers) !== ['article_id']) {
            $this->addIssue('error', $path, "required - comments of '{$class}' need their own API (the comments API holds comments of article_id only)");
        }
    }

    /** 블록이 쓸 리소스·메서드·레코드가 있는지 */
    protected function checkWidgetResource(string $component, array $settings, bool $linkedFilter, string $path): void
    {
        $category = $this->context['method']['category'] ?? 'base';
        $resource = $settings['resource'] ?? '';
        if(!is_string($resource)) return;

        if($resource === '' && $category === 'blank' && !$linkedFilter) {
            $this->addIssue('error', $this->join($path, 'resource'), 'required on a blank screen (the screen has no resource)');
            return;
        }
        $isForeign = $resource !== '' && strcasecmp($resource, $this->context['routeClass']) !== 0;
        if(in_array($component, ['block.view', 'block.comments'], true) && ($settings['key'] ?? '') === '' && ($isForeign || !$this->isRecordScreen())) {
            $this->addIssue('error', $this->join($path, 'key'), "required - this screen has no record for {$component}");
        }
        if($component === 'block.comments' || ($component === 'block.view' && !empty($settings['isComments']))) {
            $this->checkCommentTarget($resource ?: $this->context['routeClass'], $settings['commentApi'] ?? '', $this->join($path, 'commentApi'));
        }

        $method = $settings['method'] ?? '';
        if(!is_string($method)) return;
        $routes = $this->config['route_config'] ?? [];
        $route = $resource === '' ? $this->context['route'] : ($routes[$resource] ?? $routes[strtolower($resource)] ?? null);
        if($component === 'block.log-list' && is_array($route)) {
            $logs = array_keys(array_filter($route['methods'] ?? [], function ($item) {
                return is_array($item) && ($item['category'] ?? '') === 'list' && ($item['type'] ?? '') === 'log';
            }));
            if($method === '' ? !count($logs) : isset($route['methods'][$method]) && !in_array($method, array_map('strval', $logs), true)) {
                $this->addIssue('error', $this->join($path, 'method'), "block.log-list needs a list method of type log in '".($resource ?: $this->context['routeClass'])."'");
            }
        }
        if($component === 'block.excel-import' && is_array($route)) {
            $names = [];
            foreach ($route['methods'] ?? [] as $name => $item) if($name === 'excel' || (is_array($item) && ($item['category'] ?? '') === 'excel')) $names[] = (string)$name;
            if($method === '' ? !count($names) : isset($route['methods'][$method]) && !in_array($method, $names, true)) {
                $this->addIssue('error', $this->join($path, 'method'), "block.excel-import needs an excel method in '".($resource ?: $this->context['routeClass'])."'");
            }
        }
        if($method === '') return;
        if(is_array($route) && !isset($route['methods'][$method])) {
            $this->addIssue('error', $this->join($path, 'method'), "method '{$method}' is not in methods of '".($resource ?: $this->context['routeClass'])."'");
        }
    }
}
