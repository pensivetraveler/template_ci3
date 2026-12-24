<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 회원의 주문서 /order 와 주문한 뒤의 화면 /order/complete/{주문 번호} (docs/builder/components.md 7-21).
 * 장바구니를 주문서로 보이고, 저장은 /api/memberOrders/add 가 한다. .env WEB_ORDER 를 켠 프로젝트만 연다
 */
class Order extends Common
{
    public static function isEnabled(): bool
    {
        return Shop_order::isEnabled();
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
        $userId = (string)$this->session->userdata('user_id');
        $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'order.js')];
        $this->viewApp([
            'subPage' => 'web/order/index',
            'sheet' => $this->memberOrder->getSheet($userId),
            'values' => $this->memberOrder->getReceiver($userId),
            'requestKey' => bin2hex(random_bytes(16)),
            'action' => $this->apiUri.'memberOrders/add',
        ]);
    }

    /** 자기 주문만. 남의 번호는 없는 번호와 같다 */
    public function complete($orderNo = '')
    {
        $order = $this->memberOrder->getOwn((string)$this->session->userdata('user_id'), $orderNo);
        if($order === null) show_404();
        $this->viewApp(['subPage' => 'web/order/detail', 'order' => $order, 'isNew' => true, 'cancelUrl' => '']);
    }
}
