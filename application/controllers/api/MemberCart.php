<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 회원의 장바구니에 담기·수량 바꾸기·지우기 (docs/builder/components.md 7-20). 읽기는 화면(web/Cart)이 서버에서 그린다.
 * 요청에서 받는 것은 variant_id(담을 때)와 quantity 뿐이다. 줄은 주소에서, 회원은 세션에서 정하고 가격은 보일 때 상품에서 읽는다. 응답은 줄 번호뿐이다
 */
class MemberCart extends Common
{
    protected bool $noIndexMethod = true;

    function __construct()
    {
        parent::__construct();

        $this->load->library('member_cart', null, 'memberCart');
        // 회원 화면의 API 다. 관리자 주소로는 받지 않는다
        if($this->flag !== 'web' || !Member_cart::isEnabled()) show_404();
    }

    public function add_post()
    {
        $body = $this->getRequestBody('post');
        $this->finish(DATA_CREATED, $this->memberCart->add($this->getUserId(), $body['variant_id'] ?? null, $body['quantity'] ?? null));
    }

    public function edit_post($itemId = '')
    {
        $this->finish(DATA_EDITED, $this->memberCart->setQuantity($this->getUserId(), $itemId, $this->getRequestBody('post')['quantity'] ?? null));
    }

    public function remove_post($itemId = '')
    {
        $this->finish(DATA_DELETED, $this->memberCart->remove($this->getUserId(), $itemId));
    }

    private function getUserId(): string
    {
        return (string)$this->session->userdata('user_id');
    }

    /** @param array $result Member_cart 가 돌려준 {id} 또는 {error} */
    private function finish(int $code, array $result): void
    {
        $error = $result['error'] ?? '';
        // 없는 것, 남의 것, 닫힌 것을 구별하지 않는다
        if($error === 'not_found') $this->response(['code' => DATA_NOT_EXIST, 'msg' => lang('cart.not_found')], RestController::HTTP_NOT_FOUND);
        if($error !== '') {
            $this->responseError([[
                'location' => 'memberCart', 'param' => in_array($error, ['full', 'sold_out'], true) ? 'variant_id' : 'quantity', 'type' => 'invalid',
                'msg' => sprintf(lang('cart.error_'.$error), $error === 'full' ? Member_cart::MAX_ITEMS : Member_cart::MAX_QUANTITY),
            ]], [], RestController::HTTP_UNPROCESSABLE_ENTITY);
        }

        // 커밋한 뒤에 답한다. 커밋이 실패했으면 저장했다고 답하지 않는다
        if($this->db->trans_status() === false || !$this->finishRequestTransaction(RestController::HTTP_OK)) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $this->response(['code' => $code, 'data' => ['cart_item_id' => (int)$result['id']]]);
    }
}
