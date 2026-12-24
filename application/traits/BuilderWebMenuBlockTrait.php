<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 메뉴 관리(block.menu-list)·메뉴 권한(block.menu-auth) 블록의 설정과 화면 값 (MY_Builder_WEB, docs/builder/components.md 7-6).
 * 자기 화면(admin/System.php)과 widgets·fragment 의 블록(BuilderWebBlockTrait)이 함께 쓴다. 볼 수 있는지는 부르는 쪽이 먼저 본다
 */
trait BuilderWebMenuBlockTrait
{
    /** withBlock 안에서: 메뉴 관리와 그 옆 폼의 설정 */
    protected function addMenuListWidget(array $methodConfig): void
    {
        $this->addFormWidget($methodConfig);
        $this->addWidgetVars($this->presetWidgetId('form'), ['owner' => $this->presetWidgetId('menu')]);
        $this->addMenuListVars();
    }

    protected function addMenuListVars(): void
    {
        $this->addWidgetVars($this->presetWidgetId('menu'), ['component' => 'block.menu-list', 'form' => $this->presetWidgetId('form')]);
    }

    /** layout/block_menu_list.php 가 쓰는 값 */
    protected function prepareMenuListData(array $data): array
    {
        $data = $this->prepareFormData($data);
        $data['menuWidgetId'] = $this->presetWidgetId('menu');
        $data['menuConfList'] = $this->getMenuList();
        $data['menuCachedList'] = $this->cache->file->get('menu_done') ?: [];
        $data['isMenuCached'] = !empty($data['menuCachedList']);
        $data['btnDisabled'] = $data['isMenuCached']?'':'disabled';

        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-menu-list.js'),
        ];

        return $data;
    }

    /** withBlock 안에서: 목록 설정(addListWidget) 위에 더할 것. 등급을 고르는 검색 폼이 이 블록에 딸린다 */
    protected function addMenuAuthWidget(): void
    {
        $listId = $this->presetWidgetId('list');
        $filterId = $this->presetWidgetId('filter');
        $this->addFilterWidget();
        $this->addWidgetVars($filterId, ['owner' => $listId]);
        $this->addWidgetVars($listId, ['component' => 'block.menu-auth', 'filter' => $filterId]);
    }

    protected function addMenuAuthScripts(): void
    {
        $this->addJS['tail'][] = [
            base_url('public/assets/builder/js/app-page-menu-auth.js'),
        ];
    }
}
