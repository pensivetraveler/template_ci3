<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 메서드 설정 widgets 의 검사 (Resource_checker, docs/builder/components.md 7장).
 * 항목 하나하나의 모양은 schemas/route.php 의 widget 이 보고, 여기서는 컴포넌트 props 와 블록끼리의 관계를 본다.
 */
trait ResourceWidgetCheckTrait
{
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
            if(!is_string($widget['id'])) continue;
            if(isset($components[$widget['id']])) $this->addIssue('error', "{$itemPath}.id", "widget id '{$widget['id']}' is used twice on this screen");
            $components[$widget['id']] = $widget['component'] ?? '';

            $filter = $widget['settings']['filter'] ?? '';
            if(($widget['component'] ?? '') === 'block.list' && is_string($filter) && $filter !== '') $filterUsers[$filter][] = $itemPath;
        }

        foreach ($filled as $index => $widget) {
            if(!is_array($widget) || !is_string($widget['id'])) continue;
            $itemPath = "{$path}[{$index}]";
            if(preg_match('/^(.+)-(side|modal)$/', $widget['id'], $m) && ($components[$m[1]] ?? '') === 'block.list') {
                $this->addIssue('error', "{$itemPath}.id", "widget id '{$widget['id']}' is taken by the {$m[2]} block of list '{$m[1]}'");
            }
            $this->checkWidgetSettings($widget, $components, $filterUsers, $itemPath);
        }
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

        $this->checkValue($settings, ['type' => 'object', 'extends' => $component], "{$path}.settings");
        $this->checkWidgetResource($component, $settings, isset($filterUsers[$widget['id']]), "{$path}.settings");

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
        if($component === 'block.view' && ($settings['key'] ?? '') === '' && ($isForeign || in_array($category, ['list', 'blank'], true))) {
            $this->addIssue('error', $this->join($path, 'key'), 'required - this screen has no record for block.view');
        }

        $method = $settings['method'] ?? '';
        if(!is_string($method) || $method === '') return;
        $routes = $this->config['route_config'] ?? [];
        $route = $resource === '' ? $this->context['route'] : ($routes[$resource] ?? $routes[strtolower($resource)] ?? null);
        if(is_array($route) && !isset($route['methods'][$method])) {
            $this->addIssue('error', $this->join($path, 'method'), "method '{$method}' is not in methods of '".($resource ?: $this->context['routeClass'])."'");
        }
    }
}
