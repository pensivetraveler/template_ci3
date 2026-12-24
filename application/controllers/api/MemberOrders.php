<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 회원의 주문 만들기 (docs/builder/components.md 7-21). 읽기는 화면(web/Order)이 서버에서 그린다.
 * 요청에서 받는 것은 배송지, 주문서마다의 값(request_key), 보인 내용의 요약값(quote)뿐이다. 응답은 주문 번호뿐이다
 */
class MemberOrders extends Common
{
    protected bool $noIndexMethod = true;

    // 잠글 상품을 먼저 읽은 다음 여기서 연다 (Member_order::findTargets)
    protected array $noTransactionEndpoints = ['add'];

    function __construct()
    {
        parent::__construct();

        // 회원 화면의 API 다. 관리자 주소로는 받지 않는다
        if($this->flag !== 'web' || !Shop_order::isEnabled()) show_404();
        $this->load->library('member_order', null, 'memberOrder');
    }

    public function add_post()
    {
        $body = $this->getRequestBody('post');
        [$receiver, $errors] = Member_order::parseReceiver($body);
        if(count($errors)) {
            // 보낸 값은 응답에 되돌리지 않는다
            $this->responseError(array_map(function (string $field, string $error): array {
                return $this->makeError($field, sprintf(lang('order.error_'.$error), Member_order::FIELDS[$field]['max']));
            }, array_keys($errors), $errors), [], RestController::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = (string)$this->session->userdata('user_id');
        try {
            $targets = $this->memberOrder->findTargets($userId);
            $this->beginRequestTransaction();
            $result = $this->memberOrder->create($userId, $targets, $receiver, $body['request_key'] ?? null, $body['quote'] ?? null);
        } catch (RuntimeException $e) {
            // RestController 는 예외를 기록하지 않고 메시지를 응답에 넣는다. 응답하면서 모두 되돌린다
            log_message('error', 'memberOrders/add: '.$e->getMessage());
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        if(isset($result['error'])) $this->deny($result['error'], $result['items'] ?? []);

        // 커밋한 뒤에 답한다. 커밋이 실패했으면 주문했다고 답하지 않는다
        if($this->db->trans_status() === false || !$this->finishRequestTransaction(RestController::HTTP_OK)) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $this->response(['code' => DATA_CREATED, 'data' => ['order_no' => $result['order_no']]]);
    }

    /** 저장한 것을 모두 되돌리고 까닭을 알린다. 409 면 화면이 주문서를 다시 읽는다 */
    private function deny(string $error, array $items): void
    {
        if($error === 'not_found') $this->response(['code' => DATA_NOT_EXIST, 'msg' => lang('order.failed')], RestController::HTTP_NOT_FOUND);
        if($error === 'pending') $this->responseError([$this->makeError('order', sprintf(lang('order.error_pending'), Shop_order::getSetting('ORDER_PENDING_MAX')))], [], RestController::HTTP_UNPROCESSABLE_ENTITY);
        $errors = $error !== 'problem' ? [$this->makeError('cart', lang('order.error_'.$error))] : array_map(function (array $item): array {
            return $this->makeError('cart_item_'.$item['id'], Member_order::getItemName($item).': '.lang('order.problem_'.$item['problem']));
        }, $items);
        $this->responseError($errors, ['code' => DATA_ALREADY_EXIST, 'msg' => implode("\n", array_column($errors, 'msg'))], RestController::HTTP_CONFLICT);
    }

    private function makeError(string $param, string $msg): array
    {
        return ['location' => 'memberOrders', 'param' => $param, 'type' => 'invalid', 'msg' => $msg];
    }
}
