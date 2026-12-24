<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Member_cart.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 회원의 장바구니 /cart (docs/builder/components.md 7-20). 볼 때마다 가격과 품절을 상품에서 다시 읽는다(libraries/Member_cart.php).
 * 담기는 상품 상세(web/Shop)에 있고, 저장은 /api/memberCart 가 한다
 */
class Cart extends Common
{
    public static function isEnabled(): bool
    {
        return Member_cart::isEnabled();
    }

    public function index()
    {
        $this->load->library('member_cart', null, 'memberCart');
        // 이 화면의 요청은 세션으로 확인하므로 API 토큰을 HTML 에 넣지 않는다
        $this->addJsVars(['HOOK_PHPTOJS_VAR_TOKEN' => '']);
        $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'cart.js')];
        $this->viewApp([
            'subPage' => 'web/cart/index',
            'cart' => $this->memberCart->getCart((string)$this->session->userdata('user_id')),
            'api' => $this->apiUri.'memberCart/',
            // 주문을 받지 않는 프로젝트(.env WEB_ORDER)에는 버튼이 없다
            'orderUrl' => Shop_order::isEnabled() ? base_url('order') : '',
        ]);
    }
}
