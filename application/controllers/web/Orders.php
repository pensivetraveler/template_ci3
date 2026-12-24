<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 내 주문 /orders 와 주문 하나 /orders/detail/{주문 번호} (docs/builder/components.md 7-21).
 * 주문 받기(.env WEB_ORDER)를 끈 뒤에도 이미 만든 주문은 보이고 취소할 수 있다. 취소는 /api/memberOrders/cancel 이 한다
 */
class Orders extends Common
{
    public static function isEnabled(): bool
    {
        return Shop_order::hasTables();
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->library('member_order', null, 'memberOrder');
        // 이 화면의 요청은 세션으로 확인하므로 API 토큰을 HTML 에 넣지 않는다
        $this->addJsVars(['HOOK_PHPTOJS_VAR_TOKEN' => '']);
    }

    public function index()
    {
        $list = $this->memberOrder->getPage((string)$this->session->userdata('user_id'), $this->input->get('page'));
        // 주문을 받은 적이 없는 프로젝트에는 없는 화면이다
        if(!$list['count'] && !Shop_order::isEnabled()) show_404();
        $this->viewApp(['subPage' => 'web/order/list', 'list' => $list]);
    }

    /** 자기 주문만. 남의 번호는 없는 번호와 같다 */
    public function detail($orderNo = '')
    {
        $order = $this->memberOrder->getOwn((string)$this->session->userdata('user_id'), $orderNo);
        if($order === null) show_404();
        $canCancel = in_array(Shop_order::CANCELLED, Shop_order::getMoves(Shop_order::BY_MEMBER, $order['status']), true);
        if($canCancel) $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'orders.js')];
        $this->viewApp(['subPage' => 'web/order/detail', 'order' => $order, 'isNew' => false, 'cancelUrl' => $canCancel ? $this->apiUri.'memberOrders/cancel' : '']);
    }
}
