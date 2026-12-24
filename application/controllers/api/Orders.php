<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 관리자 주문 (docs/builder/components.md 7-22)
 *  - GET   /admin/api/orders            목록. 받는 사람은 주소가 아니라 X-Order-Receiver 머리글로 찾는다(접근 로그와 rest_logs 에 이름이 남지 않게)
 *  - GET   /admin/api/orders/{id}       상세와 주문 줄, 상태를 바꾼 기록, 지금 옮길 수 있는 상태
 *  - PATCH /admin/api/orders/move/{id}  상태 바꾸기 {from: 화면이 본 상태, to: 옮길 상태}
 * 등록·수정·삭제·복제·내보내기 등 빌더의 나머지 엔드포인트는 열지 않는다. 주문은 거래 기록이라 고치거나 지우지 않는다
 */
class Orders extends Common
{
    private const ENDPOINTS = ['index_get', 'move_patch'];
    /** 목록에는 연락처와 주소를 내지 않는다 */
    private const LIST_COLUMNS = ['order_id', 'order_no', 'status', 'receiver_name', 'total_amount', 'created_dt'];
    private const MAX_RECEIVER_LENGTH = 50;

    // Shop_order::move() 가 열고 커밋한다. 바깥에서 열면 커밋에 실패해도 바꿨다고 답한다
    protected array $noTransactionEndpoints = ['move'];

    private bool $isListing = false;

    function __construct()
    {
        parent::__construct();

        if(!Shop_order::hasTables()) show_404();
        $this->routeTitle = '주문';

        $this->validateModel('Model_Order', 'Model');
        $this->load->library('shop_order', null, 'shopOrder');

        $this->setProperties($this->Model);
    }

    /** 공통 엔드포인트가 나중에 늘어도 열리지 않게, 닫을 것이 아니라 열 것을 적는다 */
    protected function isDisabledEndpoint($object_called, string $http): bool
    {
        $isNamed = is_string($object_called) && method_exists($this, "{$object_called}_{$http}");
        return !in_array(($isNamed ? $object_called : 'index')."_{$http}", self::ENDPOINTS, true);
    }

    /** 공통은 목록에서 메뉴가 보이는지만 보고, 상세는 수정 권한만 있어도 연다. 주문에는 이름과 배송지가 있어 둘 다 읽기 권한을 본다 */
    protected function getApiPermissionMode(string $http, string $object, array $arguments): string
    {
        return $http === 'get' ? 'read' : parent::getApiPermissionMode($http, $object, $arguments);
    }

    /** 주소로 찾을 수 있는 칸. 배송지와 연락처는 넣지 않는다 */
    protected function getAllowedRequestFields(): array
    {
        return ['order_id', 'order_no', 'status', 'total_amount', 'created_dt'];
    }

    /* ---------- 읽기 ---------- */

    protected function beforeList($data): array
    {
        $receiver = $this->getReceiver();
        if($receiver !== '') $data['filter']['receiver'] = $receiver;
        $data = parent::beforeList($data);
        $data['select'] = self::LIST_COLUMNS;
        if(empty($data['orderBy'])) $data['orderBy'] = ['order_id' => 'DESC'];
        return $data;
    }

    private function getReceiver(): string
    {
        $name = trim(rawurldecode((string)$this->input->server('HTTP_X_ORDER_RECEIVER')));
        return mb_check_encoding($name, 'UTF-8') ? mb_substr($name, 0, self::MAX_RECEIVER_LENGTH, 'UTF-8') : '';
    }

    protected function transformList($list): array
    {
        $this->isListing = true;
        $list = parent::transformList($list);
        $this->isListing = false;
        return $list;
    }

    protected function transformView($data): object
    {
        $data = parent::transformView($data);
        $data->status_text = lang('order.status_'.$data->status);
        foreach (['item_amount', 'shipping_fee', 'total_amount'] as $field) {
            if(isset($data->{$field})) $data->{$field} = $this->formatPrice($data->{$field});
        }
        if($this->isListing) return $data;

        $data->buyer = $this->getUserText($this->getBuyer((string)$data->user_id));
        $data->items = array_map(function (array $item): array {
            return ['unit_price' => $this->formatPrice($item['unit_price']), 'amount' => $this->formatPrice($item['amount'])] + $item;
        }, $this->getRows('SELECT product_name, option_name, sku, unit_price, quantity, amount FROM %s WHERE order_id = ? ORDER BY order_item_id', ['order_item'], $data->order_id));
        $data->logs = array_map(function (array $row): array {
            return [
                'created_dt' => $row['created_dt'],
                'text' => sprintf(lang('order.log_text'), lang('order.status_'.$row['from_status']), lang('order.status_'.$row['to_status'])),
                'actor' => trim(lang('order.actor_'.$row['actor']).' '.($row['user_id'] === null ? '' : $this->getUserText($row))),
            ];
        }, $this->getRows('SELECT l.from_status, l.to_status, l.actor, l.user_id, l.created_dt, u.id, u.name, u.withdraw_yn FROM %s l LEFT JOIN %s u ON u.user_id = l.user_id WHERE l.order_id = ? ORDER BY l.order_log_id', ['order_log', USER_TABLE_NAME], $data->order_id));
        $data->moves = array_map(function (string $to): array {
            return ['to' => $to, 'text' => lang('order.move_'.$to), 'confirm' => lang('order.move_'.$to.'_confirm')];
        }, Shop_order::getMoves(Shop_order::BY_ADMIN, $data->status));
        return $data;
    }

    /** 탈퇴한 회원의 주문도 보인다 */
    private function getBuyer(string $userId): ?array
    {
        return $this->getRows('SELECT id, name, withdraw_yn FROM %s WHERE user_id = ?', [USER_TABLE_NAME], $userId)[0] ?? null;
    }

    private function getUserText(?array $user): string
    {
        if(($user['id'] ?? null) === null) return lang('order.no_user');
        return "{$user['name']} ({$user['id']})".($user['withdraw_yn'] === 'Y' ? ' '.lang('order.withdrawn') : '');
    }

    private function getRows(string $sql, array $tables, string $id): array
    {
        $query = $this->db->query(vsprintf($sql, array_map(function (string $table): string {
            return $this->db->escape_identifiers($this->db->dbprefix($table));
        }, $tables)), [$id]);
        if($query === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        return $query->result_array();
    }

    private function formatPrice($amount): string
    {
        return sprintf(lang('order.price'), number_format((int)$amount));
    }

    /* ---------- 상태 바꾸기 ---------- */

    public function move_patch($key = '')
    {
        $body = $this->getRequestBody('patch');
        [$from, $to] = [$body['from'] ?? null, $body['to'] ?? null];
        $order = preg_match('/^[1-9]\d{0,18}$/D', (string)$key) ? $this->getRows('SELECT order_id FROM %s WHERE order_id = ?', ['order'], (string)$key) : [];
        if(!count($order)) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);
        if(!is_string($from) || !is_string($to) || !in_array($to, Shop_order::getMoves(Shop_order::BY_ADMIN, $from), true)) {
            $this->failMove('to', lang('order.error_move'), RestController::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $isMoved = $this->shopOrder->move((string)$key, $from, $to, Shop_order::BY_ADMIN, (string)$this->session->userdata('user_id'));
        } catch (RuntimeException $e) {
            log_message('error', "orders/move {$key}: ".$e->getMessage());
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        // 화면을 연 뒤에 회원이 취소했거나 만료되었거나 다른 관리자가 먼저 바꿨다
        if(!$isMoved) $this->failMove('from', lang('order.error_changed'), RestController::HTTP_CONFLICT);
        $this->response(['code' => DATA_PROCESSED, 'msg' => sprintf(lang('order.moved'), lang('order.status_'.$to))]);
    }

    private function failMove(string $param, string $msg, int $http): void
    {
        $this->responseError([['location' => 'orders', 'param' => $param, 'type' => 'invalid', 'msg' => $msg]],
            $http === RestController::HTTP_CONFLICT ? ['code' => DATA_ALREADY_EXIST, 'msg' => $msg] : [], $http);
    }
}
