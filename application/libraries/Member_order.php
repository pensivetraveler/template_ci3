<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 회원의 주문 만들기, 자기 주문 읽기와 취소 (docs/builder/components.md 7-21). 화면(web/Order·web/Orders)과 API(api/MemberOrders)가 함께 쓴다.
 *  - 장바구니 전체를 주문한다. 한 줄이라도 살 수 없으면 아무것도 저장하지 않는다
 *  - 금액은 상품과 옵션을 잠근 뒤 Member_cart 로 다시 계산한다. 요청에서 금액·상품·회원을 받지 않는다
 *  - 상태와 재고 되돌리기는 Shop_order 가 한다
 */
class Member_order
{
    /** 배송지 칸. 화면과 검사가 함께 쓴다 */
    public const FIELDS = [
        'receiver_name' => ['max' => 50, 'required' => true, 'type' => 'text', 'autocomplete' => 'shipping name'],
        'receiver_tel' => ['max' => 20, 'required' => true, 'type' => 'tel', 'autocomplete' => 'shipping tel'],
        'zipcode' => ['max' => 5, 'required' => true, 'type' => 'text', 'inputmode' => 'numeric', 'autocomplete' => 'shipping postal-code'],
        'address' => ['max' => 200, 'required' => true, 'type' => 'text', 'autocomplete' => 'shipping address-line1'],
        'address_detail' => ['max' => 100, 'required' => false, 'type' => 'text', 'autocomplete' => 'shipping address-line2'],
        'order_memo' => ['max' => 200, 'required' => false, 'type' => 'text', 'autocomplete' => 'off'],
    ];
    /** 내 주문 목록의 한 쪽 */
    public const PAGE_SIZE = 10;
    /** 주문 번호에 쓰는 글자. 서로 헷갈리는 0·O·1·I·L 과 U 는 뺐다 */
    private const NO_LETTERS = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        require_once APPPATH.'libraries/Member_article.php';
        $this->CI->load->library('member_cart', null, 'memberCart');
        $this->CI->load->library('shop_order', null, 'shopOrder');
    }

    /**
     * 주문서에 보일 지금의 장바구니와 금액
     * @return array Member_cart::getCart() + {canOrder, shippingFee, amount: 총액, quote: 보인 내용의 요약값}
     */
    public function getSheet(string $userId): array
    {
        $cart = $this->CI->memberCart->getCart($userId);
        $canOrder = count($cart['items']) > 0 && $cart['count'] === count($cart['items']);
        $shippingFee = $canOrder ? Shop_order::getShippingFee($cart['total']) : 0;
        $sheet = $cart + ['canOrder' => $canOrder, 'shippingFee' => $shippingFee, 'amount' => $cart['total'] + $shippingFee];
        // 총액만 견주면 값이 같은 다른 상품으로 바뀐 것을 놓친다. 순서는 뜻이 없다
        $lines = array_map(function (array $item): array {
            return [$item['variant_id'], $item['quantity'], $item['price'], $item['name'], $item['option']];
        }, $cart['items']);
        sort($lines);
        return $sheet + ['quote' => hash('sha256', serialize([$lines, $shippingFee, $sheet['amount']]))];
    }

    /** 배송지 칸을 채워 둘 회원의 이름과 전화 */
    public function getReceiver(string $userId): array
    {
        $user = $this->query("SELECT name, tel FROM {$this->table('user')} WHERE user_id = ?", [$userId])[0] ?? [];
        return ['receiver_name' => (string)($user['name'] ?? ''), 'receiver_tel' => (string)($user['tel'] ?? '')];
    }

    /**
     * 요청의 배송지를 다듬고 검사한다
     * @return array [저장할 값 [칸 => 글자], 틀린 칸 [칸 => 'required'|'max'|'tel'|'zipcode']]
     */
    public static function parseReceiver(array $body): array
    {
        $values = [];
        $errors = [];
        foreach (self::FIELDS as $field => $rule) {
            $value = is_string($body[$field] ?? null) || is_int($body[$field] ?? null) ? (string)$body[$field] : '';
            // 아주 긴 글은 다듬지 않고 거절한다 (한 글자는 4바이트까지)
            $isLong = strlen($value) > $rule['max'] * 8;
            if(!$isLong) {
                $value = Member_article::cleanText($value);
                $isLong = mb_strlen($value, 'UTF-8') > $rule['max'];
            }
            if($isLong) $errors[$field] = 'max';
            elseif(!Member_article::hasVisibleText($value)) {
                $value = '';
                if($rule['required']) $errors[$field] = 'required';
            }
            $values[$field] = $value;
        }
        $values['receiver_tel'] = str_replace(['-', ' '], '', $values['receiver_tel']);
        if(!isset($errors['receiver_tel']) && !preg_match('/^0\d{8,11}$/D', $values['receiver_tel'])) $errors['receiver_tel'] = 'tel';
        if(($errors['zipcode'] ?? '') !== 'required' && !preg_match('/^\d{5}$/D', $values['zipcode'])) $errors['zipcode'] = 'zipcode';
        return [$values, $errors];
    }

    /**
     * 잠글 상품과 옵션의 번호 [variant_id => product_id]. 트랜잭션을 열기 **전에** 부른다.
     * 트랜잭션 안에서 잠그지 않고 읽으면 그 뒤의 조회가 모두 이때의 값을 보아, 상품을 잠가도 바뀐 가격과 재고가 보이지 않는다
     */
    public function findTargets(string $userId): array
    {
        $rows = $this->query("SELECT v.variant_id, v.product_id FROM {$this->table('cart_item')} c JOIN {$this->table('product_variant')} v ON v.variant_id = c.variant_id WHERE c.user_id = ?", [$userId]);
        return array_column($rows, 'product_id', 'variant_id');
    }

    /**
     * 장바구니를 주문으로 만든다. 새로 연 트랜잭션의 첫 조회여야 하고, 오류면 부른 쪽이 되돌린다.
     * 잠그는 차례는 회원 → 상품 → 옵션이고 각각 번호가 작은 것부터다(관리자의 상품 저장과 같게)
     * @param array $targets findTargets() 의 것
     * @param array $receiver parseReceiver() 를 지난 배송지
     * @param mixed $requestKey 주문서마다의 값
     * @param mixed $quote 주문서가 보인 내용의 요약값(getSheet)
     * @return array {order_no} 또는 {error: 'not_found' 탈퇴한 회원 | 'pending' 결제 대기 주문이 많음 | 'empty' | 'problem' 살 수 없는 줄 | 'changed' 보인 것과 다름, items: 살 수 없는 줄}
     */
    public function create(string $userId, array $targets, array $receiver, $requestKey, $quote): array
    {
        if(!$this->CI->memberCart->lockMember($userId)) return ['error' => 'not_found'];
        $variants = $this->lockTargets($targets);

        // 두 번 누름, 새로 고침, 답을 받지 못해 다시 보낸 것: 먼저 만든 주문을 알려 준다
        if(!is_string($requestKey) || !preg_match('/^[0-9a-f]{32}$/D', $requestKey)) return ['error' => 'changed'];
        $made = $this->query("SELECT order_no, user_id FROM {$this->table('order')} WHERE request_key = ?", [$requestKey])[0] ?? null;
        if($made !== null) return (string)$made['user_id'] === $userId ? ['order_no' => $made['order_no']] : ['error' => 'changed'];

        // 결제하지 않은 주문으로 재고를 묶어 두지 못하게
        $pending = (int)$this->query("SELECT COUNT(*) AS cnt FROM {$this->table('order')} WHERE user_id = ? AND status = ?", [$userId, Shop_order::PENDING])[0]['cnt'];
        if($pending >= Shop_order::getSetting('ORDER_PENDING_MAX')) return ['error' => 'pending'];

        $sheet = $this->getSheet($userId);
        if(!count($sheet['items'])) return ['error' => 'empty'];
        if(!$sheet['canOrder']) return ['error' => 'problem', 'items' => array_values(array_filter($sheet['items'], function (array $item): bool { return $item['problem'] !== ''; }))];
        // 잠그기 전에 담은 줄은 잠기지 않았다
        if(count(array_diff(array_column($sheet['items'], 'variant_id'), array_keys($variants)))) return ['error' => 'changed'];
        if(!is_string($quote) || !hash_equals($sheet['quote'], $quote)) return ['error' => 'changed'];

        foreach ($sheet['items'] as $item) {
            if($variants[$item['variant_id']]['stock_yn'] === 'Y' && !$this->takeStock($item['variant_id'], $item['quantity'])) return ['error' => 'changed'];
        }
        $orderNo = $this->addOrder($userId, $requestKey, $sheet, $receiver, $variants);
        $this->write("DELETE FROM {$this->table('cart_item')} WHERE user_id = ? AND cart_item_id IN (".self::marks($sheet['items']).')', array_merge([$userId], array_column($sheet['items'], 'id')));
        return ['order_no' => $orderNo];
    }

    /** 자기 주문 하나와 줄. 없는 번호·남의 주문·틀린 모양은 모두 null. 내부 번호와 SKU 는 넣지 않는다 */
    public function getOwn(string $userId, $orderNo): ?array
    {
        if(!self::isOrderNo($orderNo)) return null;
        $order = $this->query("SELECT order_id, order_no, status, item_amount, shipping_fee, total_amount, receiver_name, receiver_tel, zipcode, address, address_detail, order_memo, expires_dt, created_dt FROM {$this->table('order')} WHERE order_no = ? AND user_id = ?", [$orderNo, $userId])[0] ?? null;
        if($order === null) return null;
        $order['items'] = $this->query("SELECT product_name, option_name, unit_price, quantity, amount FROM {$this->table('order_item')} WHERE order_id = ? ORDER BY order_item_id", [$order['order_id']]);
        unset($order['order_id']);
        return $order;
    }

    public function hasOrders(string $userId): bool
    {
        return count($this->query("SELECT order_id FROM {$this->table('order')} WHERE user_id = ? LIMIT 1", [$userId])) > 0;
    }

    /**
     * 자기 주문의 한 쪽. 최근 것부터
     * @param mixed $page 주소의 쪽 번호. 틀리거나 넘치면 있는 쪽으로
     * @return array {count, page, pages, orders: [{order_no, status, total_amount, created_dt, name: 첫 상품의 이름, others: 나머지 줄 수}]}
     */
    public function getPage(string $userId, $page): array
    {
        $count = (int)$this->query("SELECT COUNT(*) AS cnt FROM {$this->table('order')} WHERE user_id = ?", [$userId])[0]['cnt'];
        $pages = max(1, (int)ceil($count / self::PAGE_SIZE));
        $page = min($pages, Public_reader::parsePage($page));
        $orders = [];
        foreach ($this->query("SELECT order_id, order_no, status, total_amount, created_dt FROM {$this->table('order')} WHERE user_id = ? ORDER BY order_id DESC LIMIT ".(($page - 1) * self::PAGE_SIZE).', '.self::PAGE_SIZE, [$userId]) as $row) {
            $orders[$row['order_id']] = $row + ['name' => '', 'others' => -1];
        }
        if(count($orders)) {
            foreach ($this->query("SELECT order_id, product_name FROM {$this->table('order_item')} WHERE order_id IN (".self::marks($orders).') ORDER BY order_item_id', array_keys($orders)) as $item) {
                $order = &$orders[$item['order_id']];
                if($order['others'] < 0) $order['name'] = $item['product_name'];
                $order['others']++;
                unset($order);
            }
        }
        return ['count' => $count, 'page' => $page, 'pages' => $pages, 'orders' => array_map(function (array $order): array {
            unset($order['order_id']);
            return $order;
        }, array_values($orders))];
    }

    /** 자기의 결제 대기 주문을 취소한다 @return bool|null 취소했는지. 결제 대기가 아니면 false, 없는 번호·남의 주문·틀린 모양은 null */
    public function cancel(string $userId, $orderNo): ?bool
    {
        if(!self::isOrderNo($orderNo)) return null;
        $order = $this->query("SELECT order_id FROM {$this->table('order')} WHERE order_no = ? AND user_id = ?", [$orderNo, $userId])[0] ?? null;
        if($order === null) return null;
        // 지금 상태는 move() 가 바꾸면서 본다. 먼저 읽고 정하면 그 사이의 결제나 만료를 놓친다
        return $this->CI->shopOrder->move((string)$order['order_id'], Shop_order::PENDING, Shop_order::CANCELLED, Shop_order::BY_MEMBER, $userId);
    }

    /** DB 의 비교는 대소문자와 끝의 빈칸을 가리지 않으므로 모양을 먼저 본다 */
    private static function isOrderNo($orderNo): bool
    {
        return is_string($orderNo) && preg_match('/^\d{6}-['.self::NO_LETTERS.']{12}$/D', $orderNo) === 1;
    }

    /** 장바구니 줄의 이름. 팔지 않는 상품은 이름을 내지 않는다 */
    public static function getItemName(array $item): string
    {
        if($item['name'] === '') return lang('cart.closed_product');
        return $item['name'].($item['option'] === '' ? '' : ' ('.$item['option'].')');
    }

    /** 바탕 키의 차례로 읽게 해 잠그는 순서를 지킨다 @return array [variant_id => {sku, stock_yn}] */
    private function lockTargets(array $targets): array
    {
        if(!count($targets)) return [];
        $productIds = array_values(array_unique($targets));
        $this->query("SELECT product_id FROM {$this->table('product')} FORCE INDEX (PRIMARY) WHERE product_id IN (".self::marks($productIds).') ORDER BY product_id FOR UPDATE', $productIds);
        $rows = $this->query("SELECT variant_id, sku, stock_yn FROM {$this->table('product_variant')} FORCE INDEX (PRIMARY) WHERE variant_id IN (".self::marks($targets).') ORDER BY variant_id FOR UPDATE', array_keys($targets));
        return array_column($rows, null, 'variant_id');
    }

    /** 잠근 뒤라 모자랄 수 없지만, 잠그지 않고 고치는 코드가 생겨도 재고가 음수가 되지 않게 조건을 건다 */
    private function takeStock(string $variantId, int $quantity): bool
    {
        $this->write("UPDATE {$this->table('product_variant')} SET stock_qty = stock_qty - ? WHERE variant_id = ? AND stock_yn = 'Y' AND stock_qty >= ?", [$quantity, $variantId, $quantity]);
        return $this->CI->db->affected_rows() === 1;
    }

    private function addOrder(string $userId, string $requestKey, array $sheet, array $receiver, array $variants): string
    {
        $now = time();
        $order = [
            'order_no' => $this->makeOrderNo($now), 'request_key' => $requestKey, 'user_id' => $userId, 'status' => Shop_order::PENDING,
            'item_amount' => $sheet['total'], 'shipping_fee' => $sheet['shippingFee'], 'total_amount' => $sheet['amount'],
            'expires_dt' => date('Y-m-d H:i:s', $now + Shop_order::getSetting('ORDER_EXPIRE_MINUTES') * 60),
            'status_dt' => date('Y-m-d H:i:s', $now), 'created_dt' => date('Y-m-d H:i:s', $now),
        ] + array_intersect_key($receiver, self::FIELDS);
        // query() 는 실패한 문장을 값째로 오류 로그에 남긴다. 배송지가 남지 않게 번호만 남긴다
        $db = $this->CI->db;
        if(!$db->simple_query($db->compile_binds("INSERT INTO {$this->table('order')} (".implode(', ', array_keys($order)).') VALUES ('.self::marks($order).')', array_values($order)))) {
            throw new RuntimeException('Member_order: order was not saved (DB error '.$db->error()['code'].')');
        }
        $orderId = (string)$db->insert_id();

        $binds = [];
        foreach ($sheet['items'] as $item) {
            $variant = $variants[$item['variant_id']];
            array_push($binds, $orderId, $item['product_id'], $item['variant_id'], $item['name'], $item['option'], $variant['sku'], $item['price'], $item['quantity'], $item['subtotal'], $variant['stock_yn']);
        }
        $this->write("INSERT INTO {$this->table('order_item')} (order_id, product_id, variant_id, product_name, option_name, sku, unit_price, quantity, amount, stock_taken_yn) VALUES "
            .implode(', ', array_fill(0, count($sheet['items']), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')), $binds);
        return $order['order_no'];
    }

    /** 날짜는 문의를 받을 때 찾기 쉽게, 나머지 12자리(약 58비트)는 다른 번호를 짐작하지 못하게 */
    private function makeOrderNo(int $now): string
    {
        $code = '';
        for($i = 0; $i < 12; $i++) $code .= self::NO_LETTERS[random_int(0, strlen(self::NO_LETTERS) - 1)];
        return date('ymd', $now).'-'.$code;
    }

    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    private function table(string $name): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($name));
    }

    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        if(!$result) throw new RuntimeException('Member_order: query failed');
        return $result->result_array();
    }

    private function write(string $sql, array $binds): void
    {
        if(!$this->CI->db->query($sql, $binds)) throw new RuntimeException('Member_order: write failed');
    }
}
