<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 화면 블록(widget)의 id 와 설정 전달 (MY_Builder_WEB, docs/builder/components.md 7장)
 *
 * 블록 설정은 common.WIDGETS[{id}] = {component, …} 로 내려가고, 뷰의 [data-widget="{id}"] 요소를
 * BuilderWidgets(class/BuilderWidgets.js)가 찾아 인스턴스를 만든다. 화면에 하나인 값(LOCALE·IDENTIFIER·KEY·PAGE_*_URI 등)은 addJsVars 로 둔다.
 */
trait BuilderWebWidgetTrait
{
    /** 지금 준비 중인 widgets 블록 (BuilderWebBlockTrait::withBlock). widgets 가 없는 화면은 늘 null */
    protected ?array $currentBlock = null;

    /**
     * route 설정에 widgets 를 적지 않은 화면의 고정 id.
     *   list(표) list-table · log(로그 목록) list-log · filter(검색 폼) list-filter · side(목록 옆 폼) list-form · modal(목록 모달 상세) list-view
     *   excel(엑셀 가져오기) excel-import
     *   menu(메뉴 관리) menu-list, 그 옆 폼은 form 과 같은 menu-list-form
     *   config(시스템 설정) sys-cfg, 그 옆 폼은 form 과 같은 sys-cfg-form, bigConfig(카테고리 폼) big-cfg-form
     *   code(시스템 코드) sys-code, 그 목록·옆 폼은 list·side 와 같고 bigCode(대분류 폼) big-cd-form
     *   form(폼 화면) {메서드}-form — add-form·edit-form·sys-cfg-form · view(상세 화면) view-detail · comments(상세의 댓글) view-detail-comments
     * widgets 블록을 준비하는 동안에는 그 블록의 id 다 (blockWidgetId)
     */
    protected function presetWidgetId(string $role): string
    {
        if($this->currentBlock !== null) return $this->blockWidgetId($role);

        switch ($role) {
            case 'list' : return 'list-table';
            case 'log' : return 'list-log';
            case 'filter' : return 'list-filter';
            case 'side' : return 'list-form';
            case 'modal' : return 'list-view';
            case 'excel' : return 'excel-import';
            case 'menu' : return 'menu-list';
            case 'config' : return 'sys-cfg';
            case 'bigConfig' : return 'big-cfg-form';
            case 'code' : return 'sys-code';
            case 'bigCode' : return 'big-cd-form';
            case 'view' : return 'view-detail';
            case 'comments' : return 'view-detail-comments';
            case 'form' :
                $method = $this->router->method;
                if($method === 'index' && !empty($this->routeConfig['properties']['baseMethod'])) $method = $this->routeConfig['properties']['baseMethod'];
                return str_replace('_', '-', snakeize($method)).'-form';
        }
        throw new InvalidArgumentException("unknown widget role: {$role}");
    }

    /**
     * 목록 블록에 딸린 옆 폼·모달 상세는 {id}-side·{id}-modal, 로그 블록의 검색 폼은 {id}-filter, 메뉴 관리의 옆 폼은 {id}-form, 상세의 댓글은 {id}-comments,
     * 시스템 설정의 두 폼은 {id}-form·{id}-big, 시스템 코드의 목록과 두 폼은 {id}-list·{id}-side·{id}-big, 나머지는 블록 id 그대로
     */
    protected function blockWidgetId(string $role): string
    {
        $id = $this->currentBlock['id'];
        if($this->currentBlock['kind'] === 'list' && $role !== 'list') return "{$id}-{$role}";
        if($this->currentBlock['kind'] === 'log' && $role === 'filter') return "{$id}-filter";
        if($this->currentBlock['kind'] === 'menu_list' && $role === 'form') return "{$id}-form";
        if($this->currentBlock['kind'] === 'view' && $role === 'comments') return "{$id}-comments";
        if($this->currentBlock['kind'] === 'system_config' && $role !== 'config') return $id.($role === 'bigConfig' ? '-big' : "-{$role}");
        if($this->currentBlock['kind'] === 'system_code' && $role !== 'code') return $id.($role === 'bigCode' ? '-big' : "-{$role}");
        return $id;
    }

    /** id 는 HTML 속성·선택자에 들어간다 */
    protected function isWidgetId($id): bool
    {
        return is_string($id) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $id) === 1;
    }

    /**
     * 블록 설정을 더한다. 같은 키는 나중 값이 이긴다 (컨트롤러가 기본 설정을 덮어쓸 때도 이것을 쓴다)
     */
    protected function addWidgetVars(string $id, array $vars): void
    {
        if(!$this->isWidgetId($id)) throw new InvalidArgumentException("invalid widget id: {$id}");

        $widgets = $this->jsVars['WIDGETS'] ?? [];
        $widgets[$id] = array_merge($widgets[$id] ?? [], $vars);

        // 화면에 내보낼 때마다 전체가 한 벌씩 붙는다. widgets 화면은 블록을 다 모은 뒤 한 번만 내보낸다 (setupBlocks)
        if($this->currentBlock !== null) $this->jsVars['WIDGETS'] = $widgets;
        else $this->addJsVars(['WIDGETS' => $widgets]);
    }

    protected function widgetVar(string $id, string $key, $default = null)
    {
        return $this->jsVars['WIDGETS'][$id][$key] ?? $default;
    }
}
