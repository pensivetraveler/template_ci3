<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_order.php';

/** 주문 관리 (docs/builder/components.md 7-22). 주문 받기(.env WEB_ORDER)를 끈 뒤에도 이미 만든 주문은 보인다 */
class Orders extends Common
{
    public function __construct()
    {
        parent::__construct();

        $this->titleList[] = 'Orders Management';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'orders',
            'API_PARAMS' => [],
        ]);
    }

    public function list()
    {
        if(!Shop_order::hasTables()) return $this->viewNoTables();
        parent::list();
    }

    public function view($key = 0)
    {
        if(!Shop_order::hasTables()) return $this->viewNoTables();
        // 상태 바꾸기 버튼은 수정 권한이 있을 때만 그린다. 권한은 API 가 다시 본다
        $this->addJsVars(['ORDER' => ['canMove' => $this->isSystemAdmin || is_auth_avaliable('update', $this->pageAuth)] + array_map('lang', [
            'product' => 'order.product', 'option' => 'order.option', 'sku' => 'order.sku', 'price' => 'order.unit_price', 'quantity' => 'order.quantity', 'amount' => 'order.amount',
            'noLogs' => 'order.no_logs', 'noMoves' => 'order.no_moves', 'noPermission' => 'order.no_permission', 'close' => 'order.close',
        ])]);
        parent::view($key);
    }

    /** 화면이 없는 메서드(설정의 move). 주소로 열면 목록으로 보낸다. 상태는 API 가 바꾼다 */
    public function move()
    {
        redirect($this->href);
    }

    /** 표(docs/migrations 의 order-tables)를 만들지 않은 프로젝트 */
    private function viewNoTables(): void
    {
        $this->titleList[] = 'List';
        $this->viewApp(['subPage' => 'admin/orders/no_tables']);
    }
}
