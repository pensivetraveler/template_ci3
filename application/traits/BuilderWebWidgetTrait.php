<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 화면 블록(widget)의 id 와 설정 전달 (MY_Builder_WEB, docs/builder/components.md 8장)
 *
 * 블록 설정은 common.WIDGETS[{id}] = {component, …} 로 내려가고, 뷰의 [data-widget="{id}"] 요소를
 * BuilderWidgets(class/BuilderWidgets.js)가 찾아 인스턴스를 만든다. 화면에 하나인 값(LOCALE·IDENTIFIER·KEY·PAGE_*_URI 등)은 addJsVars 로 둔다.
 */
trait BuilderWebWidgetTrait
{
    /**
     * route 설정에 widgets 를 적지 않은 화면의 고정 id.
     *   list(표) list-table · filter(검색 폼) list-filter · side(목록 옆 폼) list-form · modal(목록 모달 상세) list-view
     *   form(폼 화면) {메서드}-form — add-form·edit-form·sys-cfg-form · view(상세 화면) view-detail
     */
    protected function presetWidgetId(string $role): string
    {
        switch ($role) {
            case 'list' : return 'list-table';
            case 'filter' : return 'list-filter';
            case 'side' : return 'list-form';
            case 'modal' : return 'list-view';
            case 'view' : return 'view-detail';
            case 'form' :
                $method = $this->router->method;
                if($method === 'index' && !empty($this->routeConfig['properties']['baseMethod'])) $method = $this->routeConfig['properties']['baseMethod'];
                return str_replace('_', '-', snakeize($method)).'-form';
        }
        throw new InvalidArgumentException("unknown widget role: {$role}");
    }

    /**
     * 블록 설정을 더한다. 같은 키는 나중 값이 이긴다 (컨트롤러가 기본 설정을 덮어쓸 때도 이것을 쓴다)
     */
    protected function addWidgetVars(string $id, array $vars): void
    {
        // id 는 HTML 속성·선택자에 들어간다
        if(!preg_match('/^[a-z0-9][a-z0-9-]*$/D', $id)) throw new InvalidArgumentException("invalid widget id: {$id}");

        $widgets = $this->jsVars['WIDGETS'] ?? [];
        $widgets[$id] = array_merge($widgets[$id] ?? [], $vars);
        $this->addJsVars(['WIDGETS' => $widgets]);
    }

    protected function widgetVar(string $id, string $key, $default = null)
    {
        return $this->jsVars['WIDGETS'][$id][$key] ?? $default;
    }
}
